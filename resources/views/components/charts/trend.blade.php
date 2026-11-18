{{--
    Gráfico de evolução no tempo (colunas ou linha), em HTML/SVG puro.
    - labels: rótulos do eixo X (ex.: ["Dez/25", "Jan/26"...])
    - series: [['name' => 'Abertos', 'color' => 'var(--chart-1)', 'values' => [...]], ...]  (null = sem dados no mês)
    - type: 'columns' | 'line' (linha usa só a primeira série)
    - format: 'int' | 'percent' | 'hours'
    - max: topo fixo do eixo (ex.: 100 para %); target: ['value' => 90, 'label' => 'Meta 90%']
--}}
@props(['labels', 'series', 'type' => 'columns', 'format' => 'int', 'max' => null, 'target' => null, 'height' => 200, 'caption', 'compact' => false])

@php
    $fmt = fn (?float $v, bool $short = false) => match (true) {
        $v === null => 'sem dados',
        $format === 'percent' => number_format($v, $short ? 0 : 1, ',', '.').'%',
        $format === 'hours' => $v >= 48 ? number_format($v / 24, $short ? 0 : 1, ',', '.').' dias' : number_format($v, $short ? 0 : 1, ',', '.').' h',
        default => number_format($v, 0, ',', '.'),
    };

    // Escala "redonda": 4 ou 5 linhas de grade com passos 1, 2, 5, 10...
    $dataMax = collect($series)->flatMap(fn ($s) => $s['values'])->filter(fn ($v) => $v !== null)->max() ?? 0;
    if ($max !== null) {
        $top = $max;
        $step = $max / 4;
    } else {
        $raw = max($dataMax, $target['value'] ?? 0) / 4;
        // Horas acima de 2 dias aparecem em dias no eixo: o passo vira dias inteiros.
        $unit = $format === 'hours' && $dataMax >= 48 ? 24 : 1;
        $raw /= $unit;
        $exp = $raw > 0 ? 10 ** floor(log10($raw)) : 1;
        $f = $raw / $exp;
        $step = ($f <= 1 ? 1 : ($f <= 2 ? 2 : ($f <= 5 ? 5 : 10))) * $exp;
        if ($format === 'int' || $unit === 24) {
            $step = max(1, $step);
        }
        $step *= $unit;
        $top = max($step, ceil(max($dataMax, 0.0001) / $step) * $step);
    }
    $ticks = range(0, (int) round($top / $step));
    $pct = fn (?float $v) => $v === null ? null : max(0, min(100, $v / $top * 100));

    $count = count($labels);
    $multi = count($series) > 1;
    $line = $type === 'line';

    // Pontos da linha (viewBox 0..100); um mês sem dados quebra a linha.
    $segments = [];
    if ($line) {
        $current = [];
        foreach ($series[0]['values'] as $i => $v) {
            if ($v === null) {
                if ($current) { $segments[] = $current; }
                $current = [];
                continue;
            }
            $current[] = round(($i + 0.5) / $count * 100, 3).','.round(100 - $pct($v), 3);
        }
        if ($current) { $segments[] = $current; }
    }
@endphp

