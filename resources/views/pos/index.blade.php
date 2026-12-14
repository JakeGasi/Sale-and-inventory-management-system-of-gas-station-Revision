@extends('layouts.station')
@section('title', 'POS Terminal')
@section('content')
@if(!$shift)
    <div class="alert alert-warning">Open a shift to post sales. <a href="{{ route('shift.index') }}">Go to Shifts</a></div>
@else
    <p class="station-pos-shift d-flex flex-wrap align-items-center gap-2"><strong>Shift {{ $shift->shift_code }}</strong><span class="badge text-bg-success">Open</span><a class="ms-auto" href="{{ route('shift.index') }}">View shift</a></p>
@endif
<div class="station-pos-jump station-page-controls no-print d-lg-none mb-3">
    <a class="btn btn-outline-primary w-100 gap-2" href="#pos-current-sale">
        Go to cart and checkout <span class="badge text-bg-light" data-cart-jump-total hidden></span>
    </a>
</div>
<div class="station-pos-layout">
    <div>
        @foreach(['fuel' => $tanks, 'lubricant' => $lubricants] as $type => $products)
            @php($fuel = $type === 'fuel')
            <form class="card card-body mb-3 station-pos-catalog" method="post" action="{{ route('pos.cart') }}" data-pos-catalog>
                @csrf
                <input type="hidden" name="type" value="{{ $type }}">
                <h2 class="h5">{{ $fuel ? 'Select Fuel Product' : 'Lubricants' }}</h2>
                <p class="small text-secondary mb-2" data-cart-add-hint hidden>{{ $fuel ? 'Set the amount below, then select a fuel product to add it.' : 'Select a lubricant to add the package count shown below.' }}</p>
                <label for="{{ $type }}-search" class="form-label" hidden>Search {{ $fuel ? 'by tank or grade' : 'by product or SKU' }}</label>
                <input class="form-control mb-1" id="{{ $type }}-search" type="search" autocomplete="off" data-product-search hidden
                       aria-controls="{{ $type }}-products" aria-describedby="{{ $type }}-matches">
                <small class="text-secondary mb-2" id="{{ $type }}-matches" role="status">{{ $products->count() }} products</small>
                <fieldset class="mb-3">
                    <legend class="form-label mb-2">{{ $fuel ? 'Tank and fuel grade' : 'Product' }}</legend>
                    <div class="station-product-grid" id="{{ $type }}-products">
                    @foreach($products as $product)
                        <label class="station-product" data-product data-name="{{ $product->name }}"
                               data-price="{{ $fuel ? $product->price_per_liter : $product->unit_price }}"
                               data-stock="{{ $fuel ? $product->current_liters : $product->current_stock }}"
                               data-package="{{ $fuel ? '' : $product->pack_size }}">
                            <input class="form-check-input" type="radio" name="item_id" value="{{ $product->id }}"
                                @checked(old('type') === $type && old('item_id') == $product->id) required>
                            <span class="station-product-info">
                                <small>{{ $fuel ? $product->code : $product->sku }}</small>
                                <strong>{{ $product->name }}</strong>
                            @if($fuel)
                                <span class="station-product-price">₱{{ number_format($product->price_per_liter, 4) }}/L</span>
                                <small data-product-stock>{{ number_format($product->current_liters, 2) }} L available</small>
                            @else
                                <span class="station-product-price">₱{{ number_format($product->unit_price, 2) }} / {{ $product->pack_size }}</span>
                                <small data-product-stock>{{ $product->current_stock }} packages available</small>
                            @endif
                            </span>
                        </label>
                    @endforeach
                    </div>
                </fieldset>
                @if(old('type') === $type)
                    @error('item_id')<small class="text-danger">{{ $message }}</small>@enderror
                @endif
                <div class="row g-2 align-items-end">
                    @if($fuel)
                        <fieldset class="col-12 col-sm-6">
                            <legend class="form-label mb-1">Sell by</legend>
                            <div class="pos-basis-options">
                                @foreach(['liters' => 'Liters', 'pesos' => 'Pesos'] as $value => $label)
                                    <label>
                                        <input class="form-check-input" type="radio" name="basis" value="{{ $value }}"
                                               @checked(old('basis', 'liters') === $value) required>
                                        {{ $label }}
                                    </label>
                                @endforeach
                            </div>
                        </fieldset>
                    @endif
                    <label class="{{ $fuel ? 'col-12 col-sm-6' : 'col-12' }}">{{ $fuel ? 'Amount' : 'Packages' }}
                        <input class="form-control" name="amount" type="number" inputmode="{{ $fuel ? 'decimal' : 'numeric' }}" min="{{ $fuel ? '.01' : '1' }}" step="{{ $fuel ? '.01' : '1' }}" value="{{ old('type') === $type ? old('amount') : ($fuel ? '' : '1') }}" required>
                    </label>
                </div>
                @if(old('type') === $type)
                    @error('amount')<small class="text-danger">{{ $message }}</small>@enderror
                @endif
                <button type="submit" class="btn btn-warning mt-3 align-self-start" @disabled($products->isEmpty())>Add {{ $fuel ? 'fuel' : 'lubricant' }}</button>
                <p class="small mt-2 mb-0" data-cart-catalog-message role="status" hidden></p>
            </form>
        @endforeach
    </div>
    <div>
        <section class="card card-body station-pos-receipt" id="pos-current-sale" tabindex="-1">
            <div class="station-section-heading mb-3"><h2 class="h5 mb-0">Transaction Summary</h2><span class="badge text-bg-light" data-cart-count>{{ count($cart) }} line items</span></div>
            <div class="table-responsive" tabindex="0" role="region" aria-label="Cart items">
                <table class="table align-middle">
                    <thead><tr><th>Product</th><th class="station-number">Amount</th><th><span class="visually-hidden">Action</span></th></tr></thead>
                    <tbody data-cart-items>@forelse($cart as $id => $line)
                        <tr><td><strong>{{ $line['description'] }}</strong><small class="d-block text-secondary">{{ number_format($line['qty'], $line['unit'] === 'L' ? 2 : 0) }} {{ $line['unit'] }} × ₱{{ number_format($line['unit_price'], $line['unit'] === 'L' ? 4 : 2) }}</small></td>
                        <td class="station-number">₱{{ number_format($line['line_total'], 2) }}</td>
                        <td><form method="post" action="{{ route('pos.remove') }}">
                            @csrf
                            <input type="hidden" name="line" value="{{ $id }}">
                            <button class="btn btn-sm btn-outline-danger" aria-label="Remove {{ $line['description'] }}">Remove</button>
                        </form></td></tr>
                    @empty <tr><td colspan="3" class="text-center text-secondary">Add fuel or lubricant to start.</td></tr> @endforelse</tbody>
                </table>
            </div>
            <template data-cart-row>
                <tr>
                    <td>
                        <strong data-cart-name></strong>
                        <small class="d-block text-secondary" data-cart-price></small>
                        <label class="d-block mt-2">
                            <span class="visually-hidden" data-cart-quantity-label>Quantity</span>
                            <input class="form-control form-control-sm station-cart-quantity" type="number" data-cart-quantity>
                        </label>
                    </td>
                    <td class="station-number" data-cart-line-total></td>
                    <td><button type="button" class="btn btn-sm btn-outline-danger" data-cart-remove>Remove</button></td>
                </tr>
            </template>
            <template data-cart-empty><tr><td colspan="3" class="text-center text-secondary">Add fuel or lubricant to start.</td></tr></template>
            <p class="small text-danger mt-2 mb-0" data-cart-error role="status" hidden></p>
            <p class="d-flex justify-content-between mt-3 mb-3">Subtotal <strong data-cart-subtotal>₱{{ number_format($subtotal, 2) }}</strong></p>
            <form method="post" action="{{ route('pos.checkout') }}" class="d-grid gap-2" data-checkout
                data-cart-config="{{ \Illuminate\Support\Js::encode([
                    'storageKey' => route('pos.index').':'.auth()->id().':'.hash('sha256', session()->token()),
                    'initial' => $cartInputs,
                    'sessionKey' => $key,
                    'restored' => ['entries' => $restoredCart, 'key' => old('checkout_key'), 'sessionKey' => old('cart_session_key')],
                    'hasShift' => (bool) $shift,
                    'discount' => $promotion->promotion ? $promotion->discount_percent : '0',
                ]) }}"
                @if($errors->hasAny(['amount_tendered', 'reference_no'])) data-payment-error @endif>
                @csrf
                <input type="hidden" name="checkout_key" value="{{ $key }}">
                <input type="hidden" name="cart" disabled>
                <input type="hidden" name="cart_session_key" disabled>
                <input type="hidden" name="quoted_total" disabled>
                <label>Payment method
                    <select class="form-select" name="payment_method">
                        @foreach(\App\Enums\PaymentMethod::cases() as $method)
                            <option value="{{ $method->value }}" @selected(old('payment_method') === $method->value)>{{ $method->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="d-grid gap-2" data-payment-fields>
                <label>Cash tendered (₱)
                    <input @class(['form-control', 'is-invalid' => $errors->has('amount_tendered')]) name="amount_tendered" type="number" inputmode="decimal" min="0" step=".01" value="{{ old('amount_tendered') }}">
                    @error('amount_tendered')<small class="text-danger">{{ $message }}</small>@enderror
                </label>
                <label>Payment reference (optional) <input @class(['form-control', 'is-invalid' => $errors->has('reference_no')]) name="reference_no" maxlength="80" value="{{ old('reference_no') }}">
                    @error('reference_no')<small class="text-danger">{{ $message }}</small>@enderror
                </label>
                </div>
                @if($promotion->promotion)
                    <label><input class="form-check-input" type="checkbox" name="promotion" value="1" @checked(old('promotion'))> Apply {{ $promotion->promotion }} ({{ $promotion->discount_percent }}%)</label>
                @endif
                <div class="station-pos-checkout station-panel mt-2">
                <p class="mb-0">Amount due <output class="station-metric station-amount-due" data-payable data-regular="₱{{ number_format($subtotal, 2) }}" data-discounted="₱{{ number_format($promotionalTotal, 2) }}">₱{{ number_format(old('promotion') ? $promotionalTotal : $subtotal, 2) }}</output></p>
                <button class="btn btn-warning btn-lg" data-payment-confirm
                    data-payment-tone="{{ match(old('payment_method', 'cash')) { 'cash' => 'cash', 'gcash', 'maya', 'pricelocq' => 'wallet', default => 'card' } }}"
                    @disabled(!$cart || !$shift)>Post sale and open receipt</button>
                <button type="button" class="btn btn-warning btn-lg" data-payment-open @disabled(!$cart || !$shift) hidden>Continue to payment</button>
                </div>
                <dialog class="station-payment-dialog" aria-labelledby="station-payment-title">
                    <div class="station-payment-head">
                        <h2 id="station-payment-title" class="h5 mb-0" data-payment-title>Payment</h2>
                        <button type="button" class="btn-close" data-payment-close aria-label="Close payment"></button>
                    </div>
                    <div class="station-payment-body">
                        <div class="station-panel mb-3">Amount due <output class="station-metric station-amount-due" data-payment-total></output></div>
                        <div data-payment-inputs></div>
                        <div class="station-form-buttons justify-content-end mt-4" data-payment-actions>
                            <button type="button" class="btn btn-outline-danger" data-payment-cancel>Cancel</button>
                        </div>
                    </div>
                </dialog>
            </form>
        </section>
    </div>
</div>
@endsection
