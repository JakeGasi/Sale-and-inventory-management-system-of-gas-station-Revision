@extends('layouts.station')
@section('title', 'Sales and inventory reports')
@section('content')
<form method="get" class="card card-body mb-3 station-page-controls station-report-controls" data-report-period>
    <div class="station-actions">
        <label>Period <select class="form-select" name="period">
            <option value="daily">Daily</option>@can('report.yearly')<option value="yearly" @selected($period === 'yearly')>Yearly</option>@endcan
        </select></label>
        <label data-period-field="daily">Daily date <input class="form-control" name="date" type="date" value="{{ $date }}"></label>
        <label data-period-field="yearly">Year <input class="form-control" name="year" type="number" min="2000" max="2100" value="{{ $year }}"></label>
        <div class="station-form-buttons">
            <button class="btn btn-warning">Run report</button>
            @if($printing)
                <button type="button" class="btn btn-outline-primary" onclick="window.print()">Print report</button>
            @else
                <a class="btn btn-outline-primary" target="_blank" rel="noopener"
                   href="{{ route('reports.index', ['period' => $period, 'date' => $date, 'year' => $year, 'print' => 1]) }}">Print report</a>
            @endif
        </div>
    </div>
</form>
<h2 class="h5">{{ $period === 'yearly' ? $localStart->format('Y') : $localStart->format('F j, Y') }}</h2>
<div class="station-reference-split">
    <section class="card card-body">
        <h3 class="h5">Sales by fuel grade</h3>
        @php
            $fuelTotal = $fuelSales->sum('amount');
            $colors = ['#05a9df', '#ffd600', '#07547d', '#67d9f2', '#8196ad'];
            $pieStops = [];
            $percent = 0;
            foreach ($fuelSales as $index => $grade) {
                $next = $fuelTotal > 0 ? $percent + (100 * $grade->amount / $fuelTotal) : 0;
                $pieStops[] = $colors[$index % count($colors)].' '.$percent.'% '.$next.'%';
                $percent = $next;
            }
        @endphp
        <div class="station-grade-chart">
            <div class="station-grade-ring" aria-hidden="true" @if($fuelTotal > 0) style="background: conic-gradient({{ implode(', ', $pieStops) }})" @endif>
                <strong>₱{{ number_format($fuelTotal, 2) }}</strong>
            </div>
            <ul class="list-unstyled mb-0">
                @forelse($fuelSales as $index => $grade)
                    <li><span class="station-grade-swatch" style="background-color: {{ $colors[$index % count($colors)] }}"></span>{{ $grade->grade }} <strong>₱{{ number_format($grade->amount, 2) }}</strong></li>
                @empty
                    <li class="text-secondary">No fuel sales in this period.</li>
                @endforelse
            </ul>
        </div>
        <p class="small text-secondary mt-2 mb-0">Fuel line totals before receipt-wide discounts.</p>
    </section>
    <section class="card card-body">
        <h3 class="h5">{{ $period === 'yearly' ? 'Monthly sales trend' : 'Daily sales trend' }}</h3>
        @if($count > 0)
            @php($peak = max(1, max($trendTotals)))
            <ol class="station-report-trend" style="--station-report-buckets: {{ count($trend) }}">
                @foreach($trend as $index => $label)
                    <li>
                        <span title="₱{{ number_format($trendTotals[$index], 2) }}" aria-hidden="true" style="--station-report-bar: {{ max(0, 100 * $trendTotals[$index] / $peak) }}%"></span>
                        <small>{{ $label }} <span class="visually-hidden">₱{{ number_format($trendTotals[$index], 2) }}</span></small>
                    </li>
                @endforeach
            </ol>
        @else
            <p class="text-secondary mb-0">No completed sales in this period.</p>
        @endif
    </section>
