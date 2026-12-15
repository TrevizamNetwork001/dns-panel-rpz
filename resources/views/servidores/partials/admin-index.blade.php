@include('servidores.partials.admin-index-styles')

<style>
    .page-content.admin-refined .rpz-inventory .page-heading h1 { font-size: clamp(22px, 2vw, 26px); }
    .page-content.admin-refined .rpz-inventory .page-heading { padding: 16px 20px; margin-bottom: 16px; }
    .rpz-inventory .inventory-actions { display: flex; flex-wrap: wrap; gap: 8px; }
    .rpz-inventory .endpoint-filters[hidden] { display: none; }
    .rpz-inventory .endpoint-filters label { font-size: 12px; }
    .page-content.admin-refined .rpz-inventory .status-pill { font-size: 11px; padding: 3px 7px; }
    @media (min-width: 601px) {
        .rpz-inventory .admin-compact-table { --inventory-space: calc(100% - 246px); }
        .page-content.admin-refined .rpz-inventory .admin-compact-table th:first-child { width: auto; }
        .rpz-inventory .admin-compact-table th:nth-child(2) { width: calc(var(--inventory-space) * .25); }
        .rpz-inventory .admin-compact-table th:nth-child(3) { width: calc(var(--inventory-space) * .18); }
        .rpz-inventory .admin-compact-table th:nth-child(4) { width: calc(var(--inventory-space) * .25); }
        .page-content.admin-refined .rpz-inventory .admin-compact-table th:nth-child(5) { width: 150px; text-align: center; }
        .page-content.admin-refined .rpz-inventory .admin-compact-table th:last-child { width: 96px; text-align: center; }
        .rpz-inventory .admin-compact-table .endpoint-status-stack { align-items: center; text-align: center; }
        .rpz-inventory .admin-compact-actions { justify-content: center; }
    }
    @media (min-width: 701px) {
        .page-content.admin-refined .rpz-inventory .admin-compact-table td { padding: 12px; }
        .page-content.admin-refined .rpz-inventory .admin-compact-table th { padding: 11px 12px; font-size: 11px; }
    }
    @media (max-width: 600px) {
        .page-content.admin-refined .rpz-inventory .page-heading { padding: 14px; gap: 12px; }
        .page-content.admin-refined .rpz-inventory .inventory-actions .button { padding-inline: 10px; }
        .rpz-inventory .endpoint-filters label { flex-basis: 100%; }
    }
