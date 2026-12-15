@extends('layouts.app')
@section('title', 'Gerenciar instalação · '.$server->name)

@section('content')
@include('dns-recursivo.styles')
<div class="recursive-dns dns-manage">
    <nav class="dns-manage-breadcrumb" aria-label="Localização">
        <a href="{{ route('dns-recursivo.index') }}">DNS Recursivo</a>
        <x-ui-icon name="chevron" size="13" />
        <span>{{ $server->name }}</span>
    </nav>
    <header class="dns-manage-heading">
        <div class="dns-manage-identity">
            <span class="dns-manage-icon"><x-ui-icon name="server" size="23" /></span>
            <div>
                <h1>{{ $server->name }}</h1>
                @if ($server->hostname !== $server->name)
                    <p>{{ $server->hostname }}</p>
                @endif
            </div>
        </div>
        @if ($current)
            <span class="dns-manage-status" data-active="{{ $current['active'] ? 'true' : 'false' }}">
                {{ $current['active'] ? 'Unbound ativo' : 'Unbound inativo' }}
            </span>
        @endif
    </header>
    @include('dns-recursivo.management-nav')

    @if (session('dns_status'))
        <p class="dns-manage-notice" role="status">{{ session('dns_status') }}</p>
    @endif
    @if ($errors->any())
        <div class="dns-manage-notice dns-manage-alert" role="alert">
            @foreach ($errors->all() as $message)
                <p>{{ $message }}</p>
            @endforeach
        </div>
    @endif

    @if ($failure)
        <div class="panel form-panel" role="status">
            <p>{{ $failure }}</p>
            <a class="button button-secondary" href="{{ route('dns-recursivo.edit', ['server' => $server, 'instalar' => 1]) }}">Abrir instalador</a>
        </div>
    @else
        @php($vmRam = max(1, round($current['ram'] / 1024)))
        <dl class="dns-manage-stats">
            <div>
                <dt>RAM da VM</dt>
                <dd aria-label="{{ $vmRam }} GB de RAM na VM">{{ $vmRam }} <small>GB</small></dd>
            </div>
            <div>
                <dt>Limite do Unbound</dt>
                <dd>
                    @if ($current['memory'] !== null)
                        {{ number_format($current['memory'], 0, ',', '.') }} <small>MiB</small>
                    @else
                        Sem limite
                    @endif
                </dd>
            </div>
            <div>
                <dt>Redes na ACL</dt>
                <dd>{{ count($current['networks']) }}</dd>
            </div>
        </dl>
        @if (!$current['active'])
            <p class="dns-manage-notice dns-manage-alert" role="status">O Unbound precisa estar ativo para aplicar ajustes pelo painel.</p>
        @endif
        <div class="dns-management-grid">
            <section class="panel dns-manage-card">
                <header class="dns-manage-card-head">
                    <span class="dns-manage-icon"><x-ui-icon name="shield" size="20" /></span>
                    <h2>ACL de acesso</h2>
                </header>
                <form method="post" action="{{ route('dns-recursivo.change', $server) }}" class="dns-management-form">
                    @csrf
                    <input type="hidden" name="operation" value="acl">
                    <input type="hidden" name="config_hash" value="{{ $current['config_hash'] }}">
                    <input type="hidden" name="dropin_hash" value="{{ $current['dropin_hash'] }}">
                    <label for="dns-acl-current">Redes autorizadas</label>
                    <textarea id="dns-acl-current" name="allowed_networks" rows="7" maxlength="4096" aria-describedby="dns-acl-help" @disabled(!$current['active'])>{{ old('allowed_networks', implode("\n", $current['networks'])) }}</textarea>
                    <p id="dns-acl-help" class="dns-help">Informe um IP ou uma rede por linha. Esvaziar a lista remove todas as permissões de rede deste arquivo.</p>
                    @if ($current['active'])
                        <div class="dns-manage-card-actions">
                            <label class="dns-confirm-adjust"><input type="checkbox" name="confirmed" value="1" required> Confirmo aplicar a ACL e reiniciar o Unbound.</label>
                            <button class="button dns-primary" type="submit">Aplicar ACL</button>
                        </div>
                    @endif
                </form>
            </section>
            <section class="panel dns-manage-card dns-manage-memory">
                <header class="dns-manage-card-head">
                    <span class="dns-manage-icon"><x-ui-icon name="activity" size="20" /></span>
                    <h2>Memória do Unbound</h2>
                </header>
                <form method="post" action="{{ route('dns-recursivo.change', $server) }}" class="dns-management-form">
                    @csrf
                    <input type="hidden" name="operation" value="memory">
                    <input type="hidden" name="config_hash" value="{{ $current['config_hash'] }}">
                    <input type="hidden" name="dropin_hash" value="{{ $current['dropin_hash'] }}">
                    <label for="dns-memory-current">Limite do serviço</label>
                    <input id="dns-memory-current" name="memory_limit" type="text" maxlength="16" aria-describedby="dns-memory-help" required
                        value="{{ old('memory_limit', $current['memory'] ? $current['memory'].'m' : '') }}"
                        @disabled(!$current['active'] || $current['minimum'] === null)>
                    @if ($current['cache_sizes'])
                        <div class="dns-manage-cache">
                            @foreach (['message_cache' => 'msg-cache-size', 'record_cache' => 'rrset-cache-size'] as $field => $setting)
                                @isset($current['cache_sizes'][$setting])
                                    <label for="dns-{{ $field }}"><code>{{ $setting }}</code></label>
                                    <input id="dns-{{ $field }}" name="{{ $field }}" type="text" maxlength="16" required aria-describedby="dns-memory-help"
                                        value="{{ old($field, $current['cache_sizes'][$setting]) }}" @disabled(!$current['active'] || $current['minimum'] === null)>
                                @endisset
                            @endforeach
                        </div>
                    @endif
                    <p id="dns-memory-help" class="dns-help">Use <code>m</code> para MB ou <code>g</code> para GB. Os caches fazem parte do limite do serviço.</p>
                    @if ($current['active'] && $current['minimum'] !== null)
                        <div class="dns-manage-card-actions">
                            <label class="dns-confirm-adjust"><input type="checkbox" name="confirmed" value="1" required> Autorizo reiniciar o Unbound para aplicar os ajustes.</label>
                            <button class="button dns-primary" type="submit">Aplicar ajustes de memória</button>
                        </div>
                    @endif
                </form>
            </section>
        </div>
        <section class="panel dns-management-config">
            <details>
                <summary>
                    <span><x-ui-icon name="settings" size="17" /> Configuração na VM</span>
                    <x-ui-icon name="chevron" size="16" />
                </summary>
                <pre><code>{{ $current['config'] }}</code></pre>
            </details>
        </section>
    @endif
</div>
@endsection