<figure {{ $attributes->merge(['class' => 'space-y-3']) }} x-data="{ hover: null }">
    @if ($multi)
        <div class="flex flex-wrap gap-4 text-xs text-gray-600" aria-hidden="true">
            @foreach ($series as $s)
                <span class="inline-flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background: {{ $s['color'] }}"></span>{{ $s['name'] }}</span>
            @endforeach
        </div>
    @endif

    <div class="flex gap-2" role="img" aria-label="{{ $caption }}">
        {{-- Eixo Y --}}
        <div class="relative w-12 shrink-0 text-right text-[11px] tabular-nums text-gray-400" style="height: {{ $height }}px" aria-hidden="true">
            @foreach ($ticks as $t)
                <span class="absolute right-0 -translate-y-1/2" style="top: {{ 100 - $t * $step / $top * 100 }}%">{{ $fmt($t * $step, true) }}</span>
            @endforeach
        </div>

        <div class="min-w-0 flex-1">
            {{-- Área do gráfico --}}
            <div class="relative" style="height: {{ $height }}px">
                @foreach ($ticks as $t)
                    <div class="absolute inset-x-0 border-t" style="top: {{ 100 - $t * $step / $top * 100 }}%; border-color: var(--chart-grid)"></div>
                @endforeach

                @if ($target)
                    <div class="absolute inset-x-0 border-t-2 border-dashed border-gray-400" style="top: {{ 100 - $pct($target['value']) }}%"></div>
                    <span class="absolute right-0 -translate-y-full pb-0.5 text-[11px] font-medium text-gray-500" style="top: {{ 100 - $pct($target['value']) }}%">{{ $target['label'] }}</span>
                @endif

                @if ($line)
                    <svg class="absolute inset-0 h-full w-full overflow-visible" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                        @foreach ($segments as $points)
                            <polyline points="{{ implode(' ', $points) }}" fill="none" stroke="{{ $series[0]['color'] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                        @endforeach
                    </svg>
                @endif

                {{-- Uma coluna por mês: barras (ou ponto da linha) + alvo de hover maior que a marca --}}
                <div class="absolute inset-0 flex">
                    @foreach ($labels as $i => $label)
                        <div class="relative flex h-full min-w-0 flex-1 items-end justify-center gap-0.5 px-1 outline-none sm:px-2"
                             tabindex="0" @mouseenter="hover = {{ $i }}" @mouseleave="hover = null" @focus="hover = {{ $i }}" @blur="hover = null">
                            <div class="pointer-events-none absolute inset-y-0 left-1/2 -translate-x-1/2 border-l border-gray-300" x-show="hover === {{ $i }}" x-cloak></div>

                            @if ($line)
                                @php($v = $series[0]['values'][$i])
                                @if ($v !== null)
                                    <span class="absolute left-1/2 h-2.5 w-2.5 -translate-x-1/2 translate-y-1/2 rounded-full ring-2"
                                          style="bottom: {{ $pct($v) }}%; background: {{ $series[0]['color'] }}; --tw-ring-color: rgb(var(--surface))"></span>
                                @endif
                            @else
                                @foreach ($series as $s)
                                    @php($v = $s['values'][$i])
                                    <div class="min-w-0 max-w-[1.75rem] flex-1 rounded-t" style="height: {{ $pct($v) ?? 0 }}%; min-height: {{ $v ? '2px' : '0' }}; background: {{ $s['color'] }}"></div>
                                @endforeach
                            @endif

                            {{-- Tooltip --}}
                            <div x-show="hover === {{ $i }}" x-cloak
                                 class="pointer-events-none absolute bottom-full z-20 mb-2 w-max min-w-[8rem] rounded-md border border-gray-200 bg-white px-3 py-2 text-xs shadow-lg
                                        {{ $i < $count / 2 ? 'left-0' : 'right-0' }}">
                                <div class="mb-1 font-semibold text-gray-900">{{ $label }}</div>
                                @foreach ($line ? [$series[0]] : $series as $s)
                                    <div class="flex items-center justify-between gap-4 text-gray-600">
                                        <span class="inline-flex items-center gap-1.5"><span class="h-2 w-2 rounded-sm" style="background: {{ $s['color'] }}"></span>{{ $s['name'] }}</span>
                                        <span class="font-medium tabular-nums text-gray-900">{{ $fmt($s['values'][$i]) }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            {{-- Eixo X: com muitos meses em pouco espaço, mostra um rótulo sim, outro não --}}
            <div class="mt-1.5 flex text-[11px] text-gray-500" aria-hidden="true">
                @foreach ($labels as $i => $label)
                    <span @class([
                        'min-w-0 flex-1 whitespace-nowrap text-center',
                        'invisible sm:visible' => ! $compact && $count > 6 && ($count - 1 - $i) % 2 === 1,
                        'invisible' => $compact && $count > 6 && ($count - 1 - $i) % 2 === 1,
                    ])>{{ $label }}</span>
                @endforeach
            </div>
        </div>
    </div>

    <details class="text-xs text-gray-600">
        <summary class="cursor-pointer select-none text-gray-500 hover:text-gray-700">Ver tabela</summary>
        <div class="mt-2 overflow-x-auto">
            <table class="w-full">
                <caption class="sr-only">{{ $caption }}</caption>
                <thead class="text-left text-gray-500">
                    <tr>
                        <th class="py-1 pe-3 font-medium">Mês</th>
                        @foreach ($series as $s)<th class="py-1 pe-3 text-right font-medium">{{ $s['name'] }}</th>@endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @foreach ($labels as $i => $label)
                        <tr>
                            <td class="py-1 pe-3">{{ $label }}</td>
                            @foreach ($series as $s)<td class="py-1 pe-3 text-right tabular-nums">{{ $fmt($s['values'][$i]) }}</td>@endforeach
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </details>
</figure>
