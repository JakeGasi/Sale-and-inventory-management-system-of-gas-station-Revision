@extends('layouts.station')
@section('title', 'Shifts and cash closing')
@section('content')
@can('shift.open')
    <form method="post" action="{{ route('shift.open') }}" class="card card-body mb-3">
        @csrf
        <h2 class="h5">Open today's shift</h2>
        <div class="station-actions">
            <label>Slot <select class="form-select" name="slot"><option value="morning">Morning</option><option value="evening">Evening</option></select></label>
            <label>Opening float (₱) <input class="form-control" name="opening_cash" type="number" min="0" step=".01" required></label>
            <button class="btn btn-warning">Open shift</button>
        </div>
    </form>
@endcan
@forelse($shifts as $shift)
    @php($breakdown = ($payments[$shift->id] ?? collect())->mapWithKeys(fn ($row) => [$row->method->value => $row->total]))
    <section class="card card-body mb-3">
        <div class="d-flex flex-wrap justify-content-between gap-2">
            <h2 class="h5">{{ $shift->status === 'open' ? 'Active shift' : 'Closed shift' }} · {{ $shift->shift_code }}</h2>
            <span class="badge align-self-start {{ $shift->status === 'open' ? 'text-bg-success' : 'text-bg-secondary' }}">{{ ucfirst($shift->status) }}</span>
        </div>
        <p>{{ $shift->shift_date->format('Y-m-d') }} · {{ ucfirst($shift->slot) }}</p>
        @php($expected = $shift->status === 'open' ? $shift->opening_cash + ($breakdown['cash'] ?? 0) + ($movements[$shift->id] ?? 0) : $shift->expected_cash)
        <dl class="station-summary station-panel">
            <div><dt>Opening float</dt><dd class="station-metric">₱{{ number_format($shift->opening_cash, 2) }}</dd></div>
            <div><dt>Expected drawer cash</dt><dd class="station-metric">₱{{ number_format($expected, 2) }}</dd></div>
            <div><dt>Counted cash</dt><dd>{{ $shift->physical_cash === null ? 'Pending' : '₱'.number_format($shift->physical_cash, 2) }}</dd></div>
            <div><dt>Cash variance</dt><dd>{{ $shift->cash_variance === null ? 'Pending' : sprintf('%+.2f', $shift->cash_variance).' ₱' }}</dd></div>
        </dl>
        <p>Cash sales <strong>₱{{ number_format($breakdown['cash'] ?? 0, 2) }}</strong> · Approved cash movements <strong>₱{{ number_format($movements[$shift->id] ?? 0, 2) }}</strong></p>
        <h3 class="h6">Non-cash payments</h3>
        <dl class="station-summary mb-3">
            @foreach(['card'=>'Card','gcash'=>'GCash','maya'=>'Maya','pricelocq'=>'PriceLOCQ'] as $method => $label)
                <div><dt>{{ $label }}</dt><dd>₱{{ number_format($breakdown[$method] ?? 0, 2) }}</dd></div>
            @endforeach
        </dl>
        @if($shift->status === 'open')
            @can('shift.close')
                <form class="station-actions border-top pt-3 mb-3" action="{{ route('shift.close', $shift) }}" method="post">
                    @csrf
                    <h3 class="h6 w-100 mb-0">Close drawer</h3>
                    <label>Counted cash (₱) <input class="form-control" type="number" name="physical_cash" min="0" step=".01" required></label>
                    <label>Variance explanation <input class="form-control" name="notes" maxlength="500"></label>
                    <button class="btn btn-warning align-self-end">Close shift</button>
                </form>
            @endcan
            @can('variance.approve')
                <form class="station-actions border-top pt-3" action="{{ route('shift.movement', $shift) }}" method="post">
                    @csrf
                    <h3 class="h6 w-100 mb-0">Approved cash movement</h3>
                    <label>Cash in (+) / out (−), ₱ <input class="form-control" type="number" name="amount" step=".01" required></label>
                    <label>Approval reason <input class="form-control" name="reason" maxlength="255" required></label>
                    <button class="btn btn-success align-self-end">Record approved movement</button>
                </form>
            @endcan
        @else
            @if($shift->notes)<p>{{ $shift->notes }}</p>@endif
            @foreach($shift->deposits as $deposit)
                <p>Deposit ₱{{ $deposit->amount }} · {{ $deposit->bank_name }} · {{ $deposit->reference_no }} · {{ $deposit->deposited_at->timezone(config('app.station_timezone'))->format('Y-m-d H:i') }}</p>
            @endforeach
            @can('cash.deposit')
                <form class="station-actions" action="{{ route('shift.deposit', $shift) }}" method="post">
                    @csrf
                    <label>Bank <input class="form-control" name="bank_name" required></label>
                    <label>Reference <input class="form-control" name="reference_no" required></label>
                    <label>Amount (₱) <input class="form-control" name="amount" type="number" min=".01" step=".01" required></label>
                    <label>Deposit time <input class="form-control" name="deposited_at" type="datetime-local" required></label>
                    <button class="btn btn-success align-self-end">Record deposit</button>
                </form>
            @endcan
        @endif
    </section>
@empty
    <p>No shifts recorded.</p>
@endforelse
@endsection
