@extends('layouts.station')
@section('title', 'Station Dashboard')
@section('station-subtitle', 'SeaOil Station')
@section('station-page-class', 'station-dashboard')
@section('content')
<div class="station-dashboard-date">
    <time datetime="{{ $day->toDateString() }}">{{ $day->format('l, F j, Y') }}</time>
</div>
<div class="station-dashboard-metrics">
    <section class="card card-body">
        <span class="station-kpi-icon" aria-hidden="true">⛽︎</span>
        <div>
            <h2>Fuel in Tanks</h2>
            <strong class="station-metric">{{ number_format($tanks->sum('current_liters'), 2) }} L</strong>
            @if($tanks->sum('capacity_liters') > 0)
                <small>{{ number_format(100 * $tanks->sum('current_liters') / $tanks->sum('capacity_liters'), 1) }}% of total capacity</small>
            @else
                <small>No tank capacity recorded</small>
            @endif
        </div>
    </section>
    <section class="card card-body">
        <span class="station-kpi-icon" aria-hidden="true">🚚︎</span>
        <div>
        <h2>Deliveries today</h2>
        <strong class="station-metric">{{ number_format($todayDeliveries) }}</strong>
        <small>Recorded fuel deliveries</small>
        </div>
    </section>
    <section class="card card-body">
        <span class="station-kpi-icon" aria-hidden="true">⚠︎</span>
        <div>
        <h2>Low stock alerts</h2>
        <strong @class(['station-metric', 'station-dashboard-warning' => $lowStockCount > 0])>{{ number_format($lowStockCount) }}</strong>
        <small>Fuel tanks and lubricants</small>
        </div>
    </section>
</div>

<section class="card card-body station-dashboard-levels" aria-labelledby="dashboard-sales-heading">
    <div class="station-section-heading">
        <h2 id="dashboard-sales-heading" class="h5 mb-0">Sales overview</h2>
        <nav class="station-form-buttons" aria-label="Sales period">
            @foreach($salesPeriods as $value => $label)
                <a href="{{ route('dashboard', ['period' => $value]) }}"
                   @class(['btn btn-sm', $period === $value ? 'btn-warning' : 'btn-outline-primary'])
                   @if($period === $value) aria-current="true" @endif>{{ $label }}</a>
            @endforeach
        </nav>
    </div>
    <div class="station-section-heading mt-2">
        <p class="mb-0">
            <strong class="station-metric">₱{{ number_format($salesSummary['total'], 2) }}</strong>
            <span class="small text-secondary">
                {{ $salesPeriods[$period] }} · {{ number_format($salesSummary['count']) }} completed {{ Str::plural('transaction', $salesSummary['count']) }}
            </span>
        </p>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('sales.index', ['period' => $salesPeriod]) }}">View Sales</a>
    </div>
    @include('sales.trend-chart', ['count' => $salesSummary['count']])
</section>

<section class="card card-body station-levels station-dashboard-levels">
    <h2 class="h5 mb-2">Tank Levels</h2>
    <div class="station-level-list">
        @forelse($tanks as $tank)
            @php($fill = $tank->capacity_liters > 0 ? (100 * $tank->current_liters / $tank->capacity_liters) : null)
            <div class="station-level">
                <span class="station-kpi-icon" aria-hidden="true">⛽︎</span>
                <div>
                    <div class="station-level-heading">
                        <strong>{{ $tank->name }}</strong>
                        @if($fill !== null)<span class="badge">{{ number_format($fill, 1) }}%</span>@endif
                    </div>
                    <small>{{ number_format($tank->current_liters, 2) }} / {{ number_format($tank->capacity_liters, 2) }} L</small>
                    @if($fill !== null)
                        <div class="progress" role="progressbar" aria-label="{{ $tank->name }} capacity" aria-valuenow="{{ min(100, max(0, $fill)) }}" aria-valuemin="0" aria-valuemax="100">
                            <div class="progress-bar" style="width: {{ min(100, max(0, $fill)) }}%"></div>
                        </div>
                    @endif
                </div>
            </div>
        @empty
            <p class="text-secondary mb-0">No active tanks are configured.</p>
        @endforelse
    </div>
</section>

