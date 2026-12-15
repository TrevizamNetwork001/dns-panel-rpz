@php
    $alertPercent = \App\Services\R2BackupUploader::ALERT_PERCENT;
    $reference = \App\Services\R2BackupUploader::REFERENCE_BYTES;
@endphp
<section id="r2-usage" class="r2-usage {{ ($r2Usage['warning'] ?? false) ? 'is-warning' : '' }}" tabindex="-1" aria-labelledby="r2-title">
    <div class="r2-header">
        <div>
            <h3 id="r2-title">Espaço no R2</h3>
            @if ($r2Usage)
                <small>Última consulta em {{ \Carbon\Carbon::parse($r2Usage['checked_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</small>
            @else
                <small>Consulte o bucket para ver o consumo atual.</small>
            @endif
        </div>
        <form action="{{ route('configuracoes.r2.storage') }}" method="POST">
            @csrf
            <button type="submit" class="button button-secondary">Consultar espaço via API</button>
        </form>
    </div>
    @if ($r2Usage)
        @php($percent = 100 * $r2Usage['bytes'] / $reference)
        <dl>
            <div><dt>Usado no bucket</dt><dd>{{ number_format($r2Usage['bytes'] / 1e9, 3, ',', '.') }} <small>GB</small></dd></div>
            <div><dt>Margem até 10 GB</dt><dd>{{ number_format($r2Usage['free_tier_remaining_bytes'] / 1e9, 3, ',', '.') }} <small>GB</small></dd></div>
            <div><dt>Arquivos</dt><dd>{{ number_format($r2Usage['objects'], 0, ',', '.') }}</dd></div>
        </dl>
        <div class="r2-track" aria-hidden="true">
            <div style="width:{{ min(100, $percent) }}%"></div>
            <i style="left:{{ $alertPercent }}%"></i>
        </div>
        <div class="r2-legend">
            <strong>{{ number_format($percent, 2, ',', '.') }}% de 10 GB</strong>
            <span>Alerta semanal no Telegram a partir de {{ $alertPercent }}%</span>
        </div>
        @if ($r2Usage['warning'])
            <p role="alert">O consumo deste bucket atingiu {{ $alertPercent }}% ou mais da referência de 10 GB.</p>
        @endif
    @endif
    <p class="settings-note">A franquia Standard de 10 GB-mês é compartilhada pela conta. Esta estimativa considera apenas o uso atual deste bucket e não indica o saldo de cobrança.</p>
</section>
