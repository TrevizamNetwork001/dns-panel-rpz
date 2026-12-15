@php
    $installErrors = collect($errors->getMessages())->only(['install_precheck', 'profile_mode', 'threads', 'message_cache', 'record_cache', 'memory_limit_mode', 'memory_limit', 'dns_transport', 'allowed_networks'])->flatten();
    $defaultAcl = \App\Services\RecursiveDnsInstaller::DEFAULT_ALLOWED_NETWORKS;
    $cpu = (int) ($server->diagnostic['cpu'] ?? 0);
    $ram = (int) ($server->diagnostic['ram_mib'] ?? 0);
    $recommended = $cpu > 0 && $ram > 0 ? \App\Services\RecursiveDnsDiagnostic::recommendedProfile($cpu, $ram) : [];
@endphp
<dialog class="dns-install-dialog" id="dns-install-dialog" aria-labelledby="dns-install-title"
    @if ($installErrors->isNotEmpty() || request()->boolean('instalar')) data-auto-open @endif>
    <h2 id="dns-install-title">Instalar Unbound</h2>
    @if (session('dns_ipv6_status'))
        <p role="status">{{ session('dns_ipv6_status') }}</p>
    @endif
    <form id="dns-install-ipv6-test" method="post" action="{{ route('dns-recursivo.install.test-ipv6', $server) }}">
        @csrf
    </form>
    <form method="post" action="{{ route('dns-recursivo.install.preview', $server) }}">
        @csrf
        <p>O painel detecta automaticamente os IPs de escuta da VM.</p>
        @if ($installErrors->isNotEmpty())
            <ul role="alert" class="dns-feedback">
                @foreach ($installErrors as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        @endif
        <div class="dns-install-options">
            <label class="dns-field dns-install-option"><span>Perfil</span>
                <select name="profile_mode" id="dns-install-profile" aria-controls="dns-install-custom">
                    <option value="recommended" @selected(old('profile_mode', 'recommended') === 'recommended')>Recomendado para a VM</option>
                    <option value="custom" @selected(old('profile_mode') === 'custom')>Personalizar</option>
                </select>
            </label>
            <fieldset class="dns-fieldset dns-install-detail" id="dns-install-custom">
                <legend>Desempenho</legend>
                @if ($ram > 0)
                    <p class="dns-memory-hint">RAM detectada: <strong>{{ number_format($ram, 0, ',', '.') }} MiB</strong>. Os dois caches juntos podem usar até <strong>{{ number_format(intdiv($ram * 3, 10), 0, ',', '.') }} MiB</strong>.</p>
                @else
                    <p class="dns-memory-hint">O painel verifica a CPU e a RAM da VM em Revisar instalação.</p>
                @endif
                <div class="dns-grid">
                    <label class="dns-field">Threads
                        <input type="number" name="threads" min="1" value="{{ old('threads', $recommended['threads'] ?? '') }}" aria-describedby="dns-threads-hint" required>
                        <small id="dns-threads-hint">{{ $cpu > 0 ? 'De 1 a '.$cpu.' threads. Sugerido: '.($recommended['threads'] ?? $cpu).'.' : 'Mínimo: 1. Máximo conforme as vCPUs da VM.' }}</small>
                    </label>
                    <label class="dns-field">Cache de mensagens (MiB)
                        <input type="number" name="message_cache" min="16" max="32768" value="{{ old('message_cache', $recommended['message_cache'] ?? '') }}" aria-describedby="dns-message-cache-hint" required>
                        <small id="dns-message-cache-hint">Mínimo: 16 MiB. @isset($recommended['message_cache']) Sugerido: {{ number_format($recommended['message_cache'], 0, ',', '.') }} MiB. @endisset</small>
                    </label>
                    <label class="dns-field">Cache de registros (MiB)
                        <input type="number" name="record_cache" min="32" max="65536" value="{{ old('record_cache', $recommended['record_cache'] ?? '') }}" aria-describedby="dns-record-cache-hint" required>
                        <small id="dns-record-cache-hint">Mínimo: 32 MiB. @isset($recommended['record_cache']) Sugerido: {{ number_format($recommended['record_cache'], 0, ',', '.') }} MiB. @endisset</small>
                    </label>
                </div>
            </fieldset>
            <label class="dns-field dns-install-option"><span>Limite total de memória do Unbound</span>
                <select name="memory_limit_mode" id="dns-memory-mode" aria-controls="dns-memory-custom">
                    <option value="recommended" @selected(old('memory_limit_mode', 'recommended') === 'recommended')>Automático</option>
                    <option value="custom" @selected(old('memory_limit_mode') === 'custom')>Personalizado</option>
                </select>
            </label>
            <label class="dns-field dns-install-detail" id="dns-memory-custom">Limite do serviço
                <input type="text" name="memory_limit" maxlength="16" spellcheck="false" autocapitalize="off"
                    required placeholder="Ex.: 2g" aria-describedby="dns-memory-help dns-memory-range" value="{{ old('memory_limit') }}">
                <small id="dns-memory-range" class="dns-memory-hint">A faixa depende da RAM e dos caches. O painel verifica os valores na revisão.</small>
                <small id="dns-memory-help"><code>512m</code> = 512 MiB. <code>1g</code> = 1.024 MiB. O limite inclui os caches e a memória adicional do Unbound.</small>
            </label>
            <label class="dns-field dns-install-option"><span>Saída para consultas DNS</span>
                <select name="dns_transport">
                    <option value="auto" @selected(old('dns_transport', 'auto') === 'auto')>Automático</option>
                    <option value="ipv4" @selected(old('dns_transport') === 'ipv4')>Somente IPv4</option>
                    <option value="prefer_ipv6" @selected(old('dns_transport') === 'prefer_ipv6')>Preferir IPv6 após verificar</option>
                </select>
                <small>No modo automático, o painel usa somente IPv4 se a consulta aos servidores raiz por IPv6 falhar.</small>
            </label>
        </div>
        <fieldset class="dns-fieldset dns-acl">
            <legend><x-ui-icon name="shield" size="16" />Redes autorizadas (ACL)</legend>
            <p id="dns-acl-help">Adicione IPs ou redes que podem consultar este DNS. Remova os padrões que não se aplicam.</p>
            <input type="hidden" name="allowed_networks" id="dns-acl-value" value="{{ old('allowed_networks', implode(',', $defaultAcl)) }}">
            <label for="dns-acl-entry" class="dns-acl-label">IP ou rede</label>
            <div class="dns-acl-add">
                <input id="dns-acl-entry" type="text" aria-describedby="dns-acl-help dns-acl-feedback"
                    placeholder="192.0.2.10 ou 2001:db8::/48" spellcheck="false" autocapitalize="off" autocomplete="off">
                <button type="button" class="button dns-primary" id="dns-acl-add"><x-ui-icon name="plus" size="16" />Adicionar</button>
            </div>
            <p id="dns-acl-feedback" class="dns-acl-feedback" role="status" hidden></p>
            <div class="dns-acl-groups" id="dns-acl-groups" hidden>
                <section aria-labelledby="dns-acl-v4-title" hidden>
                    <h3 id="dns-acl-v4-title">IPv4</h3>
                    <ul id="dns-acl-v4"></ul>
                </section>
                <section aria-labelledby="dns-acl-v6-title" hidden>
                    <h3 id="dns-acl-v6-title">IPv6</h3>
                    <ul id="dns-acl-v6"></ul>
                </section>
            </div>
        </fieldset>
        <div class="dns-actions">
            <button type="submit" name="review_action" value="continue" class="button dns-primary">Continuar para confirmar</button>
            <button type="submit" name="review_action" value="preview" class="button button-secondary">Ver prévia</button>
            @if ($server->ipv6)
                <button type="submit" class="button" form="dns-install-ipv6-test">Validar IPv6 cadastrado</button>
            @endif
            <button type="button" class="button" id="dns-install-cancel">Cancelar</button>
        </div>
    </form>
</dialog>
<script>
    (() => {
        const dialog = document.getElementById('dns-install-dialog');
        const profile = document.getElementById('dns-install-profile');
        const custom = document.getElementById('dns-install-custom');
        const updateProfile = () => {
            custom.hidden = custom.disabled = profile.value !== 'custom';
        };
        profile.addEventListener('change', updateProfile);
        updateProfile();
        const memoryMode = document.getElementById('dns-memory-mode');
        const memoryCustom = document.getElementById('dns-memory-custom');
        const updateMemory = () => {
            memoryCustom.hidden = memoryCustom.querySelector('input').disabled = memoryMode.value !== 'custom';
        };
        memoryMode.addEventListener('change', updateMemory);
        updateMemory();
        const memoryRange = document.getElementById('dns-memory-range');
        const memoryInput = memoryCustom.querySelector('input');
        const messageCache = custom.querySelector('[name="message_cache"]');
        const recordCache = custom.querySelector('[name="record_cache"]');
        const ram = @js($ram);
        const recommended = @js($recommended);
        const format = new Intl.NumberFormat('pt-BR');
        const updateMemoryRange = () => {
            const message = profile.value === 'custom' ? messageCache.valueAsNumber : recommended.message_cache;
            const record = profile.value === 'custom' ? recordCache.valueAsNumber : recommended.record_cache;
            if (!ram || !Number.isInteger(message) || !Number.isInteger(record) || message < 16 || record < 32) {
                memoryRange.textContent = 'A faixa depende da RAM e dos caches. O painel verifica os valores na revisão.';
                memoryInput.placeholder = 'Ex.: 2g';
                return;
            }
            const minimum = Math.max(256, Math.ceil((message + record) * 2.5));
            const maximum = Math.floor(ram * .75);
            const suggested = Math.max(Math.floor(ram / 2), minimum);
            if (minimum > maximum) {
                memoryRange.textContent = 'Reduza os caches para caber na RAM detectada.';
                memoryInput.placeholder = 'Ex.: 2g';
                return;
            }
            memoryRange.textContent = `Faixa para esta VM: ${format.format(minimum)} a ${format.format(maximum)} MiB. Sugestão: ${format.format(suggested)} MiB.`;
            memoryInput.placeholder = `Ex.: ${suggested}m`;
        };
        profile.addEventListener('change', updateMemoryRange);
        messageCache.addEventListener('input', updateMemoryRange);
        recordCache.addEventListener('input', updateMemoryRange);
        updateMemoryRange();
        const entry = document.getElementById('dns-acl-entry');
        const aclValue = document.getElementById('dns-acl-value');
        const aclFeedback = document.getElementById('dns-acl-feedback');
        const aclGroups = document.getElementById('dns-acl-groups');
        const groups = [document.getElementById('dns-acl-v4'), document.getElementById('dns-acl-v6')];
        const defaultAcl = @js($defaultAcl);
        const entries = [...new Set(aclValue.value.split(/[\s,]+/).filter(Boolean))];

        const feedback = (message = '') => {
            aclFeedback.textContent = message;
            aclFeedback.hidden = !message;
        };
        const normalize = (value) => {
            const [address, prefix, extra] = value.trim().split('/');
            if (!address || extra !== undefined) return null;
            const ipv6 = address.includes(':');
            const bits = ipv6 ? 128 : 32;
            if (prefix !== undefined && (!/^[0-9]{1,3}$/.test(prefix) || +prefix < 1 || +prefix > bits)) return null;
            if (ipv6) {
                if (!/^[a-f0-9:.]+$/i.test(address)) return null;
                try {
                    const host = new URL(`http://[${address}]/`).hostname.slice(1, -1);
                    return `${host}/${prefix === undefined ? bits : +prefix}`;
                } catch {
                    return null;
                }
            }
            const octets = address.split('.');
            if (octets.length !== 4 || octets.some(octet => !/^(?:0|[1-9][0-9]{0,2})$/.test(octet) || +octet > 255)) return null;
            return `${address}/${prefix === undefined ? bits : +prefix}`;
        };
        const renderAcl = () => {
            aclValue.value = entries.join('\n');
            aclGroups.hidden = entries.length === 0;
            groups.forEach(list => list.replaceChildren());
            entries.forEach((value, index) => {
                const row = document.createElement('li');
                const address = document.createElement('code');
                address.textContent = value;
                const remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'button';
                remove.textContent = 'Remover';
                remove.setAttribute('aria-label', `Remover ${value}`);
                remove.addEventListener('click', () => {
                    entries.splice(index, 1);
                    renderAcl();
                    feedback('Entrada removida.');
                    entry.focus();
                });
                row.append(address);
                if (defaultAcl.includes(value)) {
                    const badge = document.createElement('span');
                    badge.className = 'dns-acl-default';
                    badge.textContent = 'Padrão';
                    row.append(badge);
                }
                row.append(remove);
                groups[value.includes(':') ? 1 : 0].append(row);
            });
            groups.forEach(list => { list.parentElement.hidden = list.childElementCount === 0; });
        };
        const addAcl = () => {
            const value = normalize(entry.value);
            if (!value) {
                feedback('Informe um IP ou uma rede válida. O prefixo /0 não é permitido.');
                entry.focus();
                return false;
            }
            if (entries.includes(value)) {
                feedback('Esse IP ou rede já está na lista.');
                entry.focus();
                return false;
            }
            if (entries.join('\n').length + value.length + 1 > 4096) {
                feedback('A lista atingiu o tamanho máximo.');
                return false;
            }
            entries.push(value);
            entry.value = '';
            renderAcl();
            feedback('Entrada adicionada.');
            entry.focus();
            return true;
        };
        document.getElementById('dns-acl-add').addEventListener('click', addAcl);
        entry.addEventListener('keydown', (event) => {
            if (event.key === 'Enter') {
                event.preventDefault();
                addAcl();
            }
        });
        entry.form.addEventListener('submit', (event) => {
            if (entry.value.trim() && !addAcl()) {
                event.preventDefault();
            } else if (!entries.length) {
                event.preventDefault();
                feedback('Adicione pelo menos um IP ou uma rede autorizada.');
                entry.focus();
            }
        });
        renderAcl();
        document.getElementById('dns-install-open')?.addEventListener('click', () => dialog.showModal());
        document.getElementById('dns-install-cancel').addEventListener('click', () => dialog.close());
        if (dialog.hasAttribute('data-auto-open')) dialog.showModal();
    })();
</script>
