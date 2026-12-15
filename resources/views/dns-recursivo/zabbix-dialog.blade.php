@php($zabbixErrors = collect($errors->getMessages())->only(['zabbix_ips', 'zabbix_hostname', 'zabbix_install'])->flatten())
<dialog class="dns-install-dialog" id="dns-zabbix-dialog" aria-labelledby="dns-zabbix-title"
    @if ($zabbixErrors->isNotEmpty()) data-auto-open @endif>
    <h2 id="dns-zabbix-title">Zabbix Agent 2</h2>
    <form method="post" action="{{ route('dns-recursivo.zabbix.preview', $server) }}">
        @csrf
        @if ($zabbixErrors->isNotEmpty())
            <ul role="alert" class="dns-feedback">
                @foreach ($zabbixErrors as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif
        <p>O agente envia métricas do Unbound ao servidor ou proxy Zabbix pela porta padrão <strong>10051/TCP</strong>.</p>
        <label class="dns-field">IPs do Zabbix Server/Proxy
            <input class="form-control" name="zabbix_ips" value="{{ old('zabbix_ips') }}" maxlength="500" required
                placeholder="192.0.2.10, 2001:db8::10" aria-describedby="dns-zabbix-address-help" spellcheck="false">
            <small id="dns-zabbix-address-help">Informe um ou mais IPs, separados por vírgula.</small>
        </label>
        <label class="dns-field">Hostname no Zabbix
            <input class="form-control" name="zabbix_hostname"
                value="{{ old('zabbix_hostname', $server->diagnostic['hostname'] ?? $server->hostname) }}"
                maxlength="128" required aria-describedby="dns-zabbix-hostname-help" spellcheck="false">
            <small id="dns-zabbix-hostname-help">Use o mesmo nome cadastrado no Zabbix Server.</small>
        </label>
        <div class="dns-actions">
            <button type="submit" class="button dns-primary">Revisar instalação</button>
            <button type="button" class="button" id="dns-zabbix-cancel">Cancelar</button>
        </div>
    </form>
</dialog>
<script>
    (() => {
        const dialog = document.getElementById('dns-zabbix-dialog');
        document.getElementById('dns-zabbix-open').addEventListener('click', () => dialog.showModal());
        document.getElementById('dns-zabbix-cancel').addEventListener('click', () => dialog.close());
        if (dialog.hasAttribute('data-auto-open')) dialog.showModal();
    })();
</script>
