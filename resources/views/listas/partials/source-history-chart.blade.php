    @php
        $chartW = 900;
        $chartH = 220;
        $padL = 40;
        $padR = 12;
        $padT = 12;
        $padB = 28;
        $plotW = $chartW - $padL - $padR;
        $plotH = $chartH - $padT - $padB;

        $maxValor = collect($diario)->flatMap(fn ($d) => [$d['adicionados'], $d['removidos']])->max() ?: 0;

        // Escala logaritmica (log1p): um pico isolado de import inicial (dezenas
        // de milhares de dominios num unico dia) nao pode esmagar os outros dias
        // a zero visual numa escala linear. log1p aceita valor 0 sem quebrar.
        $axisMax = max($maxValor, 1);
        $gridSteps = min(5, $axisMax);
        $logMax = log(1 + $axisMax);
        $usaEscalaLog = $maxValor > 0 && ($maxValor / max(1, collect($diario)->flatMap(fn ($d) => [$d['adicionados'], $d['removidos']])->filter(fn ($v) => $v > 0)->min() ?? 1)) > 20;

        $n = max(count($diario), 1);
        $groupW = $plotW / $n;
        $barW = min(24, ($groupW - 4) / 2);

        $yFor = $usaEscalaLog
            ? fn ($valor) => $padT + $plotH - ($logMax > 0 ? (log(1 + max($valor, 0)) / $logMax) * $plotH : 0)
            : fn ($valor) => $padT + $plotH - (($valor / $axisMax) * $plotH);

        $mostrarLabelDia = fn ($i) => $n <= 10 || $i % (int) ceil($n / 10) === 0;
    @endphp

    <div class="panel" style="margin-bottom:14px">
        <div class="panel-header">
            <h2>{{ $unidade }} por dia</h2>
            <div style="display:flex;gap:14px;align-items:center;font-size:11px;color:var(--text-muted)">
                <span style="display:flex;align-items:center;gap:5px"><span style="width:10px;height:10px;border-radius:2px;background:#1f9d73;display:inline-block"></span>Adicionados</span>
                <span style="display:flex;align-items:center;gap:5px"><span style="width:10px;height:10px;border-radius:2px;background:#b87b28;display:inline-block"></span>Removidos</span>
            </div>
        </div>
        <div class="source-chart-scroll" tabindex="0" aria-label="Gráfico por dia. Role horizontalmente para consultar todas as datas."><svg id="historico-chart" viewBox="0 0 {{ $chartW }} {{ $chartH }}" style="width:100%;height:auto;overflow:visible" role="img" aria-label="{{ $unidade }} adicionados e removidos por dia">
            {{-- gridlines --}}
            @for ($g = 0; $g <= $gridSteps; $g++)
                @php
                    $frac = $g / $gridSteps;
                    $gy = $padT + $plotH - $frac * $plotH;
                    $gv = $usaEscalaLog
                        ? (int) round(exp($logMax * $frac) - 1)
                        : (int) round($axisMax * $frac);
                @endphp
                <line x1="{{ $padL }}" y1="{{ $gy }}" x2="{{ $chartW - $padR }}" y2="{{ $gy }}" stroke="var(--border)" stroke-width="1" />
                <text x="{{ $padL - 8 }}" y="{{ $gy + 3 }}" text-anchor="end" font-size="12" fill="var(--text-muted)">{{ number_format($gv, 0, ',', '.') }}</text>
            @endfor

            {{-- baseline --}}
            <line x1="{{ $padL }}" y1="{{ $padT + $plotH }}" x2="{{ $chartW - $padR }}" y2="{{ $padT + $plotH }}" stroke="var(--border)" stroke-width="1" />

            {{-- barras --}}
            @foreach ($diario as $i => $d)
                @php
                    $gx = $padL + $i * $groupW;
                    $xAdd = $gx + ($groupW / 2) - $barW - 1;
                    $xRem = $gx + ($groupW / 2) + 1;
                    $yAdd = $yFor($d['adicionados']);
                    $yRem = $yFor($d['removidos']);
                    $hAdd = ($padT + $plotH) - $yAdd;
                    $hRem = ($padT + $plotH) - $yRem;
                @endphp
                @if ($d['adicionados'] > 0)
                    <rect x="{{ $xAdd }}" y="{{ $yAdd }}" width="{{ $barW }}" height="{{ $hAdd }}" rx="4" fill="#1f9d73">
                        <title>{{ \Illuminate\Support\Carbon::parse($d['dia'])->format('d/m/Y') }} — {{ $d['adicionados'] }} adicionado(s)</title>
                    </rect>
                @endif
                @if ($d['removidos'] > 0)
                    <rect x="{{ $xRem }}" y="{{ $yRem }}" width="{{ $barW }}" height="{{ $hRem }}" rx="4" fill="#b87b28">
                        <title>{{ \Illuminate\Support\Carbon::parse($d['dia'])->format('d/m/Y') }} — {{ $d['removidos'] }} removido(s)</title>
                    </rect>
                @endif
                @if ($mostrarLabelDia($i))
                    <text x="{{ $gx + $groupW / 2 }}" y="{{ $chartH - 8 }}" text-anchor="middle" font-size="12" fill="var(--text-muted)">{{ \Illuminate\Support\Carbon::parse($d['dia'])->format('d/m') }}</text>
                @endif
            @endforeach
        </svg></div>
        <p class="source-mobile-hint">Deslize o gráfico para consultar todas as datas.</p>
        <p class="source-help">Passe o mouse numa barra pra ver o valor exato. Sem barra = sem mudança naquele dia.@if ($usaEscalaLog) Escala logarítmica — dias com poucas mudanças ficam maiores do que a proporção real com um pico isolado (ex: import inicial da lista).@endif</p>
    </div>
