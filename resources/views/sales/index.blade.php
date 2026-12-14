@extends('layouts.station')
@section('title', 'Sales')
@section('content')
<form method="get" action="{{ route('sales.index') }}" class="card card-body mb-3" data-report-period>
    <div class="station-actions">
        <label>Period
            <select class="form-select" name="period">
                @foreach($periods as $key => $label)
                    <option value="{{ $key }}" @selected($period === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label data-period-field="date">Sale date <input class="form-control" name="date" type="date" value="{{ $date }}"></label>
        <div class="station-form-buttons">
            <button type="submit" class="btn btn-warning">Apply filters</button>
            @can('report.daily')
                <a class="btn btn-outline-primary" href="{{ route('reports.index', $reportFilters) }}">Open full sales report</a>
            @endcan
        </div>
    </div>
</form>

<section aria-labelledby="sales-summary-heading">
    <h2 id="sales-summary-heading" class="h5 mb-1">Sales Summary</h2>
    <p class="small text-secondary mb-2">
        <time datetime="{{ $start->toDateString() }}">{{ $start->format('M j, Y') }}</time>
        @unless($start->isSameDay($lastDay))
            – <time datetime="{{ $lastDay->toDateString() }}">{{ $lastDay->format('M j, Y') }}</time>
        @endunless
        @if($ownSales) · Your completed transactions @endif
    </p>
    <div class="station-reference-metrics station-reference-metrics-three">
        <div class="card card-body"><span>Sales total</span><strong class="station-metric">₱{{ number_format($total, 2) }}</strong></div>
        <div class="card card-body"><span>Completed transactions</span><strong class="station-metric">{{ number_format($count) }}</strong></div>
        <div class="card card-body"><span>Average sale</span><strong class="station-metric">₱{{ number_format($average, 2) }}</strong></div>
    </div>
</section>

@include('sales.trend')

<section class="card card-body mb-3" aria-labelledby="sales-payments-heading">
    <h2 id="sales-payments-heading" class="h5 mb-2">Sales by payment method</h2>
    <dl class="station-summary mb-0">
        @foreach(\App\Enums\PaymentMethod::cases() as $method)
            <div>
                <dt><span class="badge station-payment-badge" data-payment-tone="{{ $method->isCashless() ? ($method->value === 'card' ? 'card' : 'wallet') : 'cash' }}">{{ $method->name }}</span></dt>
                <dd class="mt-1">₱{{ number_format($payments[$method->value] ?? 0, 2) }}</dd>
            </div>
        @endforeach
    </dl>
</section>

<section class="card station-reference-table" aria-labelledby="sales-transactions-heading">
    <div class="card-header"><h2 class="h5 mb-0" id="sales-transactions-heading">Completed transactions</h2></div>
    <div class="table-responsive" tabindex="0" role="region" aria-labelledby="sales-transactions-heading">
        <table class="table align-middle">
            <thead><tr><th scope="col">Receipt</th><th scope="col">Date and time</th><th scope="col">Cashier</th><th scope="col" class="station-number">Total (₱)</th></tr></thead>
            <tbody>
                @forelse($transactions as $sale)
                    @php($soldAt = $sale->created_at->copy()->timezone($start->getTimezone()))
                    <tr>
                        <th scope="row">
                            @can('sales.view')
                                <a href="{{ route('pos.receipt', $sale) }}" aria-label="View receipt {{ $sale->receipt_no }}">{{ $sale->receipt_no }}</a>
                            @else
                                {{ $sale->receipt_no }}
                            @endcan
                        </th>
                        <td class="station-time"><time datetime="{{ $soldAt->toIso8601String() }}">{{ $soldAt->format('M j, Y H:i') }}</time></td>
                        <td>{{ $sale->cashier?->name ?? 'Unknown cashier' }}</td>
                        <td class="station-number">₱{{ number_format($sale->total, 2) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="4" class="station-empty">No completed transactions in this period.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $transactions->onEachSide(1)->links('station.partials.pagination', ['label' => 'Completed transactions']) }}
</section>
@endsection
