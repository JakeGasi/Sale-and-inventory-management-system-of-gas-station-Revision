@extends('layouts.station')
@section('title', 'Lubricant reconciliation')
@section('station-page-class', 'station-header-static')
@section('content')
@if($shift)
    <p>Active shift <strong>{{ $shift->shift_code }}</strong>. Record the physical count after final POS sales for each product.</p>
    @can('dip.record')
        <form class="card card-body mb-3" action="{{ route('lubricants.count') }}" method="post" aria-labelledby="lubricant-count-heading">
            @csrf
            <input type="hidden" name="shift_id" value="{{ $shift->id }}">
            <h2 id="lubricant-count-heading" class="h5">Shift-end count</h2>
            <div class="station-actions">
                <label>Product
                    <select class="form-select" name="lubricant_product_id" required>
                        @foreach($products as $product)
                            <option value="{{ $product->id }}">{{ $product->name }} · {{ $product->pack_size }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Physical packages
                    <input class="form-control" name="physical" type="number" min="0" max="9999999" step="1" required>
                </label>
                <label>Explanation or correction reason
                    <input class="form-control" name="notes" maxlength="255">
                </label>
                <button type="submit" class="btn btn-warning">Save count</button>
            </div>
        </form>
    @endcan
@else
    <p>No shift is open.</p>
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
                        @if((int) $count->expected !== (int) $count->physical)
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
