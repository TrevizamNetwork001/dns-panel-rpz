@if ($ultimoHealthCheck)
    <div class="{{ $ultimoHealthCheck->action === 'health.ok' ? 'settings-note' : 'alert-error' }}">
        <strong>{{ $ultimoHealthCheck->action === 'health.ok' ? 'Verificação normal' : 'Alerta de saúde' }}</strong>
        · {{ $ultimoHealthCheck->created_at->format('d/m/Y H:i') }}
        <div>{{ $ultimoHealthCheck->description }}</div>
    </div>
@else
    <p>Aguardando a primeira verificação de saúde.</p>
@endif
