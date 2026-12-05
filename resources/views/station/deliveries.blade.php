@extends('layouts.station')
@section('title', 'Deliveries')
@section('content')
<section class="card card-body mb-3">
    <div class="station-section-heading mb-2">
        <h2 class="h5 mb-0">Latest delivery</h2>
        @if($latestDelivery)<span @class(['badge', 'station-status-good' => $latestDelivery->status === 'approved', 'station-status-warning' => $latestDelivery->status === 'rejected', 'text-bg-warning' => $latestDelivery->status === 'pending'])>{{ ucfirst($latestDelivery->status) }}</span>@endif
    </div>
    @if($latestDelivery)
        <dl class="station-summary station-panel mb-0">
            <div><dt>Reference</dt><dd>{{ $latestDelivery->delivery_no }}</dd></div>
            <div><dt>Supplier</dt><dd>{{ $latestDelivery->supplier }}</dd></div>
            <div><dt>Fuel grade</dt><dd>{{ $latestDelivery->tank?->name ?? 'Unavailable' }}</dd></div>
            <div><dt>Declared quantity</dt><dd>{{ $latestDelivery->invoice_liters === null ? '—' : number_format($latestDelivery->invoice_liters, 2).' L' }}</dd></div>
            <div><dt>Actual received</dt><dd>{{ $latestDelivery->receivedLiters() === null ? '—' : number_format($latestDelivery->receivedLiters(), 2).' L' }}</dd></div>
            <div><dt>Delivered</dt><dd>{{ $latestDelivery->delivered_at?->timezone(config('app.station_timezone'))->format('M j, Y H:i') ?? '—' }}</dd></div>
        </dl>
    @else
        <p class="text-secondary mb-0">No deliveries recorded.</p>
    @endif
</section>
@can('delivery.record')
<details class="card card-body mb-3" @if(old('delivery_no') !== null || $errors->has('delivery_no')) open @endif>
<summary class="station-section-heading"><span class="h5 mb-0">Delivery entry</span><span class="btn btn-sm btn-warning">New delivery</span></summary>
<form class="mt-3" action="{{ route('delivery.store') }}" method="post" data-delivery-entry>
    @csrf
    @php
        $chartMissing = fn ($tank) => ! json_decode($tank->calibration ?? 'null', true);
        $missingCharts = $tanks->contains($chartMissing);
    @endphp
    <div class="row g-3">
        <section class="col-lg-6 d-flex flex-column gap-2">
            <h2 class="h5 mb-0">Delivery details</h2>
            <div class="row g-2">
                <label class="col-sm-6">Tank
                    <select class="form-select" name="fuel_tank_id" @if($missingCharts) aria-describedby="delivery-chart-note" @endif required>
                        @forelse($tanks as $tank)<option value="{{ $tank->id }}" @selected(old('fuel_tank_id') == $tank->id)>{{ $tank->code }} · {{ $tank->name }}{{ $chartMissing($tank) ? ' · No validated chart' : '' }}</option>
                        @empty<option value="">No active tanks</option>@endforelse
                    </select>
                </label>
                <label class="col-sm-6">Supplier <input class="form-control" name="supplier" value="{{ old('supplier') }}" required></label>
                <label class="col-sm-6">Delivery reference <input class="form-control" name="delivery_no" maxlength="30" value="{{ old('delivery_no') }}" required></label>
                <label class="col-sm-6">Delivery time <input class="form-control" name="delivered_at" type="datetime-local" value="{{ old('delivered_at') }}" required></label>
                <label class="col-sm-6">Declared liters <input class="form-control" name="invoice_liters" type="number" min=".01" step=".01" value="{{ old('invoice_liters') }}" required></label>
                <div class="col-sm-6">
                    <label class="w-100">Actual received liters <input class="form-control" name="received_liters" type="number" min=".01" max="9999999999.99" step=".01" value="{{ old('received_liters') }}" required></label>
                    <label class="small d-block mt-1" data-delivery-match-toggle hidden>
                        <input class="form-check-input me-1" type="checkbox" autocomplete="off"> Actual received matches declared
                    </label>
                </div>
            </div>
            @if($missingCharts)
                <p id="delivery-chart-note" class="small text-secondary mb-0">Some tanks have no validated chart configured. Inventory still uses actual received delivery liters and completed POS sales.</p>
            @endif
        </section>
        <section class="col-lg-6 d-flex flex-column gap-2">
            <h2 class="h5 mb-0">Optional dip readings</h2>
            <p class="small text-secondary mb-0">Record these readings in millimeters for reference. Stock is posted using the actual received liters.</p>
            @foreach(['pre' => 'Before unloading', 'post' => 'After unloading'] as $key => $legend)
                <fieldset class="station-panel mb-0">
                    <legend class="h6">{{ $legend }}</legend>
                    <div class="row g-2">@for($i = 0; $i < 3; $i++)
                        <label class="col-sm-4">Dip {{ $i + 1 }} (mm)
                            <input class="form-control" name="{{ $key }}[]" type="number" min="0" max="100000" step="1" value="{{ old($key.'.'.$i) }}">
                        </label>
                    @endfor</div>
                </fieldset>
            @endforeach
        </section>
    </div>
    <button class="btn btn-warning mt-3 align-self-start" @disabled($tanks->isEmpty())>Record for review</button>
