@extends('layouts.station')
@section('title', 'Fuel Inventory')
@section('content')
@php
    $activeTanks = $tanks->where('is_active', true);
    $totalStock = $activeTanks->sum('current_liters');
    $totalCapacity = $activeTanks->sum('capacity_liters');
@endphp
<div class="station-reference-metrics station-reference-metrics-three">
    <div class="card card-body"><span>Total stock</span><strong class="station-metric">{{ number_format($totalStock, 2) }} L</strong></div>
    <div class="card card-body"><span>Tank utilization</span><strong class="station-metric">{{ $totalCapacity > 0 ? number_format(100 * $totalStock / $totalCapacity, 1).'%' : '—' }}</strong></div>
    <div class="card card-body"><span>Low-stock tanks</span><strong class="station-metric">{{ $activeTanks->filter->isLowStock()->count() }}</strong></div>
</div>
<section class="card station-reference-table mb-3">
    <div class="card-header"><h2 class="h5 mb-0">Tank overview</h2></div>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Tank overview">
        <table class="table align-middle">
            <thead><tr><th scope="col">Tank</th><th scope="col">Fuel grade</th><th scope="col" class="station-number">Current stock</th><th scope="col" class="station-number">Capacity</th><th scope="col">Level</th></tr></thead>
            <tbody>
                @forelse($activeTanks as $tank)
                    @php($fill = $tank->capacity_liters > 0 ? 100 * $tank->current_liters / $tank->capacity_liters : null)
                    <tr>
                        <th scope="row">{{ $tank->code }}</th><td>{{ $tank->name }}</td>
                        <td class="station-number">{{ number_format($tank->current_liters, 2) }} L</td>
                        <td class="station-number">{{ number_format($tank->capacity_liters, 2) }} L</td>
                        <td>
                            @if($fill !== null)
                                <div class="station-reference-level">
                                    <div class="progress" role="progressbar" aria-label="{{ $tank->code }} fill" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ max(0, min(100, $fill)) }}"><div class="progress-bar" style="width: {{ max(0, min(100, $fill)) }}%"></div></div>
                                    <span class="badge text-bg-warning">{{ number_format($fill, 1) }}%</span>
                                </div>
                            @else —
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="station-empty">No active tanks are configured.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<nav class="d-flex flex-wrap gap-2 mb-3" aria-label="Inventory sections">
    <a class="btn btn-outline-primary" href="#inventory-fuel">Fuel Tanks</a>
    <a class="btn btn-outline-primary" href="#inventory-lubricant">Lubricant Products</a>
    @can('price.adjust')<a class="btn btn-outline-primary" href="#station-promotion">Station Promotion</a>@endcan
</nav>
<p class="text-secondary">Confirm the station's fuel-grade roster and tank assignments. The research lists three grades in the company profile and four in the inventory section.</p>
@can('price.adjust')
    @if($grades->isNotEmpty())
        <details class="card card-body mb-3"><summary>Edit fuel grades</summary>
            @foreach($grades as $grade)
                <form class="station-actions py-2" method="post" action="{{ route('inventory.grade', $grade) }}">
                    @csrf
                    <label>Fuel grade <input class="form-control" name="name" value="{{ $grade->name }}" required></label>
                    <label>Fuel type <input class="form-control" name="product_type" value="{{ $grade->product_type }}" required></label>
                    <button class="btn btn-warning">Save across assigned tanks</button>
                </form>
            @endforeach
        </details>
    @endif
