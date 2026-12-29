@extends('layouts.app')

@section('title', 'Novidades da versão')

@section('content')
    <div class="page-heading page-heading-compact">
        <div>
            <h1>Novidades da versão</h1>
            <p>Atualizações publicadas no Trevizam DNS.</p>
        </div>
    </div>

    <section class="panel" aria-labelledby="novidades-1-1-1">
        <div class="panel-header">
            <h2 id="novidades-1-1-1">v1.1.1 · 29 de dezembro de 2026</h2>
        </div>
        <ul style="padding-inline-start: 1.25rem; line-height: 1.7">
            <li>O Dashboard do cliente e as primeiras páginas de Domínios carregam mais rápido.</li>
            <li>O perfil ganhou os avatares Ninja, Atleta e Flamingo.</li>
            @if (auth()->user()->isAdmin())
                <li>Fontes reúne os cadastros de botnet.cl em uma linha e indica a cobertura do catálogo.</li>
            @endif
        </ul>
    </section>

    <section class="panel" aria-labelledby="novidades-1-1">
        <div class="panel-header">
            <h2 id="novidades-1-1">v1.1.0 · 15 de dezembro de 2026</h2>
        </div>
        <ul style="padding-inline-start: 1.25rem; line-height: 1.7">
            <li><strong>Entrega da RPZ.</strong> O painel pode servir a lista já preparada e validada, sem precisar gerar o arquivo novamente a cada consulta.</li>
            <li><strong>Botnet C2.</strong> Para quem usa essa lista de IPs, o painel consulta a fonte a cada 40 minutos. Cada servidor DNS mantém seu próprio intervalo de consulta à RPZ.</li>
            @if (auth()->user()->isAdmin())
                <li><strong>Auditoria.</strong> A atividade recente distingue a publicação de uma versão da consulta feita pelo cliente. Os totais diários do Fail2ban incluem o dia completo, mesmo quando o histórico exibido é parcial.</li>
                <li><strong>Fontes e servidores.</strong> O catálogo identifica as listas mantidas pela equipe. Os detalhes dos servidores mostram o histórico dos endpoints.</li>
                <li><strong>Armazenamento.</strong> A rotina de retenção compacta versões antigas por até 14 dias e mantém a versão atual descompactada.</li>
                <li><strong>Monitoramento.</strong> O aviso de recuperação informa o uso do disco e o espaço livre.</li>
            @endif
        </ul>
    </section>

    <section class="panel" aria-labelledby="novidades-novembro">
        <div class="panel-header">
            <h2 id="novidades-novembro">v1.0.0 · Novembro de 2026</h2>
        </div>
        <ul style="padding-inline-start: 1.25rem; line-height: 1.7">
            <li><strong>Listas vinculadas.</strong> O painel <em>Ver listas</em> distingue os tipos de fonte por ícone, cor e rótulo.</li>
            <li><strong>Acesso ao feed.</strong> A tela de acesso restrito mostra o status da solicitação e orienta como pedir a liberação do IP de origem.</li>
            @if (auth()->user()->isAdmin())
                <li><strong>Central Anatel.</strong> A caixa de e-mail é consultada diariamente. Os anexos novos geram prévias que aguardam aprovação.</li>
                <li><strong>Contatos da empresa.</strong> A confirmação de aprovação pode ser enviada ao contato principal e aos adicionais.</li>
                <li><strong>Auditoria.</strong> Eventos de geração do RPZ são descritos em português, e verificações de rotina ficam disponíveis pelo filtro.</li>
            @endif
        </ul>
    </section>
@endsection
