@extends('layouts.app')

@section('title', 'Histórico — ' . $lista->nome)

@section('content')
    @include('listas.partials.admin-detail-styles')
    <div class="source-history">
    <nav class="source-breadcrumb" aria-label="Navegação"><a href="{{ route('listas.index') }}">Fontes</a><x-ui-icon name="chevron" size="13" /><a href="{{ route('listas.show', $lista) }}">{{ $lista->nome }}</a><x-ui-icon name="chevron" size="13" /><span>Histórico</span></nav>
    <div class="page-heading">
        <div>
            <div class="page-eyebrow"><x-ui-icon name="clock" size="14" />Evolução da fonte</div>
            <h1>Histórico de alterações</h1>
            <p>{{ $lista->nome }} · acompanhe os domínios adicionados e desativados.</p>
        </div>
        <form action="{{ route('listas.historico', $lista) }}" method="GET" class="source-period-filter">
            <label for="periodo">Período</label><div><select class="form-control" id="periodo" name="periodo" onchange="this.form.requestSubmit()">
                <option value="hoje" @selected($periodo === 'hoje')>Hoje</option><option value="7dias" @selected($periodo === '7dias')>Últimos 7 dias</option><option value="30dias" @selected($periodo === '30dias')>Últimos 30 dias</option>
            </select><button type="submit" class="button button-secondary">Exibir</button></div>
        </form>
    </div>

    <div class="metrics-grid">
        <div class="metric-card">
            <div class="metric-card-header">
                <div class="metric-icon cyan">
                    <svg class="ui-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M8 12h8"/></svg>
                </div>
            </div>
            <div class="metric-value">{{ number_format($totalAtivos, 0, ',', '.') }}</div>
            <div class="metric-label">Domínios ativos agora</div>
        </div>

        <div class="metric-card">
            <div class="metric-card-header">
                <div class="metric-icon green">
                    <svg class="ui-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 5v14M5 12h14"/></svg>
                </div>
            </div>
            <div class="metric-value">{{ number_format($adicionadosCount, 0, ',', '.') }}</div>
            <div class="metric-label">Adicionados no período</div>
        </div>

        <div class="metric-card">
            <div class="metric-card-header">
                <div class="metric-icon amber">
                    <svg class="ui-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14"/></svg>
                </div>
            </div>
            <div class="metric-value">{{ number_format($removidosCount, 0, ',', '.') }}</div>
            <div class="metric-label">Removidos no período</div>
        </div>
    </div>

    @include('listas.partials.source-history-chart', ['unidade' => 'Domínios'])

    @if (! $mostrarDetalhe)
        <div class="panel" style="margin-bottom:14px">
            <div class="alert-error" style="margin:0;background:rgba(33,199,232,0.08);border-color:var(--cyan, #21c7e8);color:var(--text)">
                Muitas mudanças nesse período ({{ number_format($adicionadosCount + $removidosCount, 0, ',', '.') }} no total) pra listar domínio por domínio — mostrando só o resumo acima. Normal em listas grandes (feeds de threat intel) com atualização automática.
            </div>
        </div>
    @endif

    @if ($mostrarDetalhe)
    <div class="source-history-columns">
        <section class="panel source-history-results">
            <div class="panel-header">
                <h2>Adicionados</h2>
                <span class="status-pill is-active">{{ $adicionados->count() }}</span>
            </div>
            @if ($adicionados->isEmpty())
                <div class="empty-state"><span>Nenhum domínio adicionado nesse período.</span></div>
            @else
                <ul class="source-history-events is-added" aria-label="Domínios adicionados">
                    @foreach ($adicionados as $dominio)
                        <li><span class="source-event-icon"><x-ui-icon name="plus" size="14" /></span><div><strong>{{ $dominio->dominio }}</strong><time datetime="{{ $dominio->created_at->toIso8601String() }}">Adicionado em {{ $dominio->created_at->format('d/m/Y H:i:s') }}</time></div></li>
                    @endforeach
                </ul>
            @endif
        </section>

        <section class="panel source-history-results">
            <div class="panel-header">
                <h2>Removidos</h2>
                <span class="status-pill is-warning">{{ $removidos->count() }}</span>
            </div>
            <p class="source-help">@if (auth()->user()->isAdmin())"Removido" significa desativado: o domínio deixou de bloquear por esta fonte. O registro permanece no histórico.@else"Removido" aqui significa que o domínio deixou de ser bloqueado por esta lista.@endif</p>
            @if ($removidos->isEmpty())
                <div class="empty-state"><span>Nenhum domínio removido nesse período.</span></div>
            @else
                <ul class="source-history-events is-removed" aria-label="Domínios removidos">
                    @foreach ($removidos as $dominio)
                        <li><span class="source-event-icon"><x-ui-icon name="x" size="14" /></span><div><strong>{{ $dominio->dominio }}</strong><time datetime="{{ $dominio->updated_at->toIso8601String() }}">Desativado em {{ $dominio->updated_at->format('d/m/Y H:i:s') }}</time></div></li>
                    @endforeach
                </ul>
            @endif
        </section>
    </div>
    @endif
    </div>
@endsection