</div>
<section class="card card-body mb-3">
    <h3 class="h6">Sales by payment method</h3>
    <p><strong class="station-metric">₱{{ number_format($total, 2) }}</strong> · {{ $count }} completed transactions</p>
    <dl class="station-summary mb-0">@foreach(['cash'=>'Cash','card'=>'Card','gcash'=>'GCash','maya'=>'Maya','pricelocq'=>'PriceLOCQ'] as $key => $label)
        <div>
            <dt><span class="badge station-payment-badge" data-payment-tone="{{ $key === 'cash' ? 'cash' : ($key === 'card' ? 'card' : 'wallet') }}">{{ $label }}</span></dt>
            <dd class="mt-1">₱{{ number_format($payments[$key] ?? 0, 2) }}</dd>
        </div>
    @endforeach</dl>
</section>
<h3 class="h5">Inventory movements</h3>
<p>Historical quantities are available from the first tracked movement for each item. Earlier dates may have incomplete inventory history.</p>
<div class="table-responsive mb-3" tabindex="0" role="region" aria-label="Inventory report"><table class="table">
    <thead><tr><th>Item</th><th>Unit</th><th class="station-number">Opening</th><th class="station-number">Receipts</th><th class="station-number">Sales deductions</th><th class="station-number">Voids restored</th><th class="station-number">Adjustments</th><th class="station-number">Closing</th><th>Ledger starts</th></tr></thead>
    <tbody>@forelse($inventory as $row)
        @php($tracked = $row['trackedAt'] && \Carbon\Carbon::parse($row['trackedAt'], 'UTC')->lt($period === 'yearly' ? $localStart->addYear() : $localStart->addDay()))
        <tr><td>{{ $row['type'] === 'fuel' ? $row['item']->code.' · ' : '' }}{{ $row['item']->name }}</td><td>{{ $row['type'] === 'fuel' ? 'L' : 'packages' }}</td>
        @if($tracked)
            <td class="station-number">{{ number_format($row['opening'], $row['type'] === 'fuel' ? 2 : 0) }}</td><td class="station-number">{{ number_format($row['changes']['delivery'] ?? 0, $row['type'] === 'fuel' ? 2 : 0) }}</td><td class="station-number">{{ number_format($row['changes']['sale'] ?? 0, $row['type'] === 'fuel' ? 2 : 0) }}</td>
            <td class="station-number">{{ number_format($row['changes']['void'] ?? 0, $row['type'] === 'fuel' ? 2 : 0) }}</td><td class="station-number">{{ number_format($row['changes']['adjustment'] ?? 0, $row['type'] === 'fuel' ? 2 : 0) }}</td><td class="station-number">{{ number_format($row['closing']->toFloat(), $row['type'] === 'fuel' ? 2 : 0) }}</td>
        @else
            <td colspan="6">No ledger history for this period</td>
        @endif
        <td class="station-time">{{ $row['trackedAt'] ? \Carbon\Carbon::parse($row['trackedAt'], 'UTC')->timezone(config('app.station_timezone'))->format('Y-m-d H:i') : '—' }}</td></tr>
    @empty <tr><td colspan="9">No inventory items are configured.</td></tr> @endforelse</tbody>
</table></div>
<h3 class="h5">Transaction detail</h3>
<div class="table-responsive" tabindex="0" role="region" aria-label="Transaction detail"><table class="table">
    <thead><tr><th>Receipt</th><th>Time</th><th>Cashier</th><th class="station-number">Total (₱)</th></tr></thead>
    <tbody>@forelse($recent as $sale)
        <tr><td><a href="{{ route('pos.receipt', $sale) }}">{{ $sale->receipt_no }}</a></td>
            <td class="station-time">{{ $sale->created_at->timezone(config('app.station_timezone'))->format('Y-m-d H:i') }}</td><td>{{ $sale->cashier?->name }}</td><td class="station-number">₱{{ number_format($sale->total, 2) }}</td></tr>
    @empty <tr><td colspan="4">No transactions in this period.</td></tr> @endforelse</tbody>
</table></div>
@if($printing)
    <script>window.addEventListener('load', () => window.print());</script>
@else
    {{ $recent->onEachSide(1)->links('station.partials.pagination', ['label' => 'Report transactions']) }}
@endif
@endsection
