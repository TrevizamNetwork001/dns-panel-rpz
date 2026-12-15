@extends('layouts.app')
@section('title', 'DNS Recursivo')

@section('content')
@include('servidores.partials.admin-index-styles')
@include('dns-recursivo.styles')
<div class="recursive-dns admin-endpoints-compact dns-inventory">
    <div class="page-heading page-heading-compact">
        <div>
            <div class="page-eyebrow"><x-ui-icon name="server" size="14" />Unbound</div>
            <h1>DNS Recursivo</h1>

        </div>
        <a class="button button-primary" href="{{ route('dns-recursivo.create') }}"><x-ui-icon name="plus" />Novo servidor</a>
    </div>

    <div class="dns-management-grid dns-dashboard-summary">
        <div class="panel form-panel dns-dashboard-counts">
            <div><strong>{{ $servers->total() }}</strong><span>Servidores cadastrados</span></div>
            <div><strong>{{ $activeCount }}</strong><span>Ativos na última verificação</span></div>
        </div>
        <section class="panel form-panel">
            <h2>Instalações recentes</h2>
            @forelse ($recent as $install)
                <a class="dns-recent-row" href="{{ route('dns-recursivo.manage', $install->target_id) }}">
                    <span>{{ str($install->description)->before(':') }}</span><time>{{ $install->created_at?->format('d/m/Y H:i') }}</time>
                </a>
            @empty
                <p class="dns-help">Nenhuma instalação registrada no histórico.</p>
            @endforelse
        </section>
    </div>

    <div class="panel admin-endpoints-page">
        @if ($servers->isEmpty())
            <div class="empty-state empty-state-large">
                <x-ui-icon name="server" size="32" />
                <div><strong>Nenhum resolvedor cadastrado</strong><span>Cadastre o primeiro servidor para começar.</span></div>
            </div>
        @else
            <div class="table-responsive">
                <table class="data-table admin-compact-table">
                    <thead>
                        <tr><th>Servidor</th><th>Unbound</th><th>Cliente RPZ</th><th class="table-actions-column">Ações</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($servers as $server)
                            <tr>
                                <td>
                                    <a class="table-primary-link admin-server-name" href="{{ route('dns-recursivo.edit', $server) }}">
                                        <x-ui-icon name="server" size="18" />{{ $server->name }}
                                    </a>
                                    @if ($server->hostname !== $server->name)
                                        <small class="admin-server-company">{{ $server->hostname }}</small>
                                    @endif
                                </td>
                                <td data-label="Unbound">
                                    {{ match (true) {
                                        ($server->diagnostic['active'] ?? null) === '0' => 'Ativo',
                                        ($server->diagnostic['unbound'] ?? null) === '0' => 'Instalado, inativo',
                                        isset($server->diagnostic['unbound']) => 'Não instalado',
                                        default => 'Sem verificação',
                                    } }}
                                </td>
                                <td data-label="Cliente RPZ">{{ $server->empresa?->nome ?? '—' }}</td>
                                <td data-label="Ações">
                                    <div class="admin-compact-actions">
                                        <a class="button button-secondary admin-compact-edit" href="{{ route('dns-recursivo.edit', $server) }}" aria-label="Editar {{ $server->name }}" title="Editar">
                                            <x-ui-icon name="pencil" size="14" />
                                        </a>
                                        @if (isset($server->diagnostic['unbound']) && $server->diagnostic['unbound'] !== '0')
                                            <a class="button button-secondary dns-inventory-install" href="{{ route('dns-recursivo.edit', ['server' => $server, 'instalar' => 1]) }}">Instalar Unbound</a>
                                        @else
                                            <a class="button button-secondary dns-inventory-install" href="{{ route('dns-recursivo.manage', $server) }}">Gerenciar instalação</a>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{ $servers->links('pagination.compact') }}
</div>
@endsection
