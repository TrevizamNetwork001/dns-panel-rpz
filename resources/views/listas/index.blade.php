@extends('layouts.app')

@section('title', auth()->user()->isAdmin() ? 'Fontes' : 'Listas')

@section('content')
    @php
        $isAdmin = auth()->user()->isAdmin();
    @endphp
    <div class="page-heading page-heading-compact">
        <div>
            @if(auth()->user()->isAdmin())<div class="page-eyebrow"><x-ui-icon name="list" size="14" />Fontes de proteção</div>@endif
            <h1>{{ auth()->user()->isAdmin() ? 'Fontes' : 'Listas' }}</h1>
            <p>{{ $cadastradas }} {{ $cadastradas === 1 ? 'cadastrada' : 'cadastradas' }} · {{ $listasAtivas }} {{ $listasAtivas === 1 ? 'ativa' : 'ativas' }} @if ($listas->total() > $cadastradas) · 1 adicional no catálogo @endif</p>
        </div>
        <div class="page-actions">
            @if (auth()->user()->isAdmin())
            <a href="{{ route('anatel.dashboard') }}" class="button button-secondary">Importar PDFs ANATEL</a>
            <a href="{{ route('listas.create') }}" class="button button-primary">+ Nova fonte</a>
            @endif
        </div>
    </div>

    <div class="panel @if(auth()->user()->isAdmin()) admin-fontes-page @endif">
        @if ($listas->total() === 0)
            <div class="empty-state empty-state-large">
                <div class="empty-state-icon">+</div>
                <div>
                    <strong>{{ auth()->user()->isAdmin() ? 'Nenhuma fonte cadastrada' : 'Nenhuma lista disponível' }}</strong>
                    <span>{{ auth()->user()->isAdmin() ? 'Cadastre a primeira fonte de bloqueio para vincular aos endpoints RPZ.' : 'As listas liberadas para sua empresa aparecerão aqui.' }}</span>
                </div>
            </div>
        @else
            <div class="table-responsive">
                <table class="data-table @if(auth()->user()->isAdmin()) admin-fontes-table @endif">
                    <thead>
                        <tr>
                            <th>{{ auth()->user()->isAdmin() ? 'Nome' : 'Lista' }}</th>
                            <th>Tipo</th>
                            @if (auth()->user()->isAdmin())
                            <th>Empresa · Escopo</th>
                            @endif
                            <th>{{ $isAdmin ? 'Entradas ativas' : 'Domínios ativos' }}</th>
                            @if (auth()->user()->isAdmin())
                            <th aria-sort="descending">Última atualização</th>
                            <th>Status</th>
                            <th class="table-actions-column"></th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($listas as $lista)
                            @if ($isAdmin && $lista->isBotnetC2())
                                @include('listas.botnet-source', $botnet)
                                @continue
                            @endif
                            @php
                                $tipo = $lista->isExterna() && auth()->user()->isAdmin() ? 'Externa' : ($lista->empresa_id ? 'Própria' : 'Catálogo');
                                $tipoClasse = match ($tipo) {
                                    'Externa' => 'is-info',
                                    'Própria' => 'is-active',
                                    default => 'is-muted',
                                };
                                $ultimaAtualizacao = $datas[$lista->getKey()];
                            @endphp
                            <tr>
                                <td data-label="Nome" @class(['admin-fontes-name' => auth()->user()->isAdmin()])>
                                    <a href="{{ route('listas.show', $lista) }}" class="table-primary-link">{{ $lista->nome }}</a>
                                    @if ($lista->descricao)<small class="lista-descricao" style="display:block;margin-top:2px;color:var(--text-muted);font-size:11px;line-height:1.4">{{ $lista->descricao }}</small>@endif
                                </td>
                                <td data-label="Tipo"><span class="status-pill {{ $tipoClasse }}">{{ $tipo }}</span></td>
                                @if (auth()->user()->isAdmin())
                                <td data-label="Empresa · Escopo">{{ $lista->empresa?->nome ?? 'Catálogo (todas)' }}</td>
                                @endif
                                <td data-label="Entradas ativas" class="table-mono">{{ number_format($lista->dominios_ativos_count, 0, ',', '.') }}</td>
                                @if (auth()->user()->isAdmin())
                                <td data-label="Última atualização" class="table-mono">
                                    <time datetime="{{ $ultimaAtualizacao?->toIso8601String() }}" title="{{ $ultimaAtualizacao?->format('d/m/Y H:i:s') ?? 'Sem atualização' }}">
                                        {{ \App\Http\Controllers\DashboardController::relativoPt($ultimaAtualizacao) }}
                                    </time>
                                </td>
                                <td data-label="Status">
                                    <span class="status-pill @if($lista->status === 'active') is-active @else is-inactive @endif">
                                        {{ $lista->status === 'active' ? 'Ativa' : 'Inativa' }}
                                    </span>
                                </td>
                                <td data-label="Ações">
                                    <x-actions-menu label="Ações da fonte {{ $lista->nome }}">
                                            <a href="{{ route('listas.show', $lista) }}" class="actions-menu-item">Ver detalhes</a>
                                            <a href="{{ route('listas.edit', $lista) }}" class="actions-menu-item">Editar</a>
                                            <a href="{{ route('listas.historico', $lista) }}" class="actions-menu-item">Histórico</a>
                                            @if ($lista->isExterna())
                                                <form action="{{ route('listas.toggle-sync', $lista) }}" method="POST">
                                                    @csrf
                                                    @method('PATCH')
                                                    <button type="submit" class="actions-menu-item">{{ $lista->sync_ativo ? 'Pausar sincronização' : 'Reativar sincronização' }}</button>
                                                </form>
                                            @else
                                                <div class="actions-menu-divider"></div>
                                                <form action="{{ route('listas.destroy', $lista) }}" method="POST">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="actions-menu-item actions-menu-item-danger" onclick="return confirm('Remover fonte?')">Remover</button>
                                                </form>
                                            @endif
                                    </x-actions-menu>
                                </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{ $listas->links('pagination.compact') }}
@endsection
