<tr>
    <td data-label="Nome" class="admin-fontes-name">
        <a href="{{ route('listas.botnet-c2') }}" class="table-primary-link">botnet.cl — C2</a>
        <small class="table-secondary-text">IPs de comando e controle · Regras RPZ por IP</small>
    </td>
    <td data-label="Tipo"><span class="status-pill is-info">Externa</span></td>
    <td data-label="Empresa · Escopo"><span title="A distribuição depende dos vínculos configurados">Catálogo · RPZ por IP</span></td>
    <td data-label="Entradas ativas" class="table-mono">
        @if ($publishedAt)
            {{ number_format($ipCount, 0, ',', '.') }} IPs
        @else
            —
        @endif
    </td>
    <td data-label="Última atualização" class="table-mono">
        @if ($publishedAt)
            <time datetime="{{ $publishedAt->toIso8601String() }}" title="{{ $publishedAt->format('d/m/Y H:i:s') }}">
                {{ \App\Http\Controllers\DashboardController::relativoPt($publishedAt) }}
            </time>
        @else
            —
        @endif
    </td>
    <td data-label="Status">
        <span class="status-pill {{ $publishedAt ? 'is-active' : 'is-inactive' }}" @if ($publishedAt) style="white-space:nowrap;word-break:normal;overflow-wrap:normal;flex-shrink:0" @endif>
            {{ $publishedAt ? 'Ativa' : 'Aguardando publicação' }}
        </span>
    </td>
    <td data-label="Ações">
        <x-actions-menu label="Ações da fonte botnet.cl">
            <a class="actions-menu-item" href="{{ route('listas.botnet-c2') }}">Ver detalhes</a>
            @if ($publishedAt)
                <a class="actions-menu-item" href="{{ route('rpz.botnet-c2') }}">Abrir zona RPZ</a>
            @endif
        </x-actions-menu>
    </td>
</tr>
