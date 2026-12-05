@if($count === 0)
    <p class="station-empty px-0 pb-0 mb-0">No completed sales in the selected period.</p>
@else
    @php
        $bucketCount = count($trend);
        $runningTotal = 0;
        $cumulative = [];
        foreach ($trend as $entry) {
            $runningTotal += $entry['total'];
            $cumulative[] = $runningTotal;
        }
        $peak = max(1, max($cumulative));
        $interval = 10 ** floor(log10($peak / 4));
        $chartStep = ceil($peak / 4 / $interval) * $interval;
        $chartMax = 4 * $chartStep;
        $chartPoints = [];
        foreach ($cumulative as $index => $runningAmount) {
            $chartPoints[] = [(100 * ($index + .5)) / $bucketCount, 100 - (100 * $runningAmount / $chartMax)];
        }
        $lineStart = array_map(fn ($point) => $point[0].'% '.max(0, $point[1] - .6).'%', $chartPoints);
        $lineEnd = array_map(fn ($point) => $point[0].'% '.min(100, $point[1] + .6).'%', array_reverse($chartPoints));
        $compactPesos = static fn ($amount) => match (true) {
            $amount >= 1_000_000_000 => number_format($amount / 1_000_000_000, 1).'B',
            $amount >= 1_000_000 => number_format($amount / 1_000_000, 1).'M',
            $amount >= 1_000 => number_format($amount / 1_000, 1).'K',
            default => number_format($amount, floor($amount) == $amount ? 0 : 2),
        };
    @endphp
    <div class="station-chart-legend-list">
        <span class="station-chart-legend">Sales per interval</span>
        <span class="station-chart-legend station-chart-legend-total">Running total</span>
    </div>
    <div class="station-chart-scroll" tabindex="0" role="region" aria-label="Completed sales chart">
        <div class="station-chart" style="--station-chart-buckets: {{ $bucketCount }}">
            <div class="station-chart-scale small text-secondary" aria-hidden="true">
                @for($tick = 4; $tick >= 0; $tick--)
                    <span>₱{{ $compactPesos($tick * $chartStep) }}</span>
                @endfor
            </div>
            <div class="station-chart-series">
                <ol class="station-trend" role="list" aria-label="Sales totals in Philippine pesos">
                    @foreach($trend as $index => $entry)
                        <li>
                            <span class="station-trend-track" aria-hidden="true">
                                <span class="station-trend-bar" style="height: {{ max(0, 100 * $entry['total'] / $chartMax) }}%"></span>
                            </span>
                            <span class="station-chart-label" aria-hidden="true">{{ $entry['label'] }}</span>
                            <span class="visually-hidden">{{ $entry['range'] }}. Completed sales</span>
                            <span class="station-chart-amount">₱{{ number_format($entry['total'], 2) }}</span>
                            <span class="visually-hidden">. Running total ₱{{ number_format($cumulative[$index], 2) }}.</span>
                        </li>
                    @endforeach
                </ol>
                <div class="station-chart-line" aria-hidden="true">
                    <span class="station-chart-stroke" style="clip-path: polygon({{ implode(', ', array_merge($lineStart, $lineEnd)) }})"></span>
                    @foreach($chartPoints as [$x, $y])
                        <span class="station-chart-point" style="left: {{ $x }}%; top: {{ $y }}%"></span>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
    @if($bucketCount >= 6)
        <p class="small text-secondary d-sm-none mt-1 mb-0">Scroll sideways to see all intervals.</p>
    @endif
@endif