</form>
</details>
@endcan
<section class="card station-reference-table">
<div class="card-header"><h2 class="h5 mb-0">Delivery records</h2></div>
<div class="table-responsive" tabindex="0" role="region" aria-label="Fuel delivery records">
<table class="table align-middle">
    <thead><tr><th>Reference / delivery time</th><th>Supplier / tank</th><th class="station-number">Declared (L)</th><th>Unloading record</th><th class="station-number">Actual received (L)</th><th class="station-number">Variance (L)</th><th class="station-number">Posted (L)</th><th>Review</th></tr></thead>
    <tbody>@forelse($deliveries as $delivery)
        @php
            $received = $delivery->receivedLiters();
            $variance = $received !== null && $delivery->invoice_liters !== null
                ? (string) \Brick\Math\BigDecimal::of($received)->minus($delivery->invoice_liters)
                : $delivery->variance_liters;
            $before = array_filter($delivery->measurement_details['pre']['readings'] ?? [$delivery->pre_dip_mm], fn ($reading) => $reading !== null);
            $after = array_filter($delivery->measurement_details['post']['readings'] ?? [$delivery->post_dip_mm], fn ($reading) => $reading !== null);
            $hasHistoricalConversion = $delivery->pre_liters !== null || $delivery->post_liters !== null;
        @endphp
        <tr>
            <td>{{ $delivery->delivery_no }}<br><span class="station-time">{{ $delivery->delivered_at?->timezone(config('app.station_timezone'))->format('Y-m-d H:i') }}</span></td>
            <td>{{ $delivery->supplier }}<br>{{ $delivery->tank?->code }}</td>
            <td class="station-number">{{ $delivery->invoice_liters === null ? '—' : number_format($delivery->invoice_liters, 2) }}</td>
            <td class="small">
                @if($before !== [])<div>Before · {{ implode(', ', $before) }} mm</div>@endif
                @if($after !== [])<div>After · {{ implode(', ', $after) }} mm</div>@endif
                @if($hasHistoricalConversion)
                    <div class="text-secondary">Historical pre / post · {{ $delivery->pre_liters ?? '—' }} / {{ $delivery->post_liters ?? '—' }} L</div>
                @endif
                @if($delivery->computed_liters !== null)<div class="text-secondary">Historical quantity · {{ number_format($delivery->computed_liters, 2) }} L</div>@endif
                @if($before === [] && $after === [] && ! $hasHistoricalConversion && $delivery->computed_liters === null) — @endif
            </td>
            <td class="station-number">{{ $received === null ? '—' : number_format($received, 2) }}</td>
            <td class="station-number">
                {{ $variance === null ? '—' : sprintf('%+.2f', $variance) }}
                @if($received === null && $variance !== null)<small class="d-block text-secondary">Historical</small>@endif
            </td>
            <td class="station-number">{{ $delivery->posted_liters === null ? '—' : number_format($delivery->posted_liters, 2) }} {{ $delivery->posting_basis ? ucfirst($delivery->posting_basis) : '' }}</td>
            <td><span class="badge {{ $delivery->status === 'pending' ? 'text-bg-warning' : 'text-bg-light' }}">{{ ucfirst($delivery->status) }}</span>
                @if($delivery->notes)<br>{{ $delivery->notes }}@endif
                @can('delivery.approve')
                    @if($delivery->status === 'pending')
                    <details class="mt-2">
                        <summary class="btn btn-sm btn-outline-primary text-nowrap">Review delivery</summary>
                        <form action="{{ route('delivery.post', $delivery) }}" method="post" class="d-grid gap-2 mt-2 station-review-form">
                            @csrf
                            <label>Decision <select class="form-select form-select-sm" name="basis" required>
                                <option value="">Select decision</option>
                                <option value="received">Post actual received liters</option>
                                <option value="reject">Reject delivery</option>
                            </select></label>
                            @if($received === null)
                                <label>Actual received liters to approve
                                    <input class="form-control form-control-sm" name="received_liters" type="number" min=".01" max="9999999999.99" step=".01">
                                </label>
                            @endif
                            <label>Decision reason <input class="form-control form-control-sm" name="notes" required></label>
                            <button class="btn btn-sm btn-warning justify-self-start">Save decision</button>
                        </form>
                    </details>
                    @endif
                @endcan
            </td>
        </tr>
    @empty<tr><td class="station-empty" colspan="8">No deliveries recorded.</td></tr>@endforelse</tbody>
</table></div>
</section>
{{ $deliveries->links('pagination::bootstrap-5') }}
@endsection
