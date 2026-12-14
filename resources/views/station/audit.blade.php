@extends('layouts.station')
@section('title', 'Audit Logs')
@section('content')
<form class="card card-body mb-3" action="{{ route('audit.index') }}" method="get">
    <div class="station-actions">
        <label>Actor name
            <input class="form-control" name="actor" type="search" maxlength="100" value="{{ $filters['actor'] ?? '' }}">
        </label>
        <label>Action
            <select class="form-select" name="action">
                <option value="">All actions</option>
                @foreach($actions as $action)
                    <option value="{{ $action }}" @selected(($filters['action'] ?? '') === $action)>{{ ucfirst(str_replace('_', ' ', $action)) }}</option>
                @endforeach
            </select>
        </label>
        <label>Record ID
            <input class="form-control" name="record" type="number" min="1" value="{{ $filters['record'] ?? '' }}">
        </label>
        <div class="station-form-buttons">
            <button class="btn btn-warning">Filter</button>
            <a class="btn btn-outline-primary" href="{{ route('audit.index') }}">Clear</a>
        </div>
    </div>
</form>
<div class="table-responsive mb-3" tabindex="0" role="region" aria-label="Audit events">
    <table class="table table-hover align-middle">
        <thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Record</th><th>Changes</th></tr></thead>
        <tbody>@forelse($logs as $log)
            <tr><td class="station-time">{{ $log->created_at->timezone(config('app.station_timezone'))->format('Y-m-d H:i:s') }}</td>
            <td>{{ $log->user?->name ?? 'System' }}</td>
            <td><span class="badge text-bg-light">{{ ucfirst(str_replace('_', ' ', $log->action)) }}</span></td>
            <td>{{ class_basename($log->model_type) }} @if($log->model_id)#{{ $log->model_id }}@endif</td>
            <td><details><summary class="btn btn-sm btn-outline-primary text-nowrap">View changes</summary>
                <div class="station-audit-changes small mt-2">
                    @foreach(['Before' => $log->old_values, 'After' => $log->new_values] as $label => $values)
                        <div class="fw-bold">{{ $label }}</div>
                        <div class="mb-2">
                            @include('station.partials.audit-values', ['values' => $log->displayValues($values)])
                        </div>
                    @endforeach
                </div>
            </details></td></tr>
        @empty <tr><td colspan="5">No audit events match these filters.</td></tr> @endforelse</tbody>
    </table>
</div>
{{ $logs->onEachSide(1)->links('station.partials.pagination', ['label' => 'Audit events']) }}
@endsection
