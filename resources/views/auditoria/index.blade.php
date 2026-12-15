@extends('layouts.app')

@section('title', 'Auditoria')

@section('content')
    @include('auditoria.partials.stream-assets')
    <div class="admin-audit">
    <div class="page-heading audit-heading">
        <h1>Auditoria</h1>
        <span class="audit-order">Horários em {{ config('app.timezone') }}</span>
    </div>

    <div class="metrics-grid">
        <div class="metric-card">
            <div class="metric-card-header">
                <div class="metric-icon cyan">
                    <svg class="ui-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 6h11"/><path d="M9 12h11"/><path d="M9 18h11"/><path d="M4 6h.01"/><path d="M4 12h.01"/><path d="M4 18h.01"/></svg>
                </div>
            </div>
            <div class="metric-value">{{ number_format($totalFiltered, 0, ',', '.') }}</div>
            <div class="metric-label">Eventos encontrados</div>
        </div>

        <div class="metric-card">
            <div class="metric-card-header">
                <div class="metric-icon violet">
                    <svg class="ui-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 3"/></svg>
                </div>
            </div>
            <div class="metric-value">{{ number_format($recentCount, 0, ',', '.') }}</div>
            <div class="metric-label">Eventos recentes (24h)</div>
        </div>

        <div class="metric-card">
            <div class="metric-card-header">
                <div class="metric-icon amber">
                    <svg class="ui-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4"/><path d="M12 17h.01"/><path d="m10.29 3.86-8.18 14.14A2 2 0 0 0 3.82 21h16.36a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0Z"/></svg>
                </div>
            </div>
            <div class="metric-value">{{ number_format($authFailureCount, 0, ',', '.') }}</div>
            <div class="metric-label">Falhas de autenticação</div>
        </div>

        <div class="metric-card">
            <div class="metric-card-header">
                <div class="metric-icon green">
                    <svg class="ui-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                </div>
            </div>
            <div class="metric-value">{{ number_format($destructiveCount, 0, ',', '.') }}</div>
            <div class="metric-label">Ações sensíveis</div>
        </div>
    </div>

    <nav class="audit-views" aria-label="Visão da auditoria">
        @foreach (['resumo' => 'Resumo', 'publicacoes' => 'Publicações RPZ', 'consultas' => 'Consultas RPZ', 'seguranca' => 'Segurança · Fail2ban'] as $mode => $label)
            <a href="{{ route('auditoria.index', ['visao' => $mode] + request()->only(['q', 'data_inicio', 'data_fim'])) }}" @if ($viewMode === $mode) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <details class="panel audit-filters" @if ($query !== '' || $bucketFilter !== 'all' || $categoryFilter !== 'all' || $userFilter !== 'all' || $dataInicio !== '' || $dataFim !== '' || ! $ocultarRotina) open @endif>
        <summary>Pesquisar e filtrar eventos</summary>
        <form action="{{ route('auditoria.index') }}" method="GET" class="audit-filter-form">
            <div class="field-group">
                <label for="audit-search">Buscar</label>
                <input type="text" id="audit-search" name="q" class="form-control" placeholder="Cliente, IP, ação ou usuário" value="{{ $query }}">
            </div>
            <div class="field-group">
                <label for="audit-categoria">Categoria</label>
                <select id="audit-categoria" name="categoria" class="form-control">
                    <option value="all" @selected($categoryFilter === 'all')>Todas</option>
                    @foreach (\App\Models\AuditLog::categories() as $value => $label)
                        <option value="{{ $value }}" @selected($categoryFilter === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field-group">
                <label for="audit-usuario">Usuário</label>
                <select id="audit-usuario" name="usuario" class="form-control">
                    <option value="all" @selected($userFilter === 'all')>Todos</option>
                    <option value="sistema" @selected($userFilter === 'sistema')>Sem usuário registrado</option>
                    @foreach ($users as $user)
                        <option value="{{ $user->id }}" @selected($userFilter === (string) $user->id)>{{ $user->name }}</option>
                    @endforeach
                </select>
            </div>
            <div class="field-group">
                <label for="audit-data-inicio">De</label>
                <input type="date" id="audit-data-inicio" name="data_inicio" class="form-control" value="{{ $dataInicio }}">
            </div>
            <div class="field-group">
                <label for="audit-data-fim">Até</label>
                <input type="date" id="audit-data-fim" name="data_fim" class="form-control" value="{{ $dataFim }}">
            </div>
            <div class="field-group">
                <label for="audit-bucket">Severidade</label>
                <select id="audit-bucket" name="bucket" class="form-control">
                    @foreach (['all' => 'Todas', 'danger' => 'Alto', 'warning' => 'Médio', 'info' => 'Info', 'muted' => 'Baixo'] as $value => $label)
                        <option value="{{ $value }}" @selected($bucketFilter === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="audit-filter-footer">
            <input type="hidden" name="visao" value="{{ $viewMode }}">
            @if (in_array($viewMode, ['resumo', 'seguranca'], true))
            <label class="audit-routine-toggle">
                <input type="hidden" name="ocultar_rotina" value="1">
                <input type="checkbox" name="ocultar_rotina" value="0" @checked(! $ocultarRotina)>
                {{ $viewMode === 'seguranca' ? 'Exibir ocorrências individuais' : 'Mostrar eventos individuais, rotina e etapas técnicas' }}
            </label>
            @endif
            <div class="audit-filter-actions">
            <button type="submit" class="button button-primary"><x-ui-icon name="search" size="16" /> Aplicar</button>
            @if ($query !== '' || $bucketFilter !== 'all' || $categoryFilter !== 'all' || $userFilter !== 'all' || $dataInicio !== '' || $dataFim !== '' || ! $ocultarRotina)
                <a href="{{ route('auditoria.index', ['visao' => $viewMode]) }}" class="button button-secondary">Limpar</a>
            @endif
            </div>
            </div>
        </form>
        <p class="audit-window-note">Lista e indicadores: até 1.000 resultados mais recentes da busca. A severidade filtra esse conjunto.</p>
    </details>

    <div class="panel audit-results">
        <div class="panel-header">
            <div>
                <h2>{{ ['resumo' => 'Atividade recente', 'publicacoes' => 'Versões publicadas', 'consultas' => 'Consultas à zona da empresa', 'seguranca' => 'Fail2ban'][$viewMode] }}</h2>
                @if ($viewMode === 'seguranca' && $ocultarRotina)
                    <p class="audit-help">Bloqueios e desbloqueios por dia</p>
                @elseif (in_array($viewMode, ['publicacoes', 'consultas'], true))
                    <p class="audit-help">A consulta registra o acesso à lista. A ativação no DNS não é confirmada pelo painel.</p>
                @endif
            </div>
            <span class="audit-order">Mais recentes primeiro</span>
        </div>

        @if ($visibleLogs->isEmpty())
            <div class="empty-state empty-state-large">
                <div class="empty-state-icon">◇</div>
                <div>
                    <strong>Nenhum evento encontrado</strong>
                    <span>Ajuste os filtros ou aguarde novas ações do painel.</span>
                </div>
            </div>
        @else
            <ul class="audit-stream" aria-label="Eventos de auditoria">
                @foreach ($visibleLogs as $log)
                    @if (isset($activityGroups[$log->id]))
                        @include('auditoria.partials.activity-group', ['group' => $activityGroups[$log->id]])
                        @continue
                    @endif
                    @if (isset($securityDays[$log->id]))
                        @php
                            $day = $securityDays[$log->id];
                            [$bans, $unbans] = $securityTotals[$log->id];
                            $terms = mb_strtolower('Fail2ban bloqueios desbloqueios '.$log->created_at->format('d/m/Y').' '.$day->pluck('description')->implode(' '));
                        @endphp
                        <li class="audit-event audit-security-day" data-audit-search="{{ $terms }}">
                            <time class="audit-date" datetime="{{ $log->created_at->toIso8601String() }}"><strong>{{ $log->created_at->format('H:i:s') }}</strong><span>{{ $log->created_at->format('d/m/Y') }}</span></time>
                            @if ($viewMode === 'resumo')
                                <div class="audit-content">
                                    <div class="audit-action-row">
                                        <strong>Fail2ban</strong>
                                        <span>{{ $bans }} {{ $bans === 1 ? 'bloqueio' : 'bloqueios' }} · {{ $unbans }} {{ $unbans === 1 ? 'desbloqueio' : 'desbloqueios' }}</span>
                                    </div>
                                </div>
                                <a class="inline-link" href="{{ route('auditoria.index', ['visao' => 'seguranca', 'data_inicio' => $log->created_at->toDateString(), 'data_fim' => $log->created_at->toDateString(), 'ocultar_rotina' => 0] + request()->only(['q', 'bucket', 'usuario'])) }}">Ver IPs</a>
                            @else
                            <details>
                                <summary>
                                    <strong>Fail2ban</strong>
                                    <span>{{ $bans }} {{ $bans === 1 ? 'bloqueio' : 'bloqueios' }} · {{ $unbans }} {{ $unbans === 1 ? 'desbloqueio' : 'desbloqueios' }}</span>
                                </summary>
                                @if ($day->count() < $bans + $unbans)
                                    <p class="audit-help">Exibindo {{ $day->count() }} de {{ $bans + $unbans }} ocorrências. Filtre pela data ou pelo IP para restringir a busca.</p>
                                @endif
                                <ul>
                                    @foreach ($day as $event)
                                        @php $info = $event->adminSummary(null, null); @endphp
                                        <li>
                                            <time datetime="{{ $event->created_at->toIso8601String() }}">{{ $event->created_at->format('H:i:s') }}</time>
                                            @if ($info)
                                                <span>{{ $info[0] }}</span>
                                                <span>{{ $info[1][1] }}{{ $info[1][2] ? ' · '.$info[1][2] : '' }}</span>
                                            @else
                                                <span>{{ $event->displayDescription() ?: $event->action }}</span>
                                            @endif
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                            @endif
                        </li>
                        @continue
                    @endif
                    @php
                        $bucket = \App\Models\AuditLog::bucket($log->action);
                        $severity = \App\Models\AuditLog::bucketLabel($bucket);
                        $actionLabel = \App\Models\AuditLog::actionLabel($log->action);
                        $categoryLabel = \App\Models\AuditLog::categoryLabel($log->action);
                        $actor = $log->actorLabel();
                        $target = \App\Models\AuditLog::targetLabel($log->target_type, $log->target_id);
                        $targetName = ($targetNames[$log->target_type] ?? collect())->get($log->target_id);
                        if ($targetName) $target .= ' — '.$targetName;
                        $client = $log->empresa->nome ?? ($log->target_type === 'empresa' ? ($targetName ?: $target) : null);
                        $generation = $log->isRpzGeneration();
                        if ($generation && ! $client && $log->empresa_id) {
                            $client = 'Empresa #'.$log->empresa_id;
                        }
                        $download = $log->action === 'rpz.endpoint.downloaded';
                        $requestedVersion = null;
                        if ($download && preg_match('/, revision (\d+)(?=,|\))/', (string) $log->description, $match)) {
                            $requestedVersion = $match[1];
                            $actionLabel = 'RPZ consultada';
                        }
                        $context = $rpzContext[$log->id] ?? [];
                        if (isset($context['revision'])) {
                            $actionLabel = 'RPZ publicada';
                        }
                        if ($log->action === 'rpz.build_failed') {
                            $actionLabel = 'Falha ao gerar ou publicar a RPZ';
                        }
                        $origin = in_array($log->ip_address, ['127.0.0.1', '::1'], true) ? null : $log->ip_address;
                        $description = in_array($log->action, [
                            'rpz.version_published', 'rpz.build_started', 'rpz.build_validated', 'rpz.build_unchanged', 'rpz.endpoint.downloaded',
                        ], true) ? null : $log->displayDescription();
                        if ($log->action === 'rpz.build_failed' && $description) {
                            $description = preg_replace('/^Falha ao gerar\/validar artefato RPZ \([^)]+\): /', '', $description);
                        }
                        $searchText = mb_strtolower(implode(' ', [
                            $log->action, $actionLabel, $actor, $target, $origin, $log->created_at->format('d/m/Y H:i:s'),
                            $severity, $description, $client, $requestedVersion, $context['server'] ?? '', $context['revision'] ?? '',
                            isset($context['requests']) ? $context['requests']->pluck('ip_address')->implode(' ') : '',
                        ]));
                        $compact = $log->adminSummary($targetName, $context['server'] ?? null);
                        if ($compact) {
                            $actionLabel = $compact[0];
                            $searchText = mb_strtolower($searchText.' '.$actionLabel.' '.implode(' ', $compact[1]));
                        }
                        $routine = \App\Models\AuditLog::isRotina($log->action);
                    @endphp
                    @if (isset($summaries[$log->id]))
                        @php
                            $summary = $summaries[$log->id];
                            $last = $summary['last'];
                            $primary = $summary['primary'];
                            $status = $primary['consulted'] ? 'Versão atual consultada'
                                : ($last ? 'Aguardando atualização' : 'Sem consulta registrada');
                            $terms = [$searchText, $status, $last['ip'] ?? '', $last['revision'] ?? '', $primary['revision']];
                        @endphp
                        <li class="audit-event audit-client-summary" data-audit-search="{{ mb_strtolower(implode(' ', $terms)) }}">
                            <time class="audit-date" datetime="{{ $primary['at']->toIso8601String() }}"><strong>{{ $primary['at']->format('H:i:s') }}</strong><span>{{ $primary['at']->format('d/m/Y') }}</span></time>
                            <div class="audit-content">
                                <div class="audit-action-row">
                                    <strong class="audit-client">{{ $client }}</strong>
                                    <strong class="audit-action" title="{{ $log->action }}">RPZ publicada</strong>
                                    <span class="audit-version">Versão {{ $primary['revision'] }}</span>
                                </div>
                                <div class="audit-meta">
                                    <span class="audit-consultation {{ $primary['consulted'] ? 'is-current' : 'is-waiting' }}">{{ $status }}</span>
                                </div>
                                @if ($last)
                                    <div class="audit-meta">
                                        <span>Última consulta · Versão {{ $last['revision'] }} {{ $last['at']->isSameDay($primary['at']) ? '' : 'em '.$last['at']->format('d/m/Y').' ' }}às {{ $last['at']->format('H:i:s') }}</span>
                                        <span>IP <bdi>{{ $last['ip'] }}</bdi></span>
                                    </div>
                                @endif
                            </div>
                        </li>
                        @continue
                    @endif
                    <li class="audit-event audit-severity-{{ $bucket }}{{ $routine ? ' audit-event-routine' : '' }}" data-audit-search="{{ $searchText }}">
                        <time class="audit-date" datetime="{{ $log->created_at->toIso8601String() }}"><strong>{{ $log->created_at->format('H:i:s') }}</strong><span>{{ $log->created_at->format('d/m/Y') }}</span></time>
                        <div class="audit-content">
                            <div class="audit-action-row">
                                @if ($client)
                                    <strong class="audit-client">{{ $client }}</strong>
                                @endif
                                <strong class="audit-action{{ $log->action === 'rpz.build_failed' && str_starts_with((string) $log->description, 'Candidato ') ? ' audit-neutral' : '' }}" title="{{ $log->action }}">{{ $actionLabel }}</strong>
                                @if (isset($context['revision']))
                                    <span class="audit-version">Versão {{ $context['revision'] }}</span>
                                @elseif ($requestedVersion !== null)
                                    <span class="audit-version">Versão {{ $requestedVersion }}</span>
                                @endif
                                @if (in_array($bucket, ['danger', 'warning'], true))
                                    <span class="audit-severity-pill">{{ $severity }}</span>
                                @endif
                            </div>
                            @if ($log->action === 'rpz.version_published' && $viewMode === 'resumo' && $ocultarRotina && isset($context['revision']))
                                @if ($log->user_id)<div class="audit-meta">{{ $actor }}</div>@endif
                            @elseif ($compact)
                                <div class="audit-meta">
                                    @foreach ($compact[1] as $item)
                                        @if ($item !== null)<span>{{ $item }}</span>@endif
                                    @endforeach
                                    @if ($log->action === 'unbound.release.security')
                                        <a class="inline-link" href="{{ route('servidores.unbound-seguranca') }}">Segurança do Unbound</a>
                                    @endif
                                </div>
                            @elseif ($generation || $download)
                                <div class="audit-meta">
                                    @if ($context['server'] ?? null)<strong>{{ $context['server'] }}</strong>@elseif ($viewMode === 'publicacoes' && isset($context['revision']))<strong>Zona da empresa</strong>@endif
                                    @if ($log->user_id)<span>{{ $actor }}</span>@endif
                                    @if ($download)
                                        <span>{{ $origin ? 'IP '.$origin : 'IP externo não registrado' }}</span>
                                    @elseif (isset($context['requests']))
                                        @forelse ($context['requests'] as $sync)
                                            <span>Última consulta · <bdi>{{ $sync->ip_address }}</bdi> · {{ $sync->created_at->format($sync->created_at->isSameDay($log->created_at) ? 'H:i:s' : 'd/m/Y H:i:s') }}</span>
                                        @empty
                                            <span>Sem consulta registrada para esta versão</span>
                                        @endforelse
                                    @endif
                                </div>
                            @else
                                <div class="audit-meta">
                                    <strong>{{ $actor }}</strong>
                                    @if ($target && $log->target_type !== 'empresa')<span>{{ $target }}</span>@endif
                                    @if ($origin)<span>IP · {{ $origin }}</span>@endif
                                </div>
                            @endif
                            @if ($log->action === 'rpz.endpoint.denied')
                                <p class="audit-description">{{ str_contains((string) $log->description, '[Teste técnico do painel]') ? 'Teste do painel com recusa esperada.' : 'O IP desta solicitação não estava autorizado.' }}</p>
                            @endif
                            @if (! $compact && $description && $description !== $actionLabel && $log->action !== 'rpz.endpoint.denied')
                                <p class="audit-description">{{ $description }}</p>
                            @endif
                        </div>
                        @unless ($compact || $requestedVersion !== null || ($log->action === 'rpz.version_published' && $viewMode === 'resumo' && $ocultarRotina && isset($context['revision'])))
                        <details class="audit-details" @if ($viewMode === 'resumo' && ! in_array($log->action, ['security.ip_banned', 'security.ip_unbanned'], true)) open @endif>
                            <summary>Detalhes</summary>
                            <div class="audit-meta">
                                @if ($client)<span>Empresa: {{ $client }}</span>@endif
                                <span>{{ $actor }}</span>
                                <span>Categoria: {{ $categoryLabel }}</span>
                                <span>Severidade: {{ $severity }}</span>
                                @if ($target)<span>{{ $target }}</span>@endif
                                <code>{{ $log->action }}</code>
                                @if ($log->action === 'rpz.endpoint.denied' && $description)<span>{{ $description }}</span>@endif
                            </div>
                        </details>
                        @endunless
                    </li>
                @endforeach
            </ul>
            <p id="audit-search-empty" class="empty-state" role="status" aria-live="polite" hidden>Nenhum evento corresponde à busca.</p>
            {{ $visibleLogs->links('pagination.compact') }}
        @endif
    </div>
    </div>
@endsection
