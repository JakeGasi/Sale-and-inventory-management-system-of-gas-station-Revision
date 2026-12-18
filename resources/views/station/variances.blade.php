@extends('layouts.station')
@section('title', 'Variance review')
@section('content')
<div class="table-responsive" tabindex="0" role="region" aria-label="Variance reviews"><table class="table align-middle">
    <thead><tr><th>Type / item</th><th>Shift</th><th class="station-number">Expected</th><th class="station-number">Actual</th><th class="station-number">Signed variance</th><th>Notes</th><th>Review</th></tr></thead>
    <tbody>@forelse($variances as $variance)
        @php
            $unit = match ($variance->variance_type->value) {
                'cash' => '₱',
                'lubricant' => 'packages',
                default => 'L',
            };
            $format = fn ($value, $signed = false) => sprintf($signed ? '%+.*f' : '%.*f', $unit === 'packages' ? 0 : 2, $value).' '.$unit;
            $closing = $unit === '₱' ? $variance->shift : null;
            $closingExplanation = $closing?->notes;
            $reviewNotes = $closingExplanation && str_starts_with((string) $variance->notes, $closingExplanation."\n")
                ? substr($variance->notes, strlen($closingExplanation) + 1) : $variance->notes;
        @endphp
        <tr><td>#{{ $variance->id }} {{ ucfirst(str_replace('_', ' ', $variance->variance_type->value)) }}<br>{{ $variance->tank?->name ?? $variance->product?->name }}</td>
        <td>
            {{ $variance->shift?->shift_code }}
            @if($closing)
                <div class="small">Cashier {{ $closing->opener?->name }}</div>
                @if($closing->closed_at)
                    <div class="small">Closed {{ $closing->closed_at->timezone(config('app.station_timezone'))->format('M j, Y H:i') }}</div>
                @endif
                @if($closing->closer && $closing->closed_by !== $closing->opened_by)
                    <div class="small">Closed by {{ $closing->closer->name }}</div>
                @endif
            @endif
        </td><td class="station-number">{{ $format($variance->expected_value) }}</td><td class="station-number">{{ $format($variance->actual_value) }}</td><td class="station-number">{{ $format($variance->variance_value, true) }}</td>
        <td>
            @if(filled($closingExplanation))
                <div><strong>Closing explanation</strong> <span style="white-space: pre-line">{{ $closingExplanation }}</span></div>
            @endif
            @if($reviewNotes !== $closingExplanation)<div style="white-space: pre-line">{{ $reviewNotes }}</div>@endif
        </td>
        <td>
            @if($variance->status === 'open')
                <div class="station-variance-actions">
                    <span class="btn btn-sm btn-warning station-variance-open">{{ $closing ? 'Pending Review' : 'Open' }}</span>
                    @can('review-variance')
                        <details>
                            <summary class="btn btn-sm btn-outline-primary">{{ $variance->precedingReversal ? 'Submit corrected review' : 'Review variance' }}</summary>
                            <form action="{{ route('variance.review', $variance) }}" method="post" class="d-grid gap-2 mt-2 station-review-form">
                                @csrf
                                <label>Decision <select class="form-select form-select-sm" name="status"><option value="approved">Approve</option><option value="rejected">Reject</option></select></label>
                                <label>Explanation <input class="form-control form-control-sm" name="reason" maxlength="500" required></label>
                                <button class="btn btn-sm btn-warning">Save review</button>
                            </form>
                        </details>
                    @endcan
                </div>
            @else
                <span class="badge text-bg-light">{{ ucfirst($variance->reversal?->action ?? $variance->status) }}</span>
            @endif
            @if($variance->approver)
                <div class="small">{{ ucfirst($variance->status) }} by {{ $variance->approver->name }} {{ $variance->approved_at?->timezone(config('app.station_timezone'))->format('M j, Y H:i') }}</div>
            @endif
            @if($variance->reversal)
                <div class="small">{{ ucfirst($variance->reversal->action) }} by {{ $variance->reversal->actor->name }} {{ $variance->reversal->created_at->timezone(config('app.station_timezone'))->format('M j, Y H:i') }}</div>
                <div class="small">{{ $variance->reversal->reason }}</div>
                <div class="small">Replacement review #{{ $variance->reversal->replacement_id }}</div>
            @endif
            @if($variance->precedingReversal)
                <div class="small">Corrected review for variance #{{ $variance->precedingReversal->variance_id }}</div>
            @endif
            @can('reverse-variance')
                @if($variance->status === 'approved' && ! $variance->reversal)
                    @foreach(['reopened' => 'Reopen', 'voided' => 'Void'] as $action => $label)
                        <details class="mt-2">
                            <summary class="btn btn-sm {{ $action === 'voided' ? 'btn-outline-danger' : 'btn-outline-primary' }}">{{ $label }} approval</summary>
                            <form action="{{ route('variance.reverse', $variance) }}" method="post" class="d-grid gap-2 mt-2 station-review-form">
                                @csrf
                                <input type="hidden" name="action" value="{{ $action }}">
                                <label>Reason <textarea class="form-control form-control-sm" name="reason" maxlength="500" required></textarea></label>
                                @if($action === 'voided')
                                    <label><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> I confirm voiding this approval and opening a replacement review.</label>
                                @endif
                                <button class="btn btn-sm {{ $action === 'voided' ? 'btn-danger' : 'btn-primary' }}">{{ $label }} approval</button>
                            </form>
                        </details>
                    @endforeach
                @endif
            @endcan
        </td></tr>
    @empty <tr><td colspan="7">No variances recorded.</td></tr> @endforelse</tbody>
</table></div>
{{ $variances->onEachSide(1)->links('station.partials.pagination', ['label' => 'Variance reviews']) }}
@endsection
