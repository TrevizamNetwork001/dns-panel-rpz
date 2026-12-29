<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Dominio;
use App\Models\Empresa;
use App\Models\Lista;
use App\Models\ServerSyncLog;
use App\Models\Servidor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(): View
    {
        $user = Auth::user();

        if ($user->isCliente()) {
            return $this->clienteDashboard($user);
        }

        $limiteConsulta = now()->subDays(2);
        $endpoints = Servidor::query()->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw("COUNT(CASE WHEN status = 'active' THEN 1 END) AS ativos")
            ->selectRaw('COUNT(CASE WHEN last_synced_at > ? THEN 1 END) AS recentes', [$limiteConsulta])
            ->selectRaw('COUNT(CASE WHEN last_synced_at <= ? THEN 1 END) AS atrasados', [$limiteConsulta])
            ->selectRaw('COUNT(*) - COUNT(last_synced_at) AS sem_consulta')
            ->first();
        $totalServidoresAtivos = (int) $endpoints->ativos;
        $totalServidoresTotal = (int) $endpoints->total;
        $servidoresAtencao = Servidor::comPendenciaOperacional()->count();
        $resumoEndpoints = [
            'normal' => (int) $endpoints->recentes,
            'atencao' => (int) $endpoints->atrasados,
            'sem_consulta' => (int) $endpoints->sem_consulta,
        ];

        $contagem = "COUNT(*) AS total, COUNT(CASE WHEN status = 'active' THEN 1 END) AS ativos";
        $empresas = Empresa::query()->toBase()->selectRaw($contagem)->first();
        $totalEmpresas = (int) $empresas->ativos;
        $totalEmpresasTotal = (int) $empresas->total;
        $listas = Lista::query()->toBase()->selectRaw($contagem)->first();
        $totalListasAtivas = (int) $listas->ativos;
        $totalListasTotal = (int) $listas->total;
        $totalDominiosAtivos = Dominio::where('ativo', true)->count();

        $servidores = Servidor::with('empresa')
            ->withCount(['allowedIps as ips_pendentes_count' => fn ($ips) => $ips->where('status', 'pending')])
            ->orderByRaw("CASE WHEN status = 'active' THEN 0 ELSE 1 END")
            ->orderByDesc('ips_pendentes_count')
            ->orderByRaw('CASE WHEN last_synced_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('last_synced_at')
            ->orderBy('id')
            ->take(4)
            ->get();

        $atividadeRecente = $this->atividadeRecente();

        return view('dashboard.index', compact(
            'totalEmpresas',
            'totalEmpresasTotal',
            'totalServidoresAtivos',
            'totalServidoresTotal',
            'servidoresAtencao',
            'totalListasAtivas',
            'totalListasTotal',
            'totalDominiosAtivos',
            'servidores',
            'resumoEndpoints',
            'atividadeRecente',
        ));
    }

    /**
     * Formata um timestamp em portugues, com granularidade fina (min/h) para
     * atividade recente -- o app roda com APP_LOCALE=en, entao Carbon::diffForHumans()
     * sairia em ingles; por isso o texto e montado na mao aqui, no mesmo
     * espirito do "ha X dias" que ja existia no resto do painel.
     */
    public static function relativoPt(?Carbon $data): string
    {
        if ($data === null) {
            return 'nunca';
        }

        $segundos = (int) $data->diffInSeconds(now());

        if ($segundos < 60) {
            return 'agora mesmo';
        }

        if ($segundos < 3600) {
            $min = intdiv($segundos, 60);

            return "há {$min} min";
        }

        if ($segundos < 86400) {
            $horas = intdiv($segundos, 3600);

            return "há {$horas} h";
        }

        $dias = intdiv($segundos, 86400);

        return "há {$dias} ".($dias === 1 ? 'dia' : 'dias');
    }

    /**
     * Titulo curto + icone/cor pra um evento da auditoria no feed "Atividade
     * recente" -- mapeado por acao especifica (nao por categoria generica),
     * pra bater com o texto real de cada tipo de evento que o app registra.
     *
     * @return array{titulo: string, icone: string, cor: string}
     */
    private static function atividadeInfo(string $action): array
    {
        return match (true) {
            $action === 'auth.login' => ['titulo' => 'Login realizado', 'icone' => 'seguranca', 'cor' => 'muted'],
            $action === 'auth.login_failed' => ['titulo' => 'Falha de login', 'icone' => 'seguranca', 'cor' => 'danger'],
            $action === 'auth.logout' => ['titulo' => 'Sessão encerrada', 'icone' => 'seguranca', 'cor' => 'muted'],
            $action === 'auth.password_changed' => ['titulo' => 'Senha alterada', 'icone' => 'seguranca', 'cor' => 'muted'],
            $action === 'configuracoes.telegram_atualizado' => ['titulo' => 'Configuração atualizada', 'icone' => 'sistema', 'cor' => 'muted'],
            $action === 'empresa.cadastro_publico' => ['titulo' => 'Empresa cadastrada', 'icone' => 'empresa', 'cor' => 'cyan'],
            $action === 'empresa.created' => ['titulo' => 'Empresa criada', 'icone' => 'empresa', 'cor' => 'cyan'],
            $action === 'empresa.destroyed' => ['titulo' => 'Empresa removida', 'icone' => 'empresa', 'cor' => 'danger'],
            $action === 'empresa.updated' => ['titulo' => 'Empresa atualizada', 'icone' => 'empresa', 'cor' => 'cyan'],
            str_starts_with($action, 'health.') => ['titulo' => 'Alerta de saúde do servidor', 'icone' => 'sistema', 'cor' => 'warning'],
            $action === 'licenca.created' => ['titulo' => 'Licença criada', 'icone' => 'licenca', 'cor' => 'amber'],
            $action === 'licenca.destroyed' => ['titulo' => 'Licença removida', 'icone' => 'licenca', 'cor' => 'danger'],
            $action === 'licenca.updated' => ['titulo' => 'Licença atualizada', 'icone' => 'licenca', 'cor' => 'amber'],
            $action === 'lista.created' => ['titulo' => 'Fonte criada', 'icone' => 'fonte', 'cor' => 'green'],
            $action === 'lista.destroyed' => ['titulo' => 'Fonte removida', 'icone' => 'fonte', 'cor' => 'danger'],
            $action === 'lista.updated' => ['titulo' => 'Fonte atualizada', 'icone' => 'fonte', 'cor' => 'cyan'],
            $action === 'lista.externa.sync' => ['titulo' => 'Fonte sincronizada', 'icone' => 'fonte', 'cor' => 'green'],
            $action === 'lista.externa.sync_falhou' => ['titulo' => 'Falha na sincronização', 'icone' => 'fonte', 'cor' => 'danger'],
            $action === 'lista.externa.sync_habilitado' => ['titulo' => 'Sincronização reativada', 'icone' => 'fonte', 'cor' => 'green'],
            $action === 'lista.externa.sync_pausado' => ['titulo' => 'Sincronização pausada', 'icone' => 'fonte', 'cor' => 'warning'],
            $action === 'rpz.endpoint.downloaded' => ['titulo' => 'Zona RPZ baixada', 'icone' => 'endpoint', 'cor' => 'violet'],
            $action === 'servidor.created' => ['titulo' => 'Endpoint cadastrado', 'icone' => 'endpoint', 'cor' => 'violet'],
            $action === 'servidor.destroyed' => ['titulo' => 'Endpoint removido', 'icone' => 'endpoint', 'cor' => 'danger'],
            $action === 'servidor.updated' => ['titulo' => 'Endpoint atualizado', 'icone' => 'endpoint', 'cor' => 'violet'],
            $action === 'servidor.ips.added' => ['titulo' => 'IP liberado', 'icone' => 'seguranca', 'cor' => 'cyan'],
            $action === 'servidor.ips.removed' => ['titulo' => 'IP removido', 'icone' => 'seguranca', 'cor' => 'warning'],
            $action === 'servidor.ip_restriction_enabled' => ['titulo' => 'Restrição de IP ativada', 'icone' => 'seguranca', 'cor' => 'cyan'],
            $action === 'servidor.ip_restriction_disabled' => ['titulo' => 'Restrição de IP desativada', 'icone' => 'seguranca', 'cor' => 'warning'],
            $action === 'sugestao.approved' => ['titulo' => 'Sugestão aprovada', 'icone' => 'sugestao', 'cor' => 'amber'],
            $action === 'sugestao.created' => ['titulo' => 'Sugestão enviada', 'icone' => 'sugestao', 'cor' => 'amber'],
            $action === 'sugestao.rejected' => ['titulo' => 'Sugestão rejeitada', 'icone' => 'sugestao', 'cor' => 'danger'],
            $action === 'user.created' => ['titulo' => 'Usuário criado', 'icone' => 'usuario', 'cor' => 'violet'],
            $action === 'user.destroyed' => ['titulo' => 'Usuário removido', 'icone' => 'usuario', 'cor' => 'danger'],
            $action === 'user.password_reset' => ['titulo' => 'Senha redefinida', 'icone' => 'usuario', 'cor' => 'violet'],
            $action === 'user.updated' => ['titulo' => 'Usuário atualizado', 'icone' => 'usuario', 'cor' => 'violet'],
            default => ['titulo' => AuditLog::actionLabel($action), 'icone' => 'sistema', 'cor' => 'muted'],
        };
    }

    private static function atividadeDescricao(AuditLog $log): string
    {
        return $log->displayDescription();
    }

    /**
     * "Atividade recente" mistura dois tipos de evento real: acoes da
     * auditoria (AuditLog) e consultas de endpoints ao RPZ (ServerSyncLog,
     * a mesma tabela ja usada na pagina de cada endpoint). Sao tabelas
     * separadas porque tem naturezas diferentes -- auditoria e "quem fez o
     * que", sync log e "quando o Unbound do cliente buscou a zona" -- entao
     * cada linha vira um array normalizado {tipo, timestamp, titulo, icone,
     * cor, descricao} pra a view nao precisar saber a origem.
     *
     * @return Collection<int, array{timestamp: Carbon, titulo: string, icone: string, cor: string, descricao: string}>
     */
    private function atividadeRecente()
    {
        $auditoria = AuditLog::where('action', '!=', 'health.ok')
            ->orderByDesc('id')
            ->take(8)
            ->get()
            ->map(function (AuditLog $log) {
                $info = self::atividadeInfo($log->action);

                return [
                    'timestamp' => $log->created_at,
                    'titulo' => $info['titulo'],
                    'icone' => $info['icone'],
                    'cor' => $info['cor'],
                    'descricao' => self::atividadeDescricao($log),
                ];
            });

        $sincronizacoes = ServerSyncLog::with('servidor:id,nome')
            ->orderByDesc('id')
            ->take(8)
            ->get()
            ->map(function (ServerSyncLog $log) {
                $nome = $log->servidor->nome ?? "endpoint #{$log->servidor_id}";

                return [
                    'timestamp' => $log->created_at,
                    'titulo' => 'Endpoint consultou RPZ',
                    'icone' => 'endpoint',
                    'cor' => 'violet',
                    'descricao' => "{$nome} consultou o RPZ com sucesso (".number_format($log->dominios_count, 0, ',', '.').' domínios entregues)',
                ];
            });

        return $auditoria->concat($sincronizacoes)
            ->sortByDesc('timestamp')
            ->take(5)
            ->values();
    }

    /**
     * Quantas vezes os servidores informados buscaram a zona em cada um dos
     * últimos $dias dias (dias sem consulta entram com 0, pro gráfico não
     * "pular" datas).
     *
     * @param  \Illuminate\Support\Collection<int, int>  $servidorIds
     * @return list<array{data: Carbon, total: int}>
     */
    private function atualizacoesPorDia($servidorIds, int $dias = 30): array
    {
        $inicio = now()->subDays($dias - 1)->startOfDay();

        $porDia = $servidorIds->isEmpty() ? collect() : ServerSyncLog::query()
            ->whereIn('servidor_id', $servidorIds)
            ->where('created_at', '>=', $inicio)
            ->selectRaw('date(created_at) as dia, count(*) as total')
            ->groupBy('dia')
            ->pluck('total', 'dia');

        $pontos = [];
        for ($i = 0; $i < $dias; $i++) {
            $data = $inicio->copy()->addDays($i);
            $pontos[] = ['data' => $data, 'total' => (int) ($porDia[$data->toDateString()] ?? 0)];
        }

        return $pontos;
    }

    private function clienteDashboard($user): View
    {
        $empresa = $user->empresa;

        $totalServidores = $empresa ? $empresa->servidores()->count() : 0;
        $totalListas = $empresa
            ? Lista::where(function ($q) use ($empresa) {
                $q->whereNull('empresa_id')->orWhere('empresa_id', $empresa->id);
            })->where('status', 'active')->count()
            : 0;

        $servidorIds = $empresa ? $empresa->servidores()->pluck('id') : collect();
        $totalDominios = $totalDominiosAtivos = 0;
        if ($servidorIds->isNotEmpty()) {
            // Filtra as listas antes da contagem, mesmo quando vários servidores usam a mesma lista.
            $listasVinculadas = Lista::query()->select('id')
                ->whereHas('servidores', fn ($query) => $query->whereIn('servidores.id', $servidorIds));
            $totais = Dominio::whereIn('lista_id', $listasVinculadas)
                ->selectRaw('COUNT(*) AS total, COUNT(CASE WHEN ativo = ? THEN 1 END) AS ativos', [true])
                ->toBase()->first();
            $totalDominios = (int) $totais->total;
            $totalDominiosAtivos = (int) $totais->ativos;
        }

        $servidores = $empresa
            ? $empresa->servidores()->orderByRaw('last_synced_at IS NULL, last_synced_at DESC')->get()
            : collect();

        $licencas = $empresa
            ? $empresa->licencas()->orderByDesc('starts_at')->orderByDesc('id')->get()
            : collect();
        $capacidadeLicenca = $licencas->filter->isValid()->sum('max_servidores');
        $estadoLicenca = $capacidadeLicenca > 0
            ? null
            : ($licencas->first()?->unavailableSummary() ?? 'Sem licença ativa');

        $graficoAtualizacoes = $this->atualizacoesPorDia($servidorIds);
        $dnsSelecionado = request()->query('dns');
        $dnsSelecionado = is_string($dnsSelecionado) && $servidorIds->containsStrict((int) $dnsSelecionado)
            ? (int) $dnsSelecionado : null;
        $coresDns = ['#0891b2', '#e87924', '#a855f7', '#16a34a', '#e11d48', '#6366f1'];
        $seriesDns = $servidores->sortBy('id')->values()->map(function ($servidor) use ($coresDns) {
            return [
                'id' => $servidor->id,
                'nome' => $servidor->nome,
                'cor' => $coresDns[$servidor->id - 1] ?? 'hsl('.round(fmod($servidor->id * 137.508, 360), 3).', 65%, 48%)',
                'pontos' => [],
            ];
        });
        $contagensDns = $servidorIds->isEmpty() ? collect() : ServerSyncLog::query()
            ->whereIn('servidor_id', $servidorIds)
            ->where('created_at', '>=', now()->subDays(29)->startOfDay())
            ->selectRaw('servidor_id, date(created_at) as dia, count(*) as total')
            ->groupBy('servidor_id', 'dia')->get()->groupBy('servidor_id');
        $seriesDns = $seriesDns->map(function ($serie) use ($contagensDns, $graficoAtualizacoes) {
            $totais = $contagensDns->get($serie['id'], collect())->pluck('total', 'dia');
            $serie['pontos'] = array_map(fn ($ponto) => [
                'data' => $ponto['data'],
                'total' => (int) ($totais[$ponto['data']->toDateString()] ?? 0),
            ], $graficoAtualizacoes);

            return $serie;
        });

        $periodoInicio = now()->subDays(29)->startOfDay();
        $logsPeriodo = $servidorIds->isEmpty() ? collect() : ServerSyncLog::query()
            ->whereIn('servidor_id', $servidorIds)
            ->where('created_at', '>=', $periodoInicio)
            ->orderBy('created_at')
            ->get(['created_at']);
        $ultimaSincronizacao = $logsPeriodo->last()?->created_at;
        if ($ultimaSincronizacao === null && ! $servidorIds->isEmpty()) {
            $ultimaSincronizacao = ServerSyncLog::whereIn('servidor_id', $servidorIds)->max('created_at');
            $ultimaSincronizacao = $ultimaSincronizacao ? Carbon::parse($ultimaSincronizacao) : null;
        }
        $intervalos = $logsPeriodo->pluck('created_at')->sliding(2)->map(fn ($par) => $par->values())->map(fn ($par) => $par[0]->diffInMinutes($par[1]))->filter(fn ($minutos) => $minutos > 0);
        $intervaloMedioMinutos = $intervalos->isNotEmpty() ? (int) round($intervalos->average()) : null;
        $coberturaLicenca = $capacidadeLicenca > 0 ? min(100, (int) round(($totalServidores / $capacidadeLicenca) * 100)) : null;
        $statusServidores = [
            'normal' => $servidores->filter(fn ($servidor) => $servidor->last_synced_at !== null && $servidor->diasSemSincronizar() < 2)->count(),
            'atencao' => $servidores->filter(fn ($servidor) => $servidor->last_synced_at !== null && $servidor->diasSemSincronizar() >= 2)->count(),
            'sem_consulta' => $servidores->whereNull('last_synced_at')->count(),
        ];

        return view('dashboard.cliente', compact(
            'graficoAtualizacoes',
            'seriesDns',
            'dnsSelecionado',
            'empresa',
            'totalServidores',
            'totalListas',
            'totalDominios',
            'totalDominiosAtivos',
            'servidores',
            'capacidadeLicenca',
            'estadoLicenca',
            'logsPeriodo',
            'ultimaSincronizacao',
            'intervaloMedioMinutos',
            'coberturaLicenca',
            'statusServidores',
        ));
    }
}
