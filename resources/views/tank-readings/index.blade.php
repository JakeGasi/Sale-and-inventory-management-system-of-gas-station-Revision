@extends('layouts.station', ['inlineErrorKeys' => ['readings', 'readings.0', 'readings.1', 'readings.2']])
@section('title', 'Tank readings')
@section('station-page-class', 'station-header-static')
@section('content')
@if(!$shift)<p class="small text-secondary">Open a shift to save a physical reading.</p>
@else <p>Active shift <strong>{{ $shift->shift_code }}</strong></p> @endif
@can('dip.record')
@php
    $readyTanks = $tanks->filter(fn ($tank) => $chartProfiles[$tank->id]['ready']);
    $selectedTank = $readyTanks->firstWhere('id', old('fuel_tank_id')) ?? $readyTanks->first();
    $canCalculate = $selectedTank !== null;
    $selectedChart = $canCalculate ? $chartProfiles[$selectedTank->id] : null;
    $preview = session('tank_preview');
@endphp
<div class="row g-3 mb-4 align-items-start">
<div class="col-lg-8">
<form class="card card-body" action="{{ route('tank.calculate') }}" method="post" data-tank-readings>
    @csrf
    <div class="row g-2">
        <label class="col-md-6">Tank
            <select class="form-select" name="fuel_tank_id" required @disabled(!$canCalculate)>
                @unless($canCalculate)<option value="">No tank available for calculation</option>@endunless
                @foreach($tanks as $tank)
                    @php($chart = $chartProfiles[$tank->id])
                    <option value="{{ $tank->id }}" data-method="{{ $chart['method'] }}" data-interpolate="{{ (int) $chart['interpolate'] }}"
                            data-chart-reference="{{ $chart['reference'] }}" @selected($selectedTank?->is($tank)) @disabled(!$chart['ready'])
                        >{{ $tank->code }} · {{ $tank->name }}{{ $chart['ready'] ? '' : ' · Needs a validated chart' }}</option>
                @endforeach
            </select>
        </label>
        <label class="col-md-6">Reading stage
            <select class="form-select" name="reading_type">
                <option value="opening" @selected(old('reading_type') === 'opening')>Opening</option>
                <option value="closing" @selected(old('reading_type') === 'closing')>Closing</option>
            </select>
        </label>
        <p id="tank-dip-help" class="col-12 small text-secondary mb-0">Enter three physical dip depths in whole millimeters. The system combines them using the method configured for the selected tank before converting the depth to liters.</p>
        @for($i = 0; $i < 3; $i++)
            <label class="col-md-4">Physical dip {{ $i + 1 }} (mm)
                <input class="form-control" type="number" name="readings[]" min="0" max="100000" step="1"
                       value="{{ old('readings.'.$i) }}" aria-describedby="tank-dip-help" data-tank-dip required>
                @error('readings.'.$i)<small class="text-danger">{{ $message }}</small>@enderror
            </label>
        @endfor
        @if(!isset($preview['error']))
            @error('readings')<div class="text-danger">{{ $message }}</div>@enderror
        @endif
        <label class="col-12">Notes or correction reason <textarea class="form-control" name="notes" maxlength="500">{{ old('notes') }}</textarea></label>
    </div>
    <div class="station-form-buttons mt-3">
        <button class="btn btn-outline-primary" type="submit" @disabled(!$canCalculate)>Calculate volume</button>
        <button class="btn btn-warning" type="submit" formaction="{{ route('tank.readings.store') }}" @disabled(!$shift || !$canCalculate)>Save physical reading</button>
    </div>
