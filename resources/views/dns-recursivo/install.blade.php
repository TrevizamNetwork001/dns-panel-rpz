@extends('layouts.app')
@section('title', 'Revisar instalação do Unbound')

@section('content')
@include('listas.partials.admin-detail-styles')
@include('listas.partials.source-tools-styles')
@include('dns-recursivo.styles')
<div class="source-tools source-preview recursive-dns">
    <nav class="source-breadcrumb" aria-label="Navegação">
        <a href="{{ route('dns-recursivo.index') }}">DNS Recursivo</a>
        <x-ui-icon name="chevron" size="13" />
        <a href="{{ route('dns-recursivo.edit', $server) }}">{{ $server->name }}</a>
        <x-ui-icon name="chevron" size="13" />
        <span>Prévia</span>
    </nav>
    <div class="page-heading">
        <div>
            <h1>Configuração proposta</h1>
            <p>Unbound · {{ $server->name }}</p>
        </div>
        <div class="page-actions">
            <a class="button button-secondary" href="{{ route('dns-recursivo.edit', ['server' => $server, 'instalar' => 1]) }}">Voltar ao instalador</a>
            <a class="button dns-primary" href="{{ route('dns-recursivo.install.confirm', $server) }}">Ir para confirmação</a>
        </div>
    </div>

    <div class="source-preview-grid">
        <section class="panel source-preview-summary">
            <div class="panel-header"><h2>Unbound</h2></div>
            <dl class="details-list dns-review-values">
                <div><dt>Perfil</dt><dd><strong>{{ $profileMode === 'recommended' ? 'Recomendado' : 'Personalizado' }}</strong></dd></div>
                <div><dt>Threads</dt><dd><strong>{{ $profile['threads'] }}</strong></dd></div>
                @php($ram = (int) $profile['ram_mib'])
                <div>
                    <dt>RAM da VM</dt>
                    <dd><strong title="RAM detectada: {{ number_format($ram, 0, ',', '.') }} MiB">{{ $ram >= 512 ? (int) round($ram / 1024).'G' : $ram.' MiB' }}</strong></dd>
                </div>
                <div><dt>Cache de mensagens</dt><dd><strong>{{ $profile['message_cache'] }} MiB</strong></dd></div>
                <div><dt>Cache de registros</dt><dd><strong>{{ $profile['record_cache'] }} MiB</strong></dd></div>
            </dl>

            <section class="dns-review-block">
                <h3>Hyperlocal e DNSSEC</h3>
                <p class="dns-review-mode"><strong>Raiz e ARPA</strong><span>Transferência por múltiplos operadores com fallback recursivo</span></p>
                <p class="dns-review-note">Âncora DNSSEC em <code>/var/lib/unbound/root.key</code>, verificada com <code>unbound-anchor</code>.</p>
            </section>

            <section class="dns-review-block">
                <h3>IPs de escuta</h3>
                <ul class="dns-review-addresses">
                    @foreach ($listenAddresses as $address)
                        <li><span>{{ str_contains($address, ':') ? 'IPv6' : 'IPv4' }}</span><code>{{ $address }}</code></li>
                    @endforeach
                </ul>
            </section>

            <section class="dns-review-block">
                <h3>Saída DNS</h3>
                <p class="dns-review-mode">
                    @if ($transportSelection === 'auto')
                        <span>Automático</span>
                    @endif
                    <strong>{{ match ($dnsTransport) {
                        'ipv4' => 'Somente IPv4',
                        'prefer_ipv6' => 'Preferência por IPv6',
                        default => 'IPv4 e IPv6',
                    } }}</strong>
                </p>
                <p class="dns-review-note">{{ $ipv6Available
                    ? 'Consulta aos servidores raiz por IPv6 validada.'
                    : 'Consulta aos servidores raiz por IPv6 sem resposta.' }}</p>
            </section>

            @php($addedNetworks = array_diff($allowedNetworks, \App\Services\RecursiveDnsInstaller::DEFAULT_ALLOWED_NETWORKS))
            @foreach ([false, true] as $ipv6)
                @php($networks = array_filter($addedNetworks, fn ($cidr) => str_contains($cidr, ':') === $ipv6))
                @if ($networks)
                    <section class="dns-review-block">
                        <h3>ACL {{ $ipv6 ? 'IPv6' : 'IPv4' }} adicionada</h3>
                        <ul class="dns-review-addresses">
                            @foreach ($networks as $cidr)
                                <li><code>{{ $cidr }}</code></li>
                            @endforeach
                        </ul>
                    </section>
                @endif
            @endforeach
        </section>

        <div class="source-preview-content">
            <section class="panel source-artifact">
                <div class="panel-header">
                    <h2>Configuração do Unbound</h2>
                    <span class="source-readonly-badge">Somente leitura</span>
                </div>
                <pre class="rpz-code" tabindex="0" aria-label="Configuração proposta do Unbound"><code>{{ $configuration }}</code></pre>
                <p class="dns-review-note">O instalador testa os IPs de escuta por UDP e TCP e verifica o DNSSEC. Se precisar obter acesso root, usa a senha cadastrada.</p>
            </section>
        </div>
    </div>
</div>
@endsection
