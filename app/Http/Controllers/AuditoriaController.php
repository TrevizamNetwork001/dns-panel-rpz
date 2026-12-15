<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class AuditoriaController extends Controller
{
    private const WINDOW = 1000;

    private const PER_PAGE = 50;

    public function index(Request $request): View
    {
        $query = trim((string) $request->input('q', ''));
        $bucketFilter = (string) $request->input('bucket', 'all');
        $categoryFilter = (string) $request->input('categoria', 'all');
        $userFilter = (string) $request->input('usuario', 'all');
        $dataInicio = (string) $request->input('data_inicio', '');
        $dataFim = (string) $request->input('data_fim', '');
        $ocultarRotina = $request->input('ocultar_rotina', '1') !== '0';
        $viewMode = $request->input('visao', 'resumo');
        if (! in_array($viewMode, ['resumo', 'publicacoes', 'consultas'], true)) {
            $viewMode = 'resumo';
        }
        $page = max(1, (int) $request->input('page', 1));

        $builder = AuditLog::with(['user', 'empresa'])->orderByDesc('created_at')->orderByDesc('id');

        if ($categoryFilter !== 'all' && array_key_exists($categoryFilter, AuditLog::categories())) {
            $prefixes = AuditLog::prefixesForCategory($categoryFilter);
            $builder->where(function ($q) use ($prefixes) {
                foreach ($prefixes as $prefix) {
                    $q->orWhere('action', $prefix)->orWhere('action', 'like', $prefix.'.%');
                }
            });
        }

        if ($userFilter === 'sistema') {
            $builder->whereNull('user_id');
        } elseif ($userFilter !== 'all' && $userFilter !== '') {
            $builder->where('user_id', $userFilter);
        }

        if ($dataInicio !== '') {
            $builder->whereDate('created_at', '>=', $dataInicio);
        }

        if ($dataFim !== '') {
            $builder->whereDate('created_at', '<=', $dataFim);
        }

        if ($query !== '') {
            $builder->where(function ($q) use ($query) {
                $like = '%'.$query.'%';
                $q->where('action', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like))
                    ->orWhereHas('empresa', fn ($e) => $e->where('nome', 'like', $like));
            });
        }

        // Filtra a rotina ja no banco, antes do limite de janela -- senao os
        // 1000 registros mais recentes ficam dominados por sync/healthcheck
        // e sobra pouco evento "de verdade" pra mostrar depois do filtro.
        if ($viewMode === 'publicacoes') {
            $builder->where('action', 'rpz.version_published');
        } elseif ($viewMode === 'consultas') {
            $builder->where('action', 'rpz.endpoint.downloaded');
        } elseif ($ocultarRotina) {
            $builder->whereNotIn('action', [
                'health.ok', 'rpz.endpoint.downloaded', 'backup.r2_uploaded',
                'rpz.build_started', 'rpz.build_validated', 'rpz.build_unchanged',
            ]);
        }

        // A "severidade" e uma heuristica calculada em PHP sobre o texto da
        // action (AuditLog::bucket), nao um filtro traduzivel direto pra SQL
        // -- entao filtra/pagina sobre uma janela ja reduzida pelos filtros
        // de banco acima (categoria/usuario/periodo/busca), nao mais sobre
        // um corte fixo dos ultimos 200 registros do sistema inteiro.
        $logs = $builder->limit(self::WINDOW)->get();

        if ($bucketFilter !== 'all') {
            $logs = $logs->filter(fn (AuditLog $log) => AuditLog::bucket($log->action) === $bucketFilter)->values();
        }

        $totalFiltered = $logs->count();
        // Uma linha por cliente no resumo, antes de paginar. Falhas e ações humanas continuam individuais.
        $publicationGroups = collect();
        if ($viewMode === 'resumo' && $ocultarRotina) {
            $publicationGroups = $logs->toBase()->filter(fn ($log) => $log->action === 'rpz.version_published'
                && $log->empresa_id !== null && $log->user_id === null)
                ->groupBy('empresa_id')->keyBy(fn ($group) => $group->first()->id);
        }
        $hiddenIds = $publicationGroups->flatMap(fn ($group) => $group->skip(1)->pluck('id'))->flip();
        $rows = $logs->reject(fn ($log) => $hiddenIds->has($log->id))->values();
        $visibleLogs = new LengthAwarePaginator(
            $rows->forPage($page, self::PER_PAGE)->values(),
            $rows->count(),
            self::PER_PAGE,
            $page,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        $recentCount = $logs->filter(fn (AuditLog $log) => $log->created_at->gte(now()->subHours(24)))->count();
        $authFailureCount = $logs->filter(fn (AuditLog $log) => str_contains($log->action, 'login_failed'))->count();
        $destructiveCount = $logs->filter(fn (AuditLog $log) => AuditLog::bucket($log->action) === 'warning')->count();

        // Busca os nomes em lote, sem uma consulta por evento.
        $targetNames = [];
        foreach (['servidor' => \App\Models\Servidor::class, 'lista' => \App\Models\Lista::class, 'empresa' => \App\Models\Empresa::class] as $type => $model) {
            $ids = $visibleLogs->getCollection()->where('target_type', $type)->pluck('target_id')->filter()->unique();
            $targetNames[$type] = $ids->isEmpty() ? collect() : $model::whereIn('id', $ids)->pluck('nome', 'id');
        }

        $visible = $visibleLogs->getCollection();
        $groups = $publicationGroups->only($visible->pluck('id')->all());
        $included = $visible->toBase()->concat($groups->flatten(1))->unique('id');
        $rpzContext = $this->rpzContext($included);
        $summaries = [];
        foreach ($groups as $id => $group) {
            $zones = [];
            $lastByZone = [];
            foreach ($group as $publication) {
                $context = $rpzContext[$publication->id] ?? [];
                if (! isset($context['revision'])) {
                    continue;
                }
                $label = $context['server'] ?? 'Zona da empresa';
                $key = $context['key'];
                $requestLog = $context['requests']->first();
                $zones[$key] ??= [
                    'label' => $label, 'revision' => $context['revision'], 'at' => $publication->created_at,
                    'consulted' => $requestLog !== null,
                ];
                if ($requestLog && (! isset($lastByZone[$key]) || $requestLog->created_at->gt($lastByZone[$key]['at']))) {
                    $lastByZone[$key] = ['revision' => $context['revision'], 'at' => $requestLog->created_at, 'ip' => $requestLog->ip_address];
                }
            }
            if ($zones) {
                // Os números de versão são independentes em cada zona.
                $companyKey = 'company:'.$group->first()->empresa_id;
                $primaryKey = isset($zones[$companyKey]) ? $companyKey : array_key_first($zones);
                $primary = $zones[$primaryKey];
                $last = $lastByZone[$primaryKey] ?? null;
                $summaries[$id] = compact('zones', 'primary', 'last');
            }
        }
        $users = User::orderBy('name')->get(['id', 'name']);

        return view('auditoria.index', compact(
            'visibleLogs', 'totalFiltered', 'recentCount', 'authFailureCount', 'destructiveCount',
            'query', 'bucketFilter', 'categoryFilter', 'userFilter', 'dataInicio', 'dataFim', 'ocultarRotina', 'users', 'targetNames', 'viewMode', 'rpzContext', 'summaries'
        ));
    }

    /** Correlaciona somente a zona e a revisão publicadas, nunca o último IP da empresa. */
    private function rpzContext(\Illuminate\Support\Collection $logs): array
    {
        $contexts = $publications = $serverIds = [];
        foreach ($logs as $log) {
            if (! $log->isRpzGeneration()) {
                continue;
            }

            $description = (string) $log->description;
            if (! preg_match('/\((server|company):(\d+)(?=,|\))/', $description, $match)) {
                continue;
            }
            [, $scope, $id] = $match;
            $key = $scope.':'.$id;
            if ($scope === 'company' && (int) $log->empresa_id !== (int) $id) {
                continue;
            }
            if ($scope === 'server') {
                $serverIds[] = $id;
            }
            $contexts[$log->id] = ['key' => $key, 'server' => $scope === 'server' ? $id : null];
            if ($log->action === 'rpz.version_published' && preg_match('/, revision (\d+)(?=,|\))/', $description, $revision)) {
                $contexts[$log->id]['revision'] = $revision[1];
                $publications[$log->id] = [$key, $revision[1], $log->created_at];
            }
        }

        $servers = $serverIds ? \App\Models\Servidor::whereIn('id', $serverIds)->get(['id', 'nome', 'empresa_id'])->keyBy('id') : collect();
        $byId = $logs->keyBy('id');
        foreach ($contexts as $logId => $context) {
            if ($context['server'] !== null) {
                $server = $servers->get($context['server']);
                $contexts[$logId]['server'] = $server && $server->empresa_id == $byId[$logId]->empresa_id
                    ? $server->nome : 'Servidor #'.$context['server'];
            }
        }

        if (! $publications) {
            return $contexts;
        }

        $requests = \App\Models\ServerSyncLog::query()
            ->whereIn('zone_key', array_unique(array_column($publications, 0)))
            ->whereIntegerInRaw('revision', array_unique(array_column($publications, 1)))
            ->where('created_at', '>=', min(array_column($publications, 2)))
            ->whereNotNull('ip_address')
            ->whereNotIn('ip_address', ['', '::1', '127.0.0.1'])
            ->selectRaw('zone_key, revision, ip_address, MAX(created_at) as created_at')
            ->groupBy('zone_key', 'revision', 'ip_address')
            ->orderByDesc('created_at')->get()
            ->groupBy(fn ($sync) => $sync->zone_key.'@'.$sync->revision);

        foreach ($publications as $logId => [$key, $revision, $publishedAt]) {
            $contexts[$logId]['requests'] = $requests->get($key.'@'.$revision, collect())
                ->filter(fn ($sync) => $sync->created_at->gte($publishedAt));
        }

        return $contexts;
    }
}
