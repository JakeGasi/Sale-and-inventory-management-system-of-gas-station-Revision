@extends('layouts.station')
@section('title', 'Lubricant reconciliation')
@section('station-page-class', 'station-header-static')
@section('content')
@if($activeShift && $activeShift->id !== $shift?->id)
    <p><a href="{{ route('lubricants.index') }}">Return to active shift {{ $activeShift->shift_code }}</a></p>
@endif
@if($shift)
    <p>{{ ucfirst($shift->status) }} shift <strong>{{ $shift->shift_code }}</strong> · {{ $shift->shift_date->format('Y-m-d') }}.
        Record the physical packages counted at the end of this shift.</p>
    @if($products->isEmpty())
        <p>{{ $shift->status === 'closed' ? 'No shift-end balances were saved for this shift.' : 'No active lubricant products.' }}</p>
    @else
        @can('dip.record')
        <form class="card card-body mb-3" action="{{ route('lubricants.count') }}" method="post" aria-labelledby="lubricant-count-heading">
            @csrf
            <input type="hidden" name="shift_id" value="{{ $shift->id }}">
            <h2 id="lubricant-count-heading" class="h5">Shift-end count</h2>
            <div class="station-actions">
                <label>Product
                    <select class="form-select" name="lubricant_product_id" required>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}" @selected((int) old('lubricant_product_id') === $product->id)>{{ $product->name }} · {{ $product->pack_size }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Physical packages
                    <input class="form-control" name="physical" type="number" min="0" max="9999999" step="1" value="{{ old('physical') }}" required>
                </label>
                <label>Explanation or correction reason
                    <input class="form-control" name="notes" maxlength="255" value="{{ old('notes') }}">
                </label>
                <button type="submit" class="btn btn-warning">Save count</button>
            </div>
        </form>
        @endcan

        <h2 id="lubricant-balances-heading" class="h5">Shift inventory balances</h2>
        <div class="table-responsive mb-3" tabindex="0" role="region" aria-labelledby="lubricant-balances-heading">
            <table class="table">
                <thead><tr><th scope="col">Product</th><th scope="col">POS sales (packages)</th><th scope="col">Expected packages</th>
                    <th scope="col">Physical packages</th><th scope="col">Status</th></tr></thead>
                <tbody>
                @foreach($products as $product)
                    @php
                        $balance = $balances[$product->id];
                        $count = $shiftCounts->get($product->id);
                        $stale = $count && ((int) $count->expected !== $balance->expected || (int) $count->pos_quantity !== $balance->pos_quantity);
                    @endphp
                    <tr>
                        <th scope="row">{{ $product->name }} · {{ $product->pack_size }}</th>
                        <td>{{ $balance->pos_quantity }}</td>
                        <td>{{ $balance->expected ?? 'Unavailable' }}</td>
                        <td>{{ $count?->physical ?? '—' }}</td>
                        <td class="station-count-status">
                            @if(!$count || $stale)
                                <span class="badge text-bg-warning">{{ $stale ? 'Recount pending' : 'Pending count' }}</span>
                            @elseif((int) $count->physical !== (int) $balance->expected)
                                <span class="badge text-bg-danger">Mismatch</span>
                            @else
                                Matched
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
@else
    <p>No shift is open.</p>
@endif

@if($closedShifts->isNotEmpty())
    <h2 id="closed-reconciliation-heading" class="h5">Closed shifts for reconciliation</h2>
    <div class="table-responsive mb-3" tabindex="0" role="region" aria-labelledby="closed-reconciliation-heading">
        <table class="table">
            <thead><tr><th scope="col">Shift</th><th scope="col">Date</th><th scope="col">Pending products</th></tr></thead>
            <tbody>
            @foreach($closedShifts as $closedShift)
                <tr>
                    <th scope="row"><a href="{{ route('lubricants.index', ['shift_id' => $closedShift->id, 'reconciliation_shifts_page' => $closedShifts->currentPage()]) }}"
                        @if($shift?->id === $closedShift->id) aria-current="page" @endif>{{ $closedShift->shift_code }}</a></th>
                    <td>{{ $closedShift->shift_date->format('Y-m-d') }}</td>
                    <td>{{ $closedShift->pending_counts }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    {{ $closedShifts->onEachSide(1)->links('station.partials.pagination', ['label' => 'Closed shifts for reconciliation']) }}
@endif

<div class="station-section-heading mb-2">
    <h2 id="lubricant-history-heading" class="h5 mb-0">Count history</h2>
</div>
<div class="table-responsive" tabindex="0" role="region" aria-labelledby="lubricant-history-heading">
    <table class="table">
        <thead>
            <tr>
                <th scope="col">Shift ID</th>
                <th scope="col">Product</th>
                <th scope="col">POS sales (packages)</th>
                <th scope="col">Expected packages</th>
                <th scope="col">Physical packages</th>
                <th scope="col" class="station-count-status">Status</th>
                <th scope="col">Explanation</th>
            </tr>
        </thead>
        <tbody>
            @forelse($counts as $count)
                <tr>
                    <td>{{ $count->shift_id }}</td>
                    <th scope="row">
                        {{ $count->name }}
                        <span class="badge {{ $count->pack_size === '1L' ? 'text-bg-warning' : 'text-bg-light' }}">{{ $count->pack_size }}</span>
                    </th>
                    <td>{{ $count->pos_quantity }}</td>
                    <td>{{ $count->expected }}</td>
                    <td>{{ $count->physical }}</td>
                    <td class="station-count-status">
                        @if($count->shift_end_expected !== null && ((int) $count->shift_end_expected !== (int) $count->expected || (int) $count->shift_end_pos_quantity !== (int) $count->pos_quantity))
                            <span class="badge text-bg-warning">Recount pending</span>
                        @elseif((int) $count->expected !== (int) $count->physical)
                            <span class="badge text-bg-danger">Mismatch</span>
                        @else
                            Matched
                        @endif
                    </td>
                    <td>{{ filled($count->notes) ? $count->notes : '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="7">No closing counts recorded.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
{{ $counts->onEachSide(1)->links('station.partials.pagination', ['label' => 'Lubricant count history']) }}

@endsection
