@extends('layouts.app')
@section('title', 'Confirmar instalação do Unbound')

@section('content')
@include('dns-recursivo.styles')
<div class="recursive-dns">
    <div class="page-heading">
        <div class="dns-heading"><h1>Confirmar instalação do Unbound</h1><p>{{ $server->name }} · {{ $server->sshAddress() }}</p></div>
    </div>
    <section class="dns-section dns-install-execution">
        <h2>Execução na VM</h2>
        <p>O painel vai instalar e iniciar o Unbound nesta VM, aplicar a ACL e testar UDP, TCP e DNSSEC.</p>
        <dl class="dns-install-target">
            <div><dt>IPs de escuta</dt><dd>{{ implode(', ', $plan['profile']['listen_addresses']) }}</dd></div>
            <div><dt>Redes autorizadas (ACL)</dt><dd>{{ implode(', ', $plan['profile']['allowed_networks']) }}</dd></div>
        </dl>
        <form id="dns-execute-install" method="post" action="{{ route('dns-recursivo.install.apply', $server) }}"
            data-progress-url="{{ route('dns-recursivo.install.progress', [$server, $plan['token']]) }}">
            @csrf
            <input type="hidden" name="plan" value="{{ $plan['token'] }}">
            <label class="dns-install-consent">
                <input type="checkbox" name="confirm_install" value="1" required>
                Confirmo a execução na VM {{ $server->name }}.
            </label>
            <div class="dns-actions">
                <a class="button button-secondary" href="{{ route('dns-recursivo.edit', $server) }}">Voltar para a ficha</a>
                <button class="button dns-primary" type="submit">Executar instalação agora</button>
            </div>
        </form>
    </section>
    <section class="dns-section dns-install-execution" id="dns-execution-progress" aria-labelledby="dns-execution-title" hidden>
        <h2 id="dns-execution-title">Log de execução</h2>
        <div class="dns-execution-progress">
            <progress id="dns-execution-bar" max="100" value="0" aria-label="Progresso da instalação"></progress>
            <strong id="dns-execution-percent">0%</strong>
        </div>
        <p id="dns-execution-status" role="status">Aguardando início.</p>
        <ol id="dns-execution-log" class="dns-execution-log"></ol>
        <a href="{{ route('auditoria.index') }}">Ver auditoria</a>
    </section>
</div>
<script>
    (() => {
        const form = document.getElementById('dns-execute-install');
        const submit = form.querySelector('button[type="submit"]');
        const panel = document.getElementById('dns-execution-progress');
        const bar = document.getElementById('dns-execution-bar');
        const percent = document.getElementById('dns-execution-percent');
        const status = document.getElementById('dns-execution-status');
        const log = document.getElementById('dns-execution-log');

        form.addEventListener('submit', (event) => {
            event.preventDefault();
            if (submit.disabled) return;
            const data = new FormData(form);
            submit.disabled = true;
            submit.textContent = 'Instalando…';
            panel.hidden = false;
            status.textContent = 'Iniciando a instalação.';
            let finished = false;
            let polling = false;
            let lastStatus = null;
            const stop = (label) => {
                finished = true;
                submit.textContent = label;
                window.clearInterval(timer);
                window.clearTimeout(deadline);
            };
            const show = (execution) => {
                if (finished || (lastStatus && execution.events.length < lastStatus.events.length)) return;
                lastStatus = execution;
                bar.value = execution.percent;
                percent.textContent = execution.percent + '%';
                const last = execution.events[execution.events.length - 1];
                status.textContent = last.message;
                log.replaceChildren(...execution.events.map((entry) => {
                    const row = document.createElement('li');
                    const time = document.createElement('time');
                    time.textContent = entry.time;
                    row.append(time, document.createTextNode(entry.message));
                    return row;
                }));
                if (execution.status === 'completed') stop('Instalação concluída');
                if (execution.status === 'failed') stop('Instalação interrompida');
            };
            const timer = window.setInterval(async () => {
                if (polling || finished) return;
                polling = true;
                try {
                    const response = await fetch(form.dataset.progressUrl, {cache: 'no-store', headers: {Accept: 'application/json'}});
                    if (response.ok) show((await response.json()).execution);
                } catch {
                    // A queda de uma consulta de progresso não interrompe a execução.
                } finally {
                    polling = false;
                }
            }, 1100);
            const deadline = window.setTimeout(() => {
                if (finished) return;
                status.textContent = 'Resultado ainda não confirmado. Confira a auditoria antes de tentar novamente.';
                stop('Resultado pendente');
            }, 190000);

            fetch(form.action, {method: 'POST', body: data, headers: {Accept: 'application/json'}})
                .then(async (response) => {
                    if (response.status >= 500) throw new Error();
                    const body = await response.json();
                    if (body.execution) {
                        show(body.execution);
                    } else if (!finished) {
                        status.textContent = body.message || 'Não foi possível iniciar a instalação.';
                        stop('Execução não iniciada');
                    }
                })
                .catch(() => {
                    if (!finished) status.textContent = 'Aguardando o resultado da VM. A tela vai continuar consultando o log.';
                });
        });
    })();
</script>
@endsection