</style>
<div class="admin-endpoints-compact rpz-inventory">
    <div class="page-heading page-heading-compact">
        <div><div class="page-eyebrow"><x-ui-icon name="server" size="14" />Distribuição de listas</div><h1>Endpoints RPZ</h1><p>{{ $servidores->total() }} {{ $servidores->total() === 1 ? 'resultado' : 'resultados' }} · {{ $servidoresAtivos }} {{ $servidoresAtivos === 1 ? 'ativo' : 'ativos' }}</p></div>
        <div class="inventory-actions">
            <button type="button" class="button button-secondary" id="toggle-endpoint-filters"
                aria-controls="endpoint-filters" aria-expanded="{{ request()->anyFilled(['q', 'situacao']) ? 'true' : 'false' }}">
                <x-ui-icon name="search" />Filtros
            </button>
            <a href="{{ route('servidores.create') }}" class="button button-primary"><x-ui-icon name="plus" />Novo endpoint</a>
        </div>
    </div>
    <form id="endpoint-filters" class="endpoint-filters" method="get" action="{{ route('servidores.index') }}">
        <label>Endpoint ou empresa
            <input type="search" class="form-control" name="q" maxlength="100" value="{{ is_string(request('q')) ? mb_substr(request('q'), 0, 100) : '' }}" placeholder="Pesquisar por nome">
        </label>
        <label>Situação
            <select class="form-control" name="situacao">
                @foreach (['' => 'Todas', 'atencao' => 'Ativos com pendências', 'ip' => 'IP pendente', 'sem-consulta' => 'Sem consulta', 'atrasado' => 'Sem consulta há 2 dias ou mais', 'active' => 'Ativo', 'inactive' => 'Inativo'] as $key => $label)
                    <option value="{{ $key }}" @selected(request('situacao') === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <button class="button button-primary">Filtrar</button>
        <a class="button button-secondary" href="{{ route('servidores.index') }}">Limpar</a>
    </form>
    <script>
        (() => {
            const button = document.getElementById('toggle-endpoint-filters');
            const filters = document.getElementById('endpoint-filters');
            filters.hidden = button.getAttribute('aria-expanded') !== 'true';
            button.addEventListener('click', () => {
                filters.hidden = !filters.hidden;
                button.setAttribute('aria-expanded', String(!filters.hidden));
                if (!filters.hidden) filters.querySelector('input').focus();
            });
        })();
    </script>
    <div class="panel admin-endpoints-page">
        @if ($servidores->isEmpty())
            <div class="empty-state empty-state-large"><x-ui-icon name="server" size="32" /><div><strong>Nenhum endpoint encontrado</strong><span>Confira os filtros ou cadastre um endpoint.</span></div></div>
        @else
            <div class="table-responsive"><table class="data-table admin-compact-table">
                <thead><tr><th>Nome</th><th>Tipo</th><th>Listas</th><th>Última consulta</th><th>Status</th><th>Ações</th></tr></thead>
                <tbody>
                @foreach ($servidores as $servidor)
                    @php $dias = $servidor->diasSemSincronizar(); $estadoLabel = $dias === null ? 'Sem consulta' : ($dias >= 2 ? 'Atenção' : 'Normal'); $estadoClasse = $dias === null ? 'is-muted' : ($dias >= 2 ? 'is-warning' : 'is-active'); @endphp
                    <tr>
                        <td data-label="Nome"><a href="{{ route('servidores.show', $servidor) }}" class="table-primary-link admin-server-name"><x-ui-icon name="server" size="18" />{{ $servidor->nome }}</a><small class="admin-server-company">{{ $servidor->empresa->nome }}</small></td>
                        <td data-label="Tipo"><span class="server-icon-label"><x-ui-icon name="server" class="server-muted-icon" />{{ $servidor->tipo_dns === 'mikrotik' ? 'MikroTik (Adlist)' : 'Unbound (RPZ)' }}</span></td>
                        <td data-label="Listas">@if ($servidor->listas->isEmpty())<a href="{{ route('servidores.edit', $servidor) }}" class="inline-link admin-list-empty">nenhuma — escolher</a>@else<a href="{{ route('servidores.show', $servidor) }}" class="inline-link" title="{{ $servidor->listas->pluck('nome')->join(', ') }}">{{ $servidor->listas->count() }} {{ $servidor->listas->count() === 1 ? 'lista' : 'listas' }}</a>@endif</td>
                        <td data-label="Última consulta" class="table-mono"><span class="server-icon-label"><x-ui-icon name="clock" class="server-muted-icon" />{{ \App\Http\Controllers\DashboardController::relativoPt($servidor->last_synced_at) }}</span></td>
                        <td data-label="Status"><div class="endpoint-status-stack"><span class="status-pill server-status-pill {{ $estadoClasse }}" @if ($estadoLabel === 'Normal') title="Consulta recente" @endif><x-ui-icon name="dot" size="14" />{{ $estadoLabel }}</span>@if ($servidor->tipo_dns !== 'mikrotik' && $servidor->unboundVersionAfetada())<span class="status-pill is-warning" title="Unbound {{ $servidor->unboundVersion() }} requer revisão de versão — confira consultas e logs do DNS">Unbound desatualizado</span>@endif<small>{{ $servidor->status === 'active' ? 'Ativo' : 'Inativo' }} no painel</small>@if ($servidor->ips_pendentes_count > 0)<span class="status-pill is-warning">IP aguardando liberação</span>@endif</div></td>
                        <td data-label="Ações"><div class="client-server-actions admin-compact-actions"><a href="{{ route('servidores.edit', $servidor) }}" class="button button-secondary admin-compact-edit" aria-label="Editar {{ $servidor->nome }}" title="Editar"><x-ui-icon name="pencil" size="14" style="width:14px;height:14px;min-width:14px;flex:0 0 14px" /></a><x-actions-menu label="Ações do endpoint {{ $servidor->nome }}"><a href="{{ route('servidores.show', $servidor) }}" class="actions-menu-item">Ver detalhes</a><a href="{{ route('servidores.edit', $servidor) }}" class="actions-menu-item">Editar</a><div class="actions-menu-divider"></div><form action="{{ route('servidores.destroy', $servidor) }}" method="POST">@csrf @method('DELETE')<button type="submit" class="actions-menu-item actions-menu-item-danger" onclick="return confirm('Remover endpoint?')">Remover</button></form></x-actions-menu></div></td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        @endif
    </div>
    {{ $servidores->links('pagination.compact') }}
</div>
