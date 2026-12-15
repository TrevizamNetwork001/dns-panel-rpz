@php
    // O health check registra os números em formato brasileiro na descrição da auditoria.
    $normal = $ultimoHealthCheck?->action === 'health.ok';
    $hasDisk = ($normal || $ultimoHealthCheck?->action === 'health.disk_low')
        && preg_match('/^Disco em ([0-9]+,[0-9]+)% de uso\. ([0-9.,]+) GiB livres de ([0-9.,]+) GiB\. Alerta a partir de ([0-9]+)%\.( Certificado e site OK\.)?$/', (string) $ultimoHealthCheck->description, $disk);
@endphp

@if ($hasDisk)
    @php
        $used = (float) str_replace(',', '.', $disk[1]);
        $warning = ! $normal || $used >= (int) $disk[4];
    @endphp
    <div class="settings-health {{ $warning ? 'is-warning' : '' }}">
        <div class="settings-health-heading">
            <strong><i aria-hidden="true"></i>{{ $warning ? 'Alerta de espaço em disco' : 'Verificação normal' }}</strong>
            <time datetime="{{ $ultimoHealthCheck->created_at->toAtomString() }}">
                Última verificação em {{ $ultimoHealthCheck->created_at->format('d/m/Y') }} às {{ $ultimoHealthCheck->created_at->format('H:i') }}
            </time>
        </div>
        <div class="settings-disk-heading">
            <span id="settings-disk-label">Uso do disco</span>
            <strong>{{ $disk[1] }}%</strong>
        </div>
        <div class="settings-disk-track" role="meter" aria-labelledby="settings-disk-label"
             aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $used }}" aria-valuetext="{{ $disk[1] }}%">
            <div style="width:{{ $used }}%"></div>
        </div>
        <dl>
            <div><dt>Espaço livre</dt><dd>{{ $disk[2] }} GiB de {{ $disk[3] }} GiB</dd></div>
            <div><dt>Limite de alerta</dt><dd>{{ $disk[4] }}%</dd></div>
            @if ($normal && isset($disk[5]))
                <div><dt>Certificado e site</dt><dd><i aria-hidden="true"></i>Operacionais</dd></div>
            @endif
        </dl>
    </div>
@else
    @include('partials.admin-health')
@endif