</form>
</div>
<div class="col-lg-4">
    <section id="tank-volume-calculation" class="card card-body" aria-labelledby="tank-volume-heading" data-tank-preview>
        <h2 id="tank-volume-heading" class="h5">Volume calculation</h2>
        @if($canCalculate)
            <div class="station-panel mb-2">
                <label for="tank-combined-dip">Combined dip before conversion</label>
                <output id="tank-combined-dip" class="station-metric" aria-live="polite" data-tank-combined>
                    {{ isset($preview['combined_mm']) ? \App\Services\TankCalculator::formatCombinedMm($preview['combined_mm']).' mm' : '—' }}
                </output>
            </div>
            <dl class="station-summary mb-2">
                <div><dt>Combination method</dt><dd data-tank-method>{{ $selectedChart['method'] === 'mean' ? 'Arithmetic mean' : 'Median' }}</dd></div>
                <div><dt>Saved chart</dt><dd data-tank-reference>{{ $selectedChart['reference'] }}</dd></div>
            </dl>
            <p class="small mb-2" data-tank-exact @if($selectedChart['interpolate']) hidden @endif>
                <strong>Exact points only.</strong> The combined dip must match a depth listed on the saved chart.
            </p>
            <p class="small mb-2" data-tank-interpolation @unless($selectedChart['interpolate']) hidden @endunless>
                <strong>Linear interpolation.</strong> Between-point conversion is allowed within the chart range only when the chart has been validated for the selected method and interpolation.
            </p>
        @elseif(!$preview)
            <p class="text-secondary mb-0">{{ $tanks->isEmpty() ? 'No active tanks are configured.' : 'Conversion requires a validated calibration chart for an active tank.' }}</p>
        @endif
        <div data-tank-conversion-result>
            @if(isset($preview['error']))
                <p class="alert alert-warning mb-0" role="status">{{ $preview['error'] }}</p>
            @elseif(isset($preview['liters']))
                <p class="mb-0">Preview volume <strong>{{ number_format($preview['liters'], 2) }} L</strong></p>
            @endif
        </div>
    </section>
</div>
</div>
@endcan
<section class="card station-reference-table mb-3">
    <div class="card-header"><h2 id="tank-chart-status-heading" class="h5 mb-0">Tank chart status</h2></div>
    <div class="table-responsive" tabindex="0" role="region" aria-labelledby="tank-chart-status-heading">
        <table class="table align-middle">
            <thead><tr><th scope="col">Tank</th><th scope="col">Saved chart</th></tr></thead>
            <tbody>
                @forelse($tanks as $tank)
                    <tr>
                        <th scope="row">{{ $tank->code }} · {{ $tank->name }}</th>
                        <td>@include('station.partials.tank-chart-status', ['chart' => $chartProfiles[$tank->id], 'capacity' => $tank->capacity_liters])</td>
                    </tr>
                @empty
                    <tr><td class="station-empty" colspan="2">No active tanks are configured.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>
@include('tank-readings.demonstration')
<div class="station-section-heading mb-2">
    <h2 class="h5 mb-0">Measurement history</h2>
</div>
<p class="small text-secondary">Variance equals physical liters minus expected liters.</p>
<div class="table-responsive" tabindex="0" role="region" aria-label="Tank measurement history"><table class="table table-striped">
    <thead><tr><th>Time</th><th>Tank</th><th>Stage</th><th class="station-number">Dips (mm)</th><th>Method and chart</th><th class="station-number">Expected (L)</th><th class="station-number">Physical (L)</th><th class="station-number">Variance (L)</th><th>Recorded by</th></tr></thead>
    <tbody>@forelse($history as $reading)
        @php($details = json_decode($reading->measurement_details ?? 'null', true))
        <tr><td class="station-time">{{ $reading->recorded_at->timezone(config('app.station_timezone'))->format('Y-m-d H:i') }}</td><td>{{ $reading->tank?->code }}</td>
            <td>{{ ucfirst($reading->reading_type) }}</td><td class="station-number">{{ $details ? implode(', ', $details['readings']) : $reading->dip_mm }}</td>
            <td>{{ $details ? ucfirst($details['method']).' · '.$details['reference'].($details['interpolate'] ? ' · interpolation allowed' : ' · exact points') : 'Legacy' }}</td>
            <td class="station-number">{{ isset($details['expected_liters']) ? number_format($details['expected_liters'], 2) : '—' }}</td><td class="station-number">{{ number_format($reading->liters, 2) }}</td>
            <td class="station-number">{{ $details ? sprintf('%+.2f', $details['variance_liters']) : '—' }}</td><td>{{ $reading->recordedBy?->name }}</td></tr>
    @empty<tr><td colspan="9">No tank readings recorded.</td></tr>@endforelse</tbody>
</table></div>
{{ $history->onEachSide(1)->links('station.partials.pagination', ['label' => 'Tank measurement history']) }}
@endsection
