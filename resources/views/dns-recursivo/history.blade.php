@extends('layouts.app')
@section('title', 'Histórico · '.$server->name)

@section('content')
@include('dns-recursivo.styles')
<div class="recursive-dns">
    <div class="page-heading page-heading-compact">
        <div>
            <a href="{{ route('dns-recursivo.index') }}">DNS Recursivo</a>
            <h1>{{ $server->name }}</h1>
        </div>
    </div>
    @include('dns-recursivo.management-nav')
    <section class="panel form-panel">
        <h2>Histórico de operações</h2>
        @if ($events->isEmpty())
            <p>Nenhuma operação registrada pelo painel para este servidor.</p>
        @else
            <div class="table-responsive">
                <table class="data-table">
                    <thead><tr><th>Data</th><th>Operador</th><th>Resultado</th><th>Registro</th></tr></thead>
                    <tbody>
                        @foreach ($events as $event)
                            <tr>
                                <td>{{ $event->created_at?->format('d/m/Y H:i') }}</td>
                                <td>{{ $event->user?->name ?? '—' }}</td>
                                <td>{{ match (str($event->action)->afterLast('.')->value()) {
                                    'confirmed' => 'Confirmado', 'completed' => 'Concluído', 'failed' => 'Falhou', default => 'Registrado',
                                } }}</td>
                                <td>{{ $event->description }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>
    {{ $events->links('pagination.compact') }}
</div>
@endsection
