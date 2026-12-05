@extends('layouts.station')
@section('title', 'Transaction receipt')
@section('content')
<div class="station-receipt-layout">
<section class="card card-body">
    <h2 class="h5">SeaOil Station · {{ $sale->receipt_no }}</h2>
    <p class="text-secondary">{{ config('app.station_address') }}</p>
    <p>{{ $sale->created_at->timezone(config('app.station_timezone'))->format('Y-m-d H:i') }}<br>Cashier {{ $sale->cashier?->name }}</p>
    @if($sale->status === 'void')<p class="alert alert-danger">Voided · {{ $sale->void_reason }}</p>@endif
    <div class="table-responsive" tabindex="0" role="region" aria-label="Receipt items"><table class="table">
        <thead><tr><th>Item</th><th class="station-number">Quantity</th><th class="station-number">Unit price (₱)</th><th class="station-number">Amount (₱)</th></tr></thead>
        <tbody>@foreach($sale->items as $item)
            <tr><td>{{ $item->description }}</td><td class="station-number">{{ number_format($item->qty, $item->unit === 'L' ? 2 : 0) }} {{ $item->unit }}</td><td class="station-number">{{ number_format($item->unit_price, $item->unit === 'L' ? 4 : 2) }}</td><td class="station-number">{{ number_format($item->line_total, 2) }}</td></tr>
        @endforeach</tbody>
    </table></div>
</section>
<section class="card card-body station-receipt-summary">
    <h2 class="h5">Payment summary</h2>
    <p class="mb-1">Subtotal ₱{{ $sale->subtotal }}</p>
    @if($sale->discount_total > 0)<p class="mb-1">Discount ₱{{ $sale->discount_total }} · {{ $sale->notes }}</p>@endif
    <p class="fw-bold">Total ₱{{ $sale->total }}</p>
    @foreach($sale->payments as $payment)
        <p class="mb-1"><span class="badge station-payment-badge" data-payment-tone="{{ $payment->method->value === 'cash' ? 'cash' : ($payment->method->value === 'card' ? 'card' : 'wallet') }}">{{ $payment->method->label() }}</span> ₱{{ $payment->amount }}
            @if($payment->method->value === 'cash') · Tendered ₱{{ $payment->tendered }} · Change ₱{{ $payment->change_amount }} @endif
            @if($payment->reference_no) · Reference {{ $payment->reference_no }} @endif
        </p>
    @endforeach
    <div class="no-print mt-3 station-form-buttons"
         data-pos-draft-key="{{ route('pos.index').':'.$sale->cashier_id.':'.hash('sha256', session()->token()) }}"
         data-pos-completed-checkout="{{ $sale->checkout_key }}">
        <button type="button" class="btn btn-warning" onclick="window.print()">Print receipt</button>
        @can('pos.use')<a class="btn btn-outline-primary" href="{{ route('pos.index') }}">Return to POS</a>@endcan
    </div>
    @can('pos.void')
        @if($sale->checkout_key && $sale->status === 'completed' && $sale->shift?->status === 'open')
        <details class="no-print mt-3" @if($errors->hasAny(['reason', 'confirmed'])) open @endif>
            <summary class="btn btn-outline-danger">Void sale</summary>
            <form class="d-grid gap-2 mt-2" action="{{ route('pos.void', $sale) }}" method="post">
                @csrf
                <label>Void reason <input class="form-control" name="reason" maxlength="500" value="{{ old('reason') }}" required></label>
                <label><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> Confirm voiding this sale and restoring its stock.</label>
                <div><button class="btn btn-danger">Confirm void</button></div>
            </form>
        </details>
        @endif
    @endcan
</section>
</div>
@endsection
