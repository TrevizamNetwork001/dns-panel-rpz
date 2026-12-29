<?php

namespace App\Http\Controllers;

use App\Models\AnatelImport;
use App\Models\AuditLog;
use App\Models\Empresa;
use App\Models\Lista;
use App\Models\Servidor;
use App\Services\BotnetRpzPublication;
use App\Services\ExternalListaSyncer;
use App\Services\RpzDirtyMarker;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

class ListaController extends Controller
{
    public function __construct(private RpzDirtyMarker $rpzDirty) {}

    public function index(): View
    {
        $user = Auth::user();

        if ($user->isAdmin()) {
            return $this->adminSources();
        }

        $query = Lista::with('empresa')
            ->withCount(['dominios as dominios_ativos_count' => fn ($q) => $q->where('ativo', true)]);

        $query->orderBy('nome')->orderByDesc('id');

        if ($user->isCliente()) {
            $query->where(function ($q) use ($user) {
                $q->whereNull('empresa_id')->orWhere('empresa_id', $user->empresa_id);
            });
        }

        $listasAtivas = (clone $query)->where('status', 'active')->count();
        $listas = $query->paginate(20);

        return view('listas.cliente', compact('listas', 'listasAtivas'));
    }

    private function adminSources(): View
    {
        $fontes = Lista::query()->orderBy('nome')->orderByDesc('id')->get();
        // O catálogo exibe a publicação compartilhada uma vez, mesmo com vários vínculos.
        [$vinculosBotnet, $fontes] = $fontes->partition(fn (Lista $lista) => $lista->isBotnetC2());
        if ($vinculosBotnet->isNotEmpty()) {
            $fontes->push($vinculosBotnet->firstWhere('status', 'active') ?? $vinculosBotnet->first());
        }

        $cadastradas = $fontes->count();
        $listasAtivas = $fontes->where('status', 'active')->count();
        $botnet = BotnetRpzPublication::status();

        $botnet['todasEmpresas'] = $vinculosBotnet->isNotEmpty() && (
            $vinculosBotnet->containsStrict('empresa_id', null)
            || Empresa::whereNotIn('id', $vinculosBotnet->pluck('empresa_id'))->doesntExist()
        );

        if ($vinculosBotnet->isEmpty()) {
            $fontes->push(new Lista(['fonte_externa' => Lista::BOTNET_C2]));
        }

        // A ordenação considera todo o catálogo antes de recortar a página.
        $anatelIds = $fontes->filter->isAnatel()->modelKeys();
        $concluidas = $anatelIds === [] ? collect() : AnatelImport::query()
            ->whereIntegerInRaw('lista_id', $anatelIds)
            ->where('status', 'completed')
            ->whereNotNull('finished_at')
            ->selectRaw('lista_id, MAX(finished_at) AS finished_at')
            ->groupBy('lista_id')
            ->get()
            ->keyBy('lista_id');

        $datas = $fontes->mapWithKeys(fn (Lista $lista) => [
            $lista->getKey() => match (true) {
                $lista->isBotnetC2() => $botnet['publishedAt'],
                $lista->isAnatel() => $concluidas->get($lista->getKey())?->finished_at,
                default => $lista->ultimaAtualizacaoFonte(),
            },
        ]);

        $fontes = $fontes->sortByDesc(fn (Lista $lista) => $datas[$lista->getKey()]?->getTimestamp() ?? PHP_INT_MIN);
        $page = LengthAwarePaginator::resolveCurrentPage();
        $items = $fontes->forPage($page, 20)->values();
        $items->filter(fn (Lista $lista) => $lista->exists)->load('empresa')
            ->loadCount(['dominios as dominios_ativos_count' => fn ($q) => $q->where('ativo', true)]);
        $listas = new LengthAwarePaginator($items, $fontes->count(), 20, $page, [
            'path' => LengthAwarePaginator::resolveCurrentPath(),
        ]);

        return view('listas.index', compact('listas', 'listasAtivas', 'datas', 'botnet', 'cadastradas'));
    }

