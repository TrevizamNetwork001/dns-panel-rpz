@php
    $sync = $log->action === 'lista.externa.sync';
    $disk = $log->action === 'health.disk_low';
    // Preservar a sequência se o uso mudar e depois voltar ao valor anterior.
    $rows = $disk
        ? $group->chunkWhile(fn ($entry, $key, $chunk) => $entry->description === $chunk->last()->description)
        : $group->chunk(1);
    $name = $log->target_type === 'servidor' ? $targetNames['servidor']->get($log->target_id) : null;
    $label = $sync ? 'Fontes sincronizadas' : ($disk ? 'Uso de disco elevado' : 'Aviso de atualização sem confirmação');
    $terms = mb_strtolower(implode(' ', [$label, $name, $log->empresa?->nome, $log->action, $log->created_at->format('d/m/Y'), $group->pluck('description')->implode(' ')]));
@endphp
<li class="audit-event audit-security-day audit-group" data-audit-search="{{ $terms }}">
    <time class="audit-date" datetime="{{ $log->created_at->toIso8601String() }}"><strong>{{ $log->created_at->format('H:i:s') }}</strong><span>{{ $log->created_at->format('d/m/Y') }}</span></time>
    <details open>
        <summary>
            @if ($log->empresa)<strong>{{ $log->empresa->nome }}</strong>@endif
            <strong>{{ $label }}</strong>
            @if ($disk)<span class="audit-severity-pill">Alto</span>@endif
            <span>{{ $sync ? $group->count().' com alterações' : $group->count().' ocorrências' }}</span>
            @if ($name)<span> · {{ $name }}</span>@endif
        </summary>
        <ul>
            @foreach ($rows as $row)
                @php $entry = $row->first(); $info = $entry->adminSummary($name, null); @endphp
                <li>
                    @foreach ($row as $occurrence)
                        <time datetime="{{ $occurrence->created_at->toIso8601String() }}">{{ $occurrence->created_at->format('H:i:s') }}</time>
                    @endforeach
                    @if ($info)
                        @if ($disk || $sync)<strong>{{ $info[0] }}</strong>@endif
                        <span>{{ implode(' · ', array_filter(array_slice($info[1], $disk ? 0 : 1))) }}</span>
                    @else
                        <span>{{ $entry->displayDescription() }}</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </details>
</li>
