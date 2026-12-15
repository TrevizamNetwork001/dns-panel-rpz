@extends('layouts.app')

@section('title', 'botnet.cl — C2')

@section('content')
    @include('listas.partials.admin-detail-styles')
    <div class="source-detail botnet-detail">
        <nav class="source-breadcrumb" aria-label="Navegação">
            <a href="{{ route('listas.index') }}">Fontes</a>
            <x-ui-icon name="chevron" size="13" />
            <span>botnet.cl — C2</span>
        </nav>

        <div class="page-heading">
            <div>
                <h1>botnet.cl — C2</h1>
                <p>Endereços IPv4 e IPv6 de servidores de comando e controle.</p>
            </div>
            @if ($publishedAt)
                <div class="page-actions">
                    <a href="{{ route('rpz.botnet-c2') }}" class="button button-primary">Abrir zona RPZ</a>
                </div>
            @endif
        </div>

        <div class="source-detail-grid">
            <section class="panel" aria-labelledby="botnet-summary-title">
                <div class="panel-header">
                    <h2 id="botnet-summary-title">Resumo operacional</h2>
                    <span class="status-pill {{ $publishedAt ? 'is-active' : 'is-inactive' }}" @if ($publishedAt) style="white-space:nowrap;word-break:normal;overflow-wrap:normal;flex-shrink:0" @endif>
                        {{ $publishedAt ? 'Ativa' : 'Aguardando publicação' }}
                    </span>
                </div>
                <dl class="details-list">
                    <div><dt>Origem</dt><dd>Externa</dd></div>
                    <div><dt>Distribuição</dt><dd>Zona dedicada · <code>botnet-c2.rpz</code></dd></div>
                    <div><dt>IPs publicados</dt><dd class="source-number">{{ $ipCount === null ? '—' : number_format($ipCount, 0, ',', '.') }}</dd></div>
                    <div>
                        <dt>Última publicação</dt>
                        <dd>
                            @if ($publishedAt)
                                <time datetime="{{ $publishedAt->toIso8601String() }}">{{ $publishedAt->format('d/m/Y H:i:s') }}</time>
                            @else
                                —
                            @endif
                        </dd>
                    </div>
                </dl>
            </section>

            <section class="panel source-sync" aria-labelledby="botnet-sync-title">
                <div class="panel-header"><h2 id="botnet-sync-title">Sincronização automática</h2></div>
                <dl class="details-list">
                    <div><dt>Intervalo de consulta</dt><dd>{{ \App\Services\BotnetRpzPublication::POLL_MINUTES }} minutos</dd></div>
                    <div><dt>URL do feed</dt><dd><a href="{{ \App\Services\BotnetRpzPublication::FEED_URL }}">Abrir feed JSON</a></dd></div>
                </dl>
            </section>
        </div>

        <section class="source-history" aria-labelledby="botnet-history-title">
            <div class="page-heading">
                <div>
                    <h2 id="botnet-history-title">Histórico de alterações</h2>
                    <p>Adições e remoções registradas desde a ativação do histórico.</p>
                </div>
                <form action="{{ route('listas.botnet-c2') }}" method="GET" class="source-period-filter">
                    <label for="periodo">Período</label>
                    <div>
                        <select class="form-control" id="periodo" name="periodo" onchange="this.form.requestSubmit()">
                            <option value="hoje" @selected($periodo === 'hoje')>Hoje</option>
                            <option value="7dias" @selected($periodo === '7dias')>Últimos 7 dias</option>
                            <option value="30dias" @selected($periodo === '30dias')>Últimos 30 dias</option>
                        </select>
                        <button class="button button-secondary" type="submit">Exibir</button>
                    </div>
                </form>
            </div>
            @include('listas.partials.source-history-chart', ['unidade' => 'IPs'])
        </section>
    </div>
@endsection