    public function create(): View
    {
        $lista = new Lista;
        if (request('origem') === 'anatel') {
            $lista->forceFill(['nome' => 'ANATEL', 'origem' => 'anatel', 'status' => 'active']);
        }
        $empresas = Empresa::orderBy('nome')->get();

        return view('listas.form', compact('lista', 'empresas'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $servidorIds = $request->input('servidor_ids', []);

        $lista = Lista::create($data);
        $lista->servidores()->sync($servidorIds);
        $this->rpzDirty->markForList($lista->id);

        AuditLog::record('lista.created', "Lista \"{$lista->nome}\" criada", $lista->empresa_id, 'lista', $lista->id);

        if ($lista->isAnatel()) {
            return redirect()->route('anatel.dashboard', ['lista' => $lista->id])
                ->with('status', 'Fonte ANATEL criada. Selecione os PDFs para iniciar a importação.');
        }

        return redirect()->route('listas.show', $lista)->with('status', 'Lista criada com sucesso.');
    }

    public function show(Lista $lista): View
    {
        $this->authorizeAccess($lista);

        // Lista de catálogo é vinculada a servidores de várias empresas: o
        // cliente só pode ver os da própria empresa, nunca os dos outros.
        $user = Auth::user();
        if ($user->isAdmin()) {
            $lista->load('empresa')->loadCount(['dominios', 'dominios as dominios_ativos_count' => fn ($q) => $q->where('ativo', true)]);

            return view('listas.admin-show', compact('lista'));
        }
        $lista->load([
            'empresa',
            'servidores' => fn ($query) => $query
                ->when($user->isCliente(), fn ($proprios) => $proprios->where('empresa_id', $user->empresa_id))
                ->with('empresa'),
        ]);
        $lista->loadCount(['dominios', 'dominios as dominios_ativos_count' => fn ($q) => $q->where('ativo', true)]);
        $dominiosPreview = $lista->dominios()
            ->select(['id', 'lista_id', 'dominio', 'ativo'])
            ->orderBy('dominio')
            ->limit(10)
            ->get();
        if ($lista->isAnatel()) {
            $lista->load(['anatelImports' => fn ($q) => $q->latest()->limit(5)]);
        }

        return view('listas.show', compact('lista', 'dominiosPreview'));
    }

    public function edit(Lista $lista): View
    {
        abort_if($lista->isBotnetC2(), 404);

        $empresas = Empresa::orderBy('nome')->get();
        $lista->load('servidores');

        $servidoresDisponiveis = $lista->empresa_id
            ? Servidor::where('empresa_id', $lista->empresa_id)->orderBy('nome')->get()
            : Servidor::with('empresa')->orderBy('nome')->get();

        return view('listas.form', compact('lista', 'empresas', 'servidoresDisponiveis'));
    }

    public function update(Request $request, Lista $lista): RedirectResponse
    {
        abort_if($lista->isBotnetC2(), 404);

        $data = $this->validated($request);
        $servidorIds = $request->input('servidor_ids', []);
        $servidorIdsAntes = $lista->servidores()->pluck('servidores.id')->all();

        $lista->update($data);
        $lista->servidores()->sync($servidorIds);
        // Marca tanto os servidores que perderam quanto os que ganharam o
        // vinculo -- sync() so deixa visivel o conjunto NOVO depois.
        $this->rpzDirty->markForServers(array_unique(array_merge($servidorIdsAntes, $servidorIds)));

        AuditLog::record('lista.updated', "Lista \"{$lista->nome}\" atualizada", $lista->empresa_id, 'lista', $lista->id);

        if ($lista->isAnatel()) {
            return redirect()->route('anatel.dashboard', ['lista' => $lista->id])
                ->with('status', 'Fonte ANATEL atualizada. Selecione os PDFs para iniciar a importação.');
        }

        return redirect()->route('listas.show', $lista)->with('status', 'Lista atualizada com sucesso.');
    }

    public function destroy(Lista $lista): RedirectResponse
    {
        if ($lista->isExterna()) {
            return back()->withErrors(['lista' => 'Listas de fonte externa não podem ser removidas por aqui. Desative a sincronização em vez disso.']);
        }

        AuditLog::record('lista.destroyed', "Lista \"{$lista->nome}\" removida", $lista->empresa_id, 'lista', $lista->id);

        $serverIds = $lista->servidores()->pluck('servidores.id')->all();
        $lista->delete();
        $this->rpzDirty->markForServers($serverIds);

        return redirect()->route('listas.index')->with('status', 'Lista removida.');
    }

    public function toggleSync(Lista $lista): RedirectResponse
    {
        abort_if($lista->isBotnetC2(), 404);

        if (! $lista->isExterna()) {
            abort(404);
        }

        $lista->update(['sync_ativo' => ! $lista->sync_ativo]);

        AuditLog::record(
            $lista->sync_ativo ? 'lista.externa.sync_habilitado' : 'lista.externa.sync_pausado',
            "Sincronização automática da lista \"{$lista->nome}\" ".($lista->sync_ativo ? 'reativada' : 'pausada'),
            null,
            'lista',
            $lista->id
        );

        return back()->with('status', $lista->sync_ativo
            ? 'Sincronização automática reativada.'
            : 'Sincronização automática pausada — a lista fica como está até você reativar.');
    }

    public function history(Lista $lista, Request $request): View
    {
        $this->authorizeAccess($lista);

        $periodo = $request->input('periodo', 'hoje');

        $desde = match ($periodo) {
            '7dias' => now()->subDays(7)->startOfDay(),
            '30dias' => now()->subDays(30)->startOfDay(),
            default => now()->startOfDay(),
        };

        $limiteDetalhe = 200;

        $adicionadosCount = $lista->dominios()->where('created_at', '>=', $desde)->count();
        $removidosCount = $lista->dominios()->where('ativo', false)->where('updated_at', '>=', $desde)->count();

        $mostrarDetalhe = ($adicionadosCount + $removidosCount) <= $limiteDetalhe;

        $adicionados = $mostrarDetalhe
            ? $lista->dominios()->where('created_at', '>=', $desde)->orderByDesc('created_at')->get()
            : collect();

        $removidos = $mostrarDetalhe
            ? $lista->dominios()->where('ativo', false)->where('updated_at', '>=', $desde)->orderByDesc('updated_at')->get()
            : collect();

        $totalAtivos = $lista->dominios()->where('ativo', true)->count();

        $diario = $this->serieDiaria($lista, $desde);

        return view(Auth::user()->isAdmin() ? 'listas.admin-historico' : 'listas.historico', compact(
            'lista', 'periodo', 'desde', 'adicionados', 'removidos', 'totalAtivos', 'diario',
            'adicionadosCount', 'removidosCount', 'mostrarDetalhe'
        ));
    }

    public function syncNow(Lista $lista, ExternalListaSyncer $syncer): RedirectResponse
    {
        abort_if($lista->isBotnetC2(), 404);

        if (! $lista->isExterna()) {
            abort(404);
        }

        $resultado = $syncer->syncAndLog($lista);

        return match ($resultado['status']) {
            'ok' => back()->with('status', "Sincronizado agora: {$resultado['total']} ativos, {$resultado['adicionados']} novos, {$resultado['removidos']} desativados."),
            'pausada' => back()->withErrors(['lista' => 'Sincronização está pausada — reative antes de sincronizar.']),
            'erro' => back()->withErrors(['lista' => 'Falha ao sincronizar: '.($resultado['motivo'] ?? 'erro desconhecido')]),
            default => back(),
        };
    }

    /**
     * Serie diaria de adicionados/removidos entre $desde e hoje, pro grafico
     * de historico. Sempre agregado por dia (poucos pontos), independente do
     * tamanho da lista -- diferente das tabelas detalhadas, nao tem limite.
     *
     * @return array<int, array{dia: string, adicionados: int, removidos: int}>
     */
    private function serieDiaria(Lista $lista, Carbon $desde): array
    {
        $adicionadosPorDia = DB::table('dominios')
            ->selectRaw('DATE(created_at) as dia, COUNT(*) as total')
            ->where('lista_id', $lista->id)
            ->where('created_at', '>=', $desde)
            ->groupBy('dia')
            ->pluck('total', 'dia');

        $removidosPorDia = DB::table('dominios')
            ->selectRaw('DATE(updated_at) as dia, COUNT(*) as total')
            ->where('lista_id', $lista->id)
            ->where('ativo', false)
            ->where('updated_at', '>=', $desde)
            ->groupBy('dia')
            ->pluck('total', 'dia');

        $dias = [];
        $cursor = $desde->copy()->startOfDay();
        $hoje = now()->startOfDay();

        while ($cursor->lte($hoje)) {
            $chave = $cursor->toDateString();
            $dias[] = [
                'dia' => $chave,
                'adicionados' => (int) ($adicionadosPorDia[$chave] ?? 0),
                'removidos' => (int) ($removidosPorDia[$chave] ?? 0),
            ];
            $cursor->addDay();
        }

        return $dias;
    }

    private function authorizeAccess(Lista $lista): void
    {
        $user = Auth::user();

        if ($user->isCliente() && $lista->empresa_id !== null && $lista->empresa_id !== $user->empresa_id) {
            abort(403);
        }
    }

    private function validated(Request $request): array
    {
        $empresaId = $request->input('empresa_id');
        $data = $request->validate([
            'empresa_id' => ['nullable', 'exists:empresas,id'],
            'tenant_api_write' => ['sometimes', 'boolean'],
            'nome' => ['required', 'string', 'max:255'],
            'descricao' => ['nullable', 'string'],
            'status' => ['required', 'in:active,inactive'],
            'origem' => ['nullable', 'in:manual,externa,anatel'],
            'fonte_url' => ['nullable', 'url', 'max:500', 'required_if:origem,externa'],
            'fonte_formato' => ['nullable', 'in:hostfile,plain,unbound_local_zone'],
            'servidor_ids' => ['nullable', 'array'],
            'servidor_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('servidores', 'id')->where(function ($query) use ($empresaId) {
                    if ($empresaId !== null) {
                        $query->where('empresa_id', $empresaId);
                    }
                }),
            ],
        ]);

        $data['empresa_id'] = $data['empresa_id'] ?? null;
        $data['origem'] = $data['origem'] ?? 'manual';

        $data['tenant_api_write'] = $data['empresa_id'] !== null
            && $data['origem'] === 'manual' && ($data['tenant_api_write'] ?? false);

        if ($data['origem'] === 'externa') {
            $data['fonte_formato'] = $data['fonte_formato'] ?? 'hostfile';
            $data['fonte_externa'] = $data['fonte_externa'] ?? 'custom';
            if (! $request->route('lista')?->exists) {
                $data['sync_ativo'] = true;
            }
        } else {
            $data['fonte_url'] = null;
            $data['fonte_externa'] = null;
        }

        return $data;
    }
}
