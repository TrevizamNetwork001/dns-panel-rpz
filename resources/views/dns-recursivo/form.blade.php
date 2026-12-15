@extends('layouts.app')
@section('title', 'DNS Recursivo')

@section('content')
@include('servidores.partials.admin-form-styles')
@include('dns-recursivo.styles')
<div class="recursive-dns admin-endpoint-form dns-server-editor">
    <nav class="endpoint-form-breadcrumb" aria-label="Navegação">
        <a href="{{ route('dns-recursivo.index') }}">DNS Recursivo</a>
        <x-ui-icon name="chevron" size="14" />
        <span>{{ $server->exists ? $server->name : 'Novo servidor' }}</span>
    </nav>
    <div class="page-heading page-heading-compact">
        <div>
            <h1>{{ $server->exists ? $server->name : 'Novo servidor' }}</h1>
            @if ($server->exists && $server->hostname !== $server->name)
                <p>{{ $server->hostname }}</p>
            @endif
        </div>
    </div>

    @if ($server->exists)
        @include('dns-recursivo.management-nav')
    @endif

    @if (session('dns_ssh_success'))
        <div class="dns-toast" id="dns-ssh-toast">
            <p role="status">{{ session('dns_ssh_success') }}</p>
            <button type="button" class="button" aria-label="Fechar notificação">×</button>
        </div>
        <script>
            (() => {
                const toast = document.getElementById('dns-ssh-toast');
                const close = toast.querySelector('button');
                const dismiss = () => {
                    if (toast.contains(document.activeElement)) {
                        document.querySelector('[form="dns-test-ssh"]')?.focus();
                    }
                    toast.remove();
                };
                close.addEventListener('click', dismiss);
                window.setTimeout(() => {
                    if (!toast.matches(':hover, :focus-within')) dismiss();
                }, 6500);
            })();
        </script>
    @endif

    <div class="{{ $server->exists ? 'dns-server-grid' : 'dns-server-create' }}">
        <section class="panel form-panel dns-server-connection" aria-labelledby="dns-connection-title">
            <div class="panel-header">
                <h2 id="dns-connection-title"><x-ui-icon name="server" size="20" />Conexão SSH</h2>
            </div>

            <form id="dns-save" method="post" action="{{ $server->exists ? route('dns-recursivo.update', $server) : route('dns-recursivo.store') }}">
                @csrf
                @if ($server->exists)
                    @method('PUT')
                @endif

                <fieldset class="dns-fieldset">
                    <legend>Endereço do servidor</legend>
                    <p id="dns-address-help" class="dns-help">Informe IPv4, IPv6 ou ambos.</p>
                    <div class="dns-address-fields">
                        <label class="dns-field">IPv4
                            <input class="form-control" name="ipv4" spellcheck="false" autocapitalize="off" aria-describedby="dns-address-help"
                                @if ($errors->has('ipv4')) aria-invalid="true" @endif value="{{ old('ipv4', $server->ipv4) }}">
                        </label>
                        <label class="dns-field">IPv6
                            <input class="form-control" name="ipv6" spellcheck="false" autocapitalize="off" aria-describedby="dns-address-help"
                                @if ($errors->has('ipv6')) aria-invalid="true" @endif value="{{ old('ipv6', $server->ipv6) }}">
                        </label>
                        <label class="dns-field">Porta SSH
                            <input class="form-control" type="number" name="ssh_port" min="1" max="65535" required
                                @if ($errors->has('ssh_port')) aria-invalid="true" @endif value="{{ old('ssh_port', $server->ssh_port ?? 22) }}">
                        </label>
                    </div>
                </fieldset>

                <fieldset class="dns-fieldset">
                    <legend>Credenciais</legend>
                    <div class="dns-credential-fields">
                        <label class="dns-field">Usuário SSH
                            <input class="form-control" name="ssh_user" autocomplete="off" autocapitalize="off" spellcheck="false" required
                                @if ($errors->has('ssh_user')) aria-invalid="true" @endif value="{{ old('ssh_user', $server->ssh_user) }}">
                        </label>
                        @php($hasSavedPassword = $server->exists && filled($server->getRawOriginal('ssh_password')))
                        <label class="dns-field">Senha SSH
                            <input class="form-control" type="password" name="password" autocomplete="new-password" @required(!$hasSavedPassword)
                                @if ($errors->has('password')) aria-invalid="true" @endif
                                @if ($hasSavedPassword) placeholder="••••••••" aria-describedby="ssh-password-status" @endif>
                            @if ($hasSavedPassword)
                                <small id="ssh-password-status">Senha salva. Digite somente para alterar.</small>
                            @endif
                        </label>
                    </div>
                </fieldset>
                <details class="dns-fieldset" @if (old('apply_debian_hostname') || $errors->has('debian_hostname')) open @endif>
                    <summary>Hostname do Debian</summary>
                    <label class="dns-field" for="dns-debian-hostname">Novo hostname
                        <input class="form-control" id="dns-debian-hostname" name="debian_hostname" maxlength="63"
                            value="{{ old('debian_hostname') }}" placeholder="dns-03" spellcheck="false" autocapitalize="off">
                    </label>
                    <label class="dns-install-consent">
                        <input type="checkbox" name="apply_debian_hostname" value="1" @checked(old('apply_debian_hostname'))>
                        Aplicar no Debian ao salvar
                    </label>
                </details>

                <div class="dns-actions">
                    <button class="button dns-primary" type="submit">Salvar cadastro</button>
                </div>
            </form>

            @if (session('dns_status'))
                <p class="dns-feedback" role="status">{{ session('dns_status') }}</p>
            @endif
            @php($fieldErrors = collect($errors->getMessages())->except(['ssh_test', 'zabbix_ips', 'zabbix_hostname', 'zabbix_install', 'install_precheck', 'profile_mode', 'threads', 'message_cache', 'record_cache', 'memory_limit_mode', 'memory_limit', 'dns_transport', 'allowed_networks'])->flatten())
            @if ($fieldErrors->isNotEmpty())
                <ul class="dns-feedback" role="alert">
                    @foreach ($fieldErrors as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </section>

        @if ($server->exists)
            <aside class="panel form-panel dns-server-tools" aria-labelledby="dns-tools-title">
                <div class="panel-header">
                    <h2 id="dns-tools-title"><x-ui-icon name="settings" size="20" />Operações</h2>
                </div>
                <form id="dns-test-ssh" method="post" action="{{ route('dns-recursivo.test-ssh', $server) }}">
                    @csrf
                    <button class="button button-secondary" type="submit" form="dns-test-ssh">Testar SSH</button>
                    <p class="dns-help">Verifica se o SSH responde nos endereços salvos.</p>
                    @error('ssh_test')
                        <p class="dns-feedback" role="alert">{{ $message }}</p>
                    @enderror
                </form>
                <div class="dns-tool-install">
                    @if (($server->diagnostic['unbound'] ?? null) === '0' && !request()->boolean('instalar'))
                        <a class="button dns-primary" href="{{ route('dns-recursivo.manage', $server) }}">Gerenciar instalação</a>
                    @else
                        <button class="button dns-primary" type="button" id="dns-install-open">Instalar Unbound</button>
                        <p class="dns-help">Abre as opções e a prévia da instalação.</p>
                    @endif
                </div>
                <div class="dns-tool-install">
                    <button class="button button-secondary" type="button" id="dns-zabbix-open">Configurar Zabbix</button>
                    <p class="dns-help">Instala o agente e o coletor depois que o Unbound estiver ativo.</p>
                </div>
            </aside>
        @endif
    </div>

    @if ($server->exists)
        @include('dns-recursivo.install-dialog')
        @include('dns-recursivo.zabbix-dialog')
    @endif
</div>
@endsection
