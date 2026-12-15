@extends('layouts.app')
@section('title', 'Revisar instalação do Zabbix Agent 2')

@section('content')
@include('dns-recursivo.styles')
<div class="recursive-dns">
    <div class="page-heading">
        <div class="dns-heading">
            <h1>Revisar instalação do Zabbix</h1>
            <p>{{ $server->name }}</p>
        </div>
    </div>
    <section class="dns-section">
        <h2>Monitoramento do Unbound</h2>
        <dl>
            <dt>Hostname</dt><dd>{{ $profile['hostname'] }}</dd>
            <dt>Destinos da coleta ativa</dt>
            <dd>
                <ul class="dns-review-addresses">
                    @foreach ($profile['endpoints'] as $endpoint)
                        <li><code>{{ $endpoint }}</code></li>
                    @endforeach
                </ul>
            </dd>
            <dt>Item de métricas</dt><dd><code>unbound.stats</code></dd>
        </dl>
        <form class="dns-actions" method="post" action="{{ route('dns-recursivo.zabbix.apply', $server) }}">
            @csrf
            <input type="hidden" name="plan" value="{{ $token }}">
            <a class="button button-secondary" href="{{ route('dns-recursivo.edit', $server) }}">Voltar</a>
            <button type="submit" class="button dns-primary">Confirmar instalação do Zabbix</button>
        </form>
    </section>
</div>
@endsection
