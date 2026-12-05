@extends('layouts.station')
@section('title', 'Tank readings')
@section('content')
@if(!$shift)<p class="alert alert-warning">No open shift. The calculator can still preview volumes for calibrated tanks.</p>
@else <p>Active shift <strong>{{ $shift->shift_code }}</strong></p> @endif
@can('dip.record')
@if($tanks->isEmpty() || $tanks->contains(fn ($tank) => !$tank->calibration))
    <div class="alert alert-warning">Conversion requires a validated calibration chart. Configure missing charts in Inventory before calculating those tanks.</div>
@endif
<div class="row g-3 mb-4">
<div class="col-lg-8">
<form class="card card-body h-100" action="{{ route('tank.readings.store') }}" method="post">
    @csrf
    <div class="row g-2">
        <label class="col-md-6">Tank
            <select class="form-select" name="fuel_tank_id" required>
            @foreach($tanks as $tank)
                <option value="{{ $tank->id }}" @selected(old('fuel_tank_id') == $tank->id)>{{ $tank->code }} · {{ $tank->name }} {{ $tank->calibration ? '' : '· Conversion unavailable' }}</option>
            @endforeach
            </select>
        </label>
        <label class="col-md-6">Reading stage
            <select class="form-select" name="reading_type">
                <option value="opening" @selected(old('reading_type') === 'opening')>Opening</option>
                <option value="closing" @selected(old('reading_type') === 'closing')>Closing</option>
            </select>
        </label>
        @for($i = 0; $i < 3; $i++)
            <label class="col-md-4">Reading {{ $i + 1 }} (mm)
                <input class="form-control" type="number" name="readings[]" min="0" step="1" value="{{ old('readings.'.$i) }}" required>
                @error('readings.'.$i)<small class="text-danger">{{ $message }}</small>@enderror
            </label>
        @endfor
        @error('readings')<div class="text-danger">{{ $message }}</div>@enderror
        <label class="col-12">Notes or correction reason <textarea class="form-control" name="notes" maxlength="500">{{ old('notes') }}</textarea></label>
    </div>
    <div class="station-form-buttons mt-3">
        <button class="btn btn-warning" @disabled(!$shift)>Save physical reading</button>
        <button class="btn btn-outline-primary" formaction="{{ route('tank.calculate') }}">Calculate volume</button>
    </div>
</form>
</div>
<div class="col-lg-4">
    <section class="card card-body h-100">
        <h2 class="h5">Volume calculation</h2>
        @if($preview = session('tank_preview'))
            <p class="station-panel mb-2">Calculated physical stock<strong class="station-metric">{{ number_format($preview['liters'], 2) }} L</strong></p>
            <p class="mb-0">Method {{ ucfirst($preview['method']) }} · Chart {{ $preview['reference'] }}</p>
        @else
            <p class="station-empty mb-0">Select a calibrated tank and calculate from three dip readings to preview the volume.</p>
        @endif
    </section>
</div>
</div>
@endcan
<h2 class="h5">Measurement history</h2><p class="small text-secondary">Variance equals physical liters minus expected liters.</p>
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
@endsection
