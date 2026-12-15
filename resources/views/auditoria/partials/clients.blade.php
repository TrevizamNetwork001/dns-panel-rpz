<details class="panel audit-clients">
    <summary>
        <strong>RPZ por cliente <span class="audit-count">{{ $overview->count() }}</span></strong>
        <span class="audit-order">Empresas ativas · Situação atual</span>
    </summary>
    <ul class="audit-client-list">
        @foreach ($overview as $item)
            @php
                $client = $item['client'];
                $last = $item['last'];
            @endphp
            <li class="audit-client-row">
                <div>
                    <strong>{{ $client->nome }}</strong>
                    <span class="audit-consultation is-{{ $item['state'] }}">{{ $item['status'] }}</span>
                </div>
                <div>
                    @if ($item['published'])
                        <span class="audit-version">Publicada {{ $item['published'] }} · Consultada {{ $last?->revision ?? '—' }}</span>
                        @if ($item['at'])<time datetime="{{ $item['at']->toIso8601String() }}">Publicação em {{ $item['at']->format('d/m/Y H:i:s') }}</time>@endif

                    @endif
                </div>
                <div>
                    @if ($last)
                        <time datetime="{{ $last->created_at->toIso8601String() }}">Consulta em {{ $last->created_at->format('d/m/Y H:i:s') }}</time>
                        <bdi>IP {{ $last->ip_address }}</bdi>

                    @endif
                </div>
            </li>
        @endforeach
    </ul>
</details>