@endcan
@foreach(['fuel' => $tanks, 'lubricant' => $products] as $type => $items)
    @php($heading = $type === 'fuel' ? 'Fuel tanks' : 'Lubricant products')
    <div id="inventory-{{ $type }}" class="mt-4 mb-3">
        @can('price.adjust')
            <details class="card card-body">
                <summary class="station-section-heading">
                    <span class="h5 mb-0" role="heading" aria-level="2">{{ $heading }}</span>
                    <span class="btn btn-warning">Add {{ $type === 'fuel' ? 'fuel tank' : 'lubricant product' }}</span>
                </summary>
                @include('station.master-form', ['type' => $type, 'record' => null])
            </details>
        @else
            <h2 class="h5 mb-0">{{ $heading }}</h2>
        @endcan
    </div>
    <div class="station-card-grid align-items-start mb-3">
    @forelse($items as $item)
        <section class="card card-body">
            @php($fuel = $type === 'fuel')
            @php($stock = $fuel ? $item->current_liters : $item->current_stock)
            <h3 class="h6 mb-1">{{ $fuel ? $item->code : $item->sku }} · {{ $item->name }}
                @if($item->is_active && $stock <= $item->low_stock_threshold)<span class="badge text-bg-warning">Low stock</span>@endif
                @unless($item->is_active)<span class="badge text-bg-secondary">Inactive</span>@endunless
            </h3>
            <p class="mb-2"><strong class="station-number">{{ number_format($stock, $fuel ? 2 : 0) }} {{ $fuel ? 'L' : 'packages' }}</strong> · Reorder at {{ number_format($item->low_stock_threshold, $fuel ? 2 : 0) }} · ₱{{ $fuel ? $item->price_per_liter : $item->unit_price }}
                @if($fuel && !$item->calibration) · Conversion unavailable @endif
            </p>
            @can('price.adjust')
                <section class="station-inventory-card-section">
                    <h4 class="h6 mb-0">Edit {{ $fuel ? 'tank and fuel grade' : 'product' }}</h4>
                    @include('station.master-form', ['type' => $type, 'record' => $item])
                </section>
                @if($fuel)
                <details><summary>Validated tank chart</summary>
                    @php($config = json_decode($item->calibration ?? 'null', true))
                    <form class="row g-2 py-2" method="post" action="{{ route('inventory.chart', $item) }}">
                        @csrf
                        <label class="col-md-4">Official chart reference <input class="form-control" name="reference" value="{{ $config['reference'] ?? '' }}" required></label>
                        <label class="col-md-4">Combine readings
                            <select class="form-select" name="method"><option value="">Select station-approved method</option>
                                <option value="median" @selected(($config['method'] ?? '') === 'median')>Median</option>
                                <option value="mean" @selected(($config['method'] ?? '') === 'mean')>Arithmetic mean</option>
                            </select>
                        </label>
                        <label class="col-md-4">Between-chart values
                            <select class="form-select" name="interpolate">
                                <option value="0" @selected(!($config['interpolate'] ?? false))>Use exact points only</option>
                                <option value="1" @selected($config['interpolate'] ?? false)>Linear interpolation, rounded half up to 0.01 L</option>
                            </select>
                        </label>
                        <label class="col-12">Chart points, one mm,liters pair per line
                            <textarea class="form-control" name="points" rows="4" required>{{ $item->charts->sortBy('mm')->map(fn ($point) => $point->mm.','.$point->liters)->implode("\n") }}</textarea>
                            @error('points')<small class="text-danger">{{ $message }}</small>@enderror
                        </label>
                        <label class="col-12"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> The station validated this chart, units, method, and any interpolation or rounding shown.</label>
                        <div><button class="btn btn-warning">Save chart</button></div>
                    </form>
                </details>
                @endif
            @endcan
            @can('inventory.adjust')
                <section class="station-inventory-card-section">
                    <h4 class="h6 mb-0">Record stock movement</h4>
                    <form class="py-2" method="post" action="{{ route('inventory.adjust') }}">
                        @csrf
                        <input type="hidden" name="type" value="{{ $type }}"><input type="hidden" name="item_id" value="{{ $item->id }}">
                        <label>Movement <select class="form-select" name="kind"><option value="adjustment">Adjustment</option>@unless($fuel)<option value="delivery">Receipt</option>@endunless</select></label>
                        <label>Signed change ({{ $fuel ? 'L' : 'packages' }}) <input class="form-control" type="number" name="quantity" step="{{ $fuel ? '.01' : '1' }}" required></label>
                        <label class="col-12">Reason / reference <input class="form-control" name="reason" maxlength="220" required></label>
                        <button class="btn btn-warning">Post movement</button>
                    </form>
                </section>
            @endcan
        </section>
    @empty <p>No items configured.</p> @endforelse
    </div>
@endforeach
@can('price.adjust')
    @include('station.partials.promotion-form')
@endcan
@endsection