<section class="card station-dashboard-tanks station-dashboard-deliveries">
    <div class="card-header station-section-heading">
        <h2 class="h5 mb-0">Recent deliveries</h2>
        @can('inventory.view')<a class="btn btn-sm btn-outline-primary" href="{{ route('delivery.index') }}">View deliveries</a>@endcan
    </div>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Recent deliveries">
        <table class="table align-middle">
            <thead><tr><th scope="col">Date and time</th><th scope="col">Fuel grade</th><th scope="col" class="station-number">Invoice quantity</th><th scope="col">Supplier</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @forelse($recentDeliveries as $delivery)
                    <tr>
                        <td class="station-time">{{ $delivery->delivered_at?->timezone(config('app.station_timezone'))->format('M j, Y H:i') ?? '—' }}<small class="d-block text-secondary">{{ $delivery->delivery_no }}</small></td>
                        <td>{{ $delivery->tank?->fuelProduct?->name ?? $delivery->tank?->name ?? 'Tank unavailable' }}</td>
                        <td class="station-number">{{ number_format($delivery->invoice_liters, 2) }} L</td>
                        <td>{{ $delivery->supplier }}</td>
                        <td><span @class(['badge station-dashboard-badge', 'station-status-good' => $delivery->status === 'approved', 'station-status-warning' => $delivery->status === 'rejected', 'text-bg-warning' => $delivery->status === 'pending'])>{{ ucfirst($delivery->status) }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-secondary">No deliveries recorded.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

<div class="station-dashboard-notices">
    <section class="card card-body" aria-labelledby="low-stock-lubricants-heading">
        <h2 class="h5 mb-2" id="low-stock-lubricants-heading">
            Low-stock lubricants <span @class(['badge station-dashboard-badge', $lowStockLubricants->isEmpty() ? 'station-status-good' : 'station-status-warning'])>{{ $lowStockLubricants->count() }}</span>
        </h2>
        <div class="table-responsive" tabindex="0" role="region" aria-labelledby="low-stock-lubricants-heading">
            <table class="table table-sm">
                <thead><tr><th scope="col">Product</th><th scope="col" class="station-number">Stock (packages)</th><th scope="col" class="station-number">Reorder at</th></tr></thead>
                <tbody>
                    @forelse($lowStockLubricants as $product)
                        <tr>
                            <th scope="row">{{ $product->name }} ({{ $product->pack_size }})</th>
                            <td class="station-number">{{ $product->current_stock }}</td>
                            <td class="station-number">{{ $product->low_stock_threshold }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3">No active lubricant items need reordering.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </section>
    <section class="card card-body" aria-labelledby="delivery-variances-heading">
        <h2 class="h5 mb-2" id="delivery-variances-heading">
            Delivery variances awaiting review <span @class(['badge station-dashboard-badge', $deliveryCount ? 'station-status-warning' : 'station-status-good'])>{{ $deliveryCount }}</span>
        </h2>
        <div class="table-responsive" tabindex="0" role="region" aria-labelledby="delivery-variances-heading">
            <table class="table table-sm">
                <thead><tr><th scope="col">Reference</th><th scope="col">Tank</th><th scope="col" class="station-number">Variance (L)</th></tr></thead>
                <tbody>
                    @forelse($deliveries as $delivery)
                        <tr>
                            <th scope="row">{{ $delivery->delivery_no }}</th>
                            <td>{{ $delivery->tank?->name }}</td>
                            <td class="station-number">{{ sprintf('%+.2f', $delivery->variance_liters) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3">No pending delivery variances.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @can('inventory.view')<a class="btn btn-sm btn-outline-primary mt-2 align-self-start" href="{{ route('delivery.index') }}">Review deliveries</a>@endcan
    </section>
</div>

<section class="card station-dashboard-tanks">
    <div class="card-header station-section-heading">
        <h2 class="h5 mb-0">Remaining fuel by tank</h2>
        <div class="station-form-buttons">
            @can('inventory.view')<a class="btn btn-sm btn-outline-primary" href="{{ route('inventory.index') }}">View inventory</a>@endcan
            @can('view-variances')<a class="btn btn-sm btn-warning" href="{{ route('variance.index') }}">Open variances ({{ $openVariances }})</a>@endcan
        </div>
    </div>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Remaining fuel by tank">
        <table class="table align-middle">
            <thead><tr><th scope="col">Tank / grade</th><th class="station-number" scope="col">Expected stock</th><th class="station-number" scope="col">Last physical stock</th><th scope="col">Last dip</th><th scope="col">Status</th></tr></thead>
            <tbody>
                @forelse($tanks as $tank)
                    <tr>
                        <th scope="row">{{ $tank->name }}<small class="d-block fw-normal text-secondary">{{ $tank->code }}</small></th>
                        <td class="station-number">
                            <strong>{{ number_format($tank->current_liters, 2) }} L</strong>
                            @if($tank->capacity_liters > 0)
                                @php($fill = round(100 * $tank->current_liters / $tank->capacity_liters, 1))
                                <div class="station-tank-fill">
                                    <div class="progress station-fill" role="progressbar" aria-label="{{ $tank->code }} expected fill" aria-valuenow="{{ min(100, max(0, $fill)) }}" aria-valuetext="{{ $fill }} percent of capacity" aria-valuemin="0" aria-valuemax="100">
                                        <div class="progress-bar" style="width: {{ min(100, max(0, $fill)) }}%"></div>
                                    </div>
                                    <small class="text-secondary">{{ $fill }}% of {{ number_format($tank->capacity_liters, 2) }} L</small>
                                </div>
                            @endif
                        </td>
                        <td class="station-number">{{ $tank->latestDip ? number_format($tank->latestDip->liters, 2).' L' : 'Unavailable' }}</td>
                        <td class="station-time">{{ $tank->latestDip?->recorded_at?->timezone(config('app.station_timezone'))->format('M j, Y H:i') ?? '—' }}</td>
                        <td><div class="d-flex flex-wrap gap-1">
                            <span @class(['badge station-dashboard-badge', $tank->isLowStock() ? 'station-status-warning' : 'station-status-good'])>{{ $tank->isLowStock() ? 'Low stock' : 'In range' }}</span>
                            @unless($tank->calibration)<span class="badge station-dashboard-badge station-status-warning">Chart needed</span>@endunless
                            @if(isset($tankAlerts[$tank->id]))<span class="badge station-dashboard-badge station-status-warning">Stock variance</span>@endif
                            @if(isset($deliveryAlerts[$tank->id]))<span class="badge station-dashboard-badge station-status-warning">Delivery variance</span>@endif
                        </div></td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="text-secondary p-3">No active tanks are configured.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
