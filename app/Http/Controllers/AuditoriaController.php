<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Empresa;
use App\Models\RpzZone;
use App\Models\ServerSyncLog;
use App\Models\User;
use Illuminate\Support\Collection;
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
        if (! in_array($viewMode, ['resumo', 'publicacoes', 'consultas', 'seguranca'], true)) {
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
                $ascii = \Illuminate\Support\Str::ascii($query);
                $q->where('action', 'like', $like)
                    ->orWhere('description', 'like', $like)
                    ->orWhere('ip_address', 'like', $like)
                    ->orWhereHas('user', fn ($u) => $u->where('name', 'like', $like))
                    ->orWhereHas('empresa', fn ($e) => $e->where(fn ($names) => $names
                        ->where('nome', 'like', $like)
                        ->when($ascii !== '' && $ascii !== $query, fn ($q) => $q->orWhere('nome', 'like', '%'.$ascii.'%'))));
            });
        }

        // Filtra a rotina ja no banco, antes do limite de janela -- senao os
        // 1000 registros mais recentes ficam dominados por sync/healthcheck
        // e sobra pouco evento "de verdade" pra mostrar depois do filtro.
        // As revisões dos servidores são independentes da versão da empresa.
        if ($viewMode === 'resumo') {
            $builder->where(function ($query) {
                $query->where('action', '!=', 'rpz.version_published')
                    ->orWhereNull('description')
                    ->orWhere('description', 'not like', '%(server:%');
            });
        }
        $fail2ban = ['security.ip_banned', 'security.ip_unbanned'];
        if ($viewMode === 'seguranca') {
            $builder->whereIn('action', $fail2ban);
        } elseif ($viewMode === 'publicacoes') {
            $builder->where('action', 'rpz.version_published');
        } elseif ($viewMode === 'consultas') {
            $builder->where('action', 'rpz.endpoint.downloaded');
        } elseif ($ocultarRotina) {
            if ($categoryFilter !== 'endpoint') {
                $builder->where('action', '!=', 'rpz.notify.unconfirmed');
            }
            $builder->where(fn ($q) => $q->where('action', '!=', 'lista.externa.sync')->orWhereNull('description')
                    ->orWhere('description', 'not like', 'Lista externa "%" sincronizada: % ativos no feed, 0 novos, 0 desativados'))
                ->where(fn ($q) => $q->where('action', '!=', 'rpz.build_failed')->orWhereNull('description')
                    ->orWhere(fn ($q) => $q->where('description', 'not like', 'Candidato descartado por ficar obsoleto durante o build (%')
                        ->where('description', 'not like', 'Candidato obsoleto no momento da publicacao (%')));
            $builder->where(fn ($q) => $q->where('action', '!=', 'rpz.endpoint.downloaded')->orWhereNotNull('empresa_id'));
            $builder->whereNotIn('action', [
                'health.ok', 'backup.r2_uploaded',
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
        $overview = $viewMode === 'resumo' && $ocultarRotina && $query === '' && $categoryFilter === 'all'
            && $userFilter === 'all' && $bucketFilter === 'all' && $dataInicio === '' && $dataFim === ''
            ? $this->clientOverview() : collect();
        $requestGroups = $publicationGroups = $securityDays = $activityGroups = collect();
        if (in_array($viewMode, ['resumo', 'seguranca'], true) && $ocultarRotina) {
            $securityDays = $logs->toBase()
                ->filter(fn ($log) => in_array($log->action, ['security.ip_banned', 'security.ip_unbanned'], true)
                    && $log->adminSummary(null, null) !== null)
                ->groupBy(fn ($log) => $log->created_at->toDateString())
                ->filter(fn ($day) => $day->count() > 1)
                ->keyBy(fn ($day) => $day->first()->id);
        }
        if ($viewMode === 'resumo' && $ocultarRotina) {
            // A consulta tem horário próprio e não implica uma nova publicação.
            $requestGroups = $logs->toBase()->where('action', 'rpz.endpoint.downloaded')
                ->groupBy('empresa_id');
            $activityGroups = $this->activityGroups($logs);
            $publicationGroups = $logs->toBase()->filter(fn ($log) => $log->action === 'rpz.version_published'
                && $log->empresa_id !== null && $log->user_id === null)
                ->groupBy('empresa_id')->keyBy(fn ($group) => $group->first()->id);
        }
        $hiddenIds = $publicationGroups->concat($requestGroups)->concat($securityDays)->concat($activityGroups)->flatMap(fn ($group) => $group->skip(1)->pluck('id'))->flip();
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
        // A linha do tempo usa a data da publicação. O estado atual já está no quadro de clientes.
        $groups = $groups->reject(fn ($group) => $overview->get($group->first()->empresa_id)['published'] ?? false);
        $included = $visible->toBase()->concat($groups->flatten(1))->unique('id');
        $rpzContext = $this->rpzContext($included);
        $summaries = [];
        foreach ($groups as $id => $group) {
            $primary = $last = null;
            foreach ($group as $publication) {
                $context = $rpzContext[$publication->id] ?? [];
                if (! isset($context['revision']) || $context['key'] !== 'company:'.$publication->empresa_id) {
                    continue;
                }
                $requestLog = $context['requests']->first();
                $primary ??= [
                    'revision' => $context['revision'], 'at' => $publication->created_at,
                    'consulted' => $requestLog !== null,
                ];
                if ($requestLog && (! $last || $requestLog->created_at->gt($last['at']))) {
                    $last = ['revision' => $context['revision'], 'at' => $requestLog->created_at, 'ip' => $requestLog->ip_address];
                }
            }
            if ($primary) {
                $summaries[$id] = compact('primary', 'last');
            }
        }
        // Uma consulta empresarial anterior pode ficar fora da janela de publicações.
        // Não ampliar o período quando o administrador filtrou por data ou evento.
        if ($summaries && $dataInicio === '' && $dataFim === '' && $query === '' && $userFilter === 'all' && $bucketFilter === 'all') {
            $missing = [];
            foreach ($summaries as $id => $summary) {
                if (! $summary['last']) {
                    $missing['company:'.$groups[$id]->first()->empresa_id] = $id;
                }
            }
            if ($missing) {
                $records = $this->latestRequests(array_keys($missing));
                foreach ($records as $record) {
                    $id = $missing[$record->zone_key];
                    $primary = $summaries[$id]['primary'];
                    if ($record->revision < $primary['revision'] && $record->created_at->lt($primary['at'])) {
                        $summaries[$id]['last'] = ['revision' => $record->revision, 'at' => $record->created_at, 'ip' => $record->ip_address];
                    }
                }
            }
        }
        $users = User::orderBy('name')->get(['id', 'name']);

        return view('auditoria.index', compact(
            'visibleLogs', 'totalFiltered', 'recentCount', 'authFailureCount', 'destructiveCount',
            'query', 'bucketFilter', 'categoryFilter', 'userFilter', 'dataInicio', 'dataFim', 'ocultarRotina', 'users', 'targetNames', 'viewMode', 'rpzContext', 'summaries', 'securityDays', 'activityGroups', 'overview'
        ));
    }

    /** Estado atual independente da janela de auditoria e da página do histórico. */
    private function clientOverview(): Collection
    {
        $clients = Empresa::query()->select('id', 'nome')->where('status', 'active')->orderBy('nome')->get();
        if ($clients->isEmpty()) {
            return collect();
        }

        $keys = $clients->map(fn ($client) => 'company:'.$client->id)->all();
        $zones = RpzZone::with('currentVersion:id,rpz_zone_id,revision,published_at,status')
            ->whereIn('zone_key', $keys)->get()->keyBy('zone_key');
        $requests = $this->latestRequests($keys);
        $cutoff = now()->startOfSecond()->subHours(24);

        return $clients->toBase()->mapWithKeys(function ($client) use ($zones, $requests, $cutoff) {
            $key = 'company:'.$client->id;
            $zone = $zones->get($key);
            $version = $zone?->currentVersion;
            $published = $version && $version->rpz_zone_id == $zone->id && $version->status === 'published'
                ? $version->revision : ($zone?->revision ?: null);
            $at = $version?->published_at ?? $zone?->generated_at;
            $last = $requests->get($key);
            [$state, $status, $priority] = match (true) {
                ! $published => ['inactive', 'Sem publicação', 3],
                ($last?->created_at ?? $at)?->lt($cutoff) => ['late', 'Sem consulta há mais de 24 h', 0],
                ! $last => ['waiting', 'Sem consulta registrada', 1],
                (int) $last->revision === (int) $published && (! $at || $last->created_at->gte($at)) => ['current', 'Versão atual consultada', 2],
                default => ['waiting', 'Aguardando atualização', 1],
            };

            return [$client->id => compact('client', 'published', 'at', 'last', 'state', 'status', 'priority')];
        })->sortBy('priority');
    }

    private function latestRequests(array $keys): Collection
    {
        $latest = ServerSyncLog::query()->whereIn('zone_key', $keys)->whereNotNull('revision')
            ->whereNotIn('ip_address', ['', '::1', '127.0.0.1'])
            ->selectRaw('zone_key, revision, created_at, ip_address, ROW_NUMBER() OVER (PARTITION BY zone_key ORDER BY created_at DESC, id DESC) AS position_in_zone');

        return ServerSyncLog::fromSub($latest, 'recent_syncs')->where('position_in_zone', 1)->get()->keyBy('zone_key');
    }

    /** Os registros antigos não têm ID de execução. Agrupar fontes distintas em até cinco minutos. */
    private function activityGroups(Collection $logs): Collection
    {
        $sets = [];
        $cycle = null;
        $seen = [];
        foreach ($logs as $log) {
            $day = $log->created_at->toDateString();
            if ($log->action === 'lista.externa.sync' && preg_match('/^Lista externa "(.+)" sincronizada:/u', (string) $log->description, $match)) {
                if (! $cycle || $cycle->created_at->diffInSeconds($log->created_at, true) > 300
                    || isset($seen[$match[1]]) || $cycle->empresa_id !== $log->empresa_id) {
                    $cycle = $log;
                    $seen = [];
                }
                $seen[$match[1]] = true;
                $key = 'sync:'.$cycle->id;
            } elseif ($log->action === 'rpz.notify.unconfirmed' && $log->target_type === 'servidor' && $log->target_id
                && preg_match('/ para (\\S+): unconfirmed /', (string) $log->description, $match)) {
                $key = implode(':', ['notify', $day, $log->empresa_id, $log->target_id, $match[1]]);
            } elseif ($log->action === 'health.disk_low') {
                $key = 'disk:'.$day;
            } else {
                continue;
            }
            $sets[$key][] = $log;
        }

        return collect($sets)->filter(fn ($set) => count($set) > 1)
            ->mapWithKeys(fn ($set) => [$set[0]->id => collect($set)]);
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
