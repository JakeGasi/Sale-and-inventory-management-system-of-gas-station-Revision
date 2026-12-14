@extends('layouts.station')
@section('title', 'Fuel Inventory')
@section('content')
@php
    $totalStock = $activeTanks->sum('current_liters');
    $totalCapacity = $activeTanks->sum('capacity_liters');
    $canManageItems = auth()->user()->canAny(['price.adjust', 'inventory.adjust']);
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
            <thead><tr><th scope="col">Tank</th><th scope="col">Fuel grade</th><th scope="col" class="station-number">Current stock</th><th scope="col" class="station-number">Capacity</th><th scope="col">Level</th><th scope="col">Chart status</th></tr></thead>
            <tbody>
                @forelse($activeTanks as $tank)
                    @php
                        $fill = $tank->capacity_liters > 0 ? 100 * $tank->current_liters / $tank->capacity_liters : null;
                    @endphp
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
                        <td>@include('station.partials.tank-chart-status', ['chart' => $tank->chartProfile(), 'capacity' => $tank->capacity_liters])</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="station-empty">No active tanks are configured.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
<nav class="d-flex flex-wrap gap-2 mb-3 station-page-controls station-inventory-links" aria-label="Inventory sections">
    <a class="btn btn-outline-primary" href="#inventory-fuel">Fuel Tanks</a>
    <a class="btn btn-outline-primary" href="#inventory-lubricant">Lubricant Products</a>
    @can('price.adjust')
        <a class="btn btn-outline-primary" href="#station-promotion">Station Promotion</a>
        <a class="btn btn-outline-primary" href="#inventory-grades">Edit Fuel Grades</a>
    @endcan
</nav>
<p class="text-secondary">Confirm the station's fuel-grade roster and tank assignments. The research lists three grades in the company profile and four in the inventory section.</p>
@foreach(['fuel' => $tanks, 'lubricant' => $products] as $type => $items)
    @php
        $fuel = $type === 'fuel';
        $heading = $fuel ? 'Fuel tanks' : 'Lubricant products';
    @endphp
    <div id="inventory-{{ $type }}" class="mt-4 mb-3">
        @can('price.adjust')
            <details class="card card-body">
                <summary class="station-section-heading">
                    <span id="inventory-{{ $type }}-heading" class="h5 mb-0" role="heading" aria-level="2">{{ $heading }}</span>
                    <span class="btn btn-warning">Add {{ $fuel ? 'fuel tank' : 'lubricant product' }}</span>
                </summary>
                @include('station.master-form', ['type' => $type, 'record' => null])
            </details>
        @else
            <h2 id="inventory-{{ $type }}-heading" class="h5 mb-0">{{ $heading }}</h2>
        @endcan
    </div>
    <div class="table-responsive station-record-table mb-3" tabindex="0" role="region" aria-labelledby="inventory-{{ $type }}-heading">
        <table class="table align-middle">
            <thead>
                <tr>
                    <th scope="col">{{ $fuel ? 'Tank code' : 'SKU' }}</th>
                    <th scope="col">{{ $fuel ? 'Fuel grade' : 'Product' }}</th>
                    <th scope="col" class="station-number">Current stock ({{ $fuel ? 'L' : 'packages' }})</th>
                    <th scope="col" class="station-number">Reorder level ({{ $fuel ? 'L' : 'packages' }})</th>
                    <th scope="col" class="station-number">Price ({{ $fuel ? '₱/L' : '₱/package' }})</th>
                    <th scope="col">Status</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $item)
                    @php
                        $stock = $fuel ? $item->current_liters : $item->current_stock;
                        $code = $fuel ? $item->code : $item->sku;
                        $chart = $fuel ? $item->chartProfile() : null;
                        $detailsId = 'inventory-'.$type.'-details-'.$item->id;
                    @endphp
                    <tr>
                        <th scope="row">
                            <span class="d-block text-nowrap">{{ $code }}</span>
                            @if($canManageItems)
                                <button type="button" class="btn btn-sm btn-outline-primary mt-1" data-record-details hidden
                                        aria-label="Manage {{ $code }}" aria-controls="{{ $detailsId }}"
                                        aria-expanded="{{ old('_record_details') === $detailsId ? 'true' : 'false' }}">Manage</button>
                            @endif
                        </th>
                        <td>{{ $item->name }}</td>
                        <td class="station-number">{{ number_format($stock, $fuel ? 2 : 0) }}</td>
                        <td class="station-number">{{ number_format($item->low_stock_threshold, $fuel ? 2 : 0) }}</td>
                        <td class="station-number">{{ $fuel ? $item->price_per_liter : $item->unit_price }}</td>
                        <td>
                            @if(!$item->is_active)
                                <span class="badge text-bg-secondary">Inactive</span>
                            @elseif($stock <= $item->low_stock_threshold)
                                <span class="badge text-bg-warning">Low stock</span>
                            @else
                                Active
                            @endif
                            @if($fuel && !$chart['ready'])
                                <small class="d-block text-secondary">{{ $chart['min_mm'] === null ? 'Needs a chart' : 'Needs chart confirmation' }}</small>
                            @elseif($fuel && $chart['capacity_warning'])
                                <small class="d-block text-danger">Check chart coverage</small>
                            @endif
                        </td>
                    </tr>
                    @if($canManageItems)
                        <tr id="{{ $detailsId }}" class="station-record-panel">
                            <td colspan="6">@include('station.partials.inventory-actions')</td>
                        </tr>
                    @endif
                @empty
                    <tr><td class="station-empty" colspan="6">No items configured.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $items->onEachSide(1)->links('station.partials.pagination', ['label' => $heading]) }}
@endforeach
@can('price.adjust')
    @include('station.partials.promotion-form')
    <details id="inventory-grades" class="card card-body mt-3" @if(old('_grade_id')) open @endif>
        <summary class="h5 mb-0">Edit Fuel Grades</summary>
        <div class="table-responsive mt-2" tabindex="0" role="region" aria-label="Fuel grades">
            <table class="table align-middle">
                <thead><tr><th scope="col">Fuel grade</th><th scope="col">Fuel type</th><th scope="col">Actions</th></tr></thead>
                <tbody>
                    @forelse($grades as $grade)
                        @php
                            $formId = 'inventory-grade-'.$grade->id;
                            $editingGrade = old('_grade_id') == $grade->id;
                        @endphp
                        <tr>
                            <td><input class="form-control" name="name" form="{{ $formId }}" value="{{ $editingGrade && is_string(old('name')) ? old('name') : $grade->name }}" aria-label="Fuel grade for {{ $grade->name }}" required></td>
                            <td><input class="form-control" name="product_type" form="{{ $formId }}" value="{{ $editingGrade && is_string(old('product_type')) ? old('product_type') : $grade->product_type }}" aria-label="Fuel type for {{ $grade->name }}" required></td>
                            <td>
                                <form id="{{ $formId }}" method="post" action="{{ route('inventory.grade', $grade) }}">
                                    @csrf
                                    <input type="hidden" name="_grade_id" value="{{ $grade->id }}">
                                    <button class="btn btn-warning">Save across assigned tanks</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="station-empty">No fuel grades are configured.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </details>
@endcan
@endsection
