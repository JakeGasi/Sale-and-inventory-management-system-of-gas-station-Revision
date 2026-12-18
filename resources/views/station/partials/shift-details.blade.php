<div class="station-record-details station-shift-details">
    <header class="station-section-heading station-shift-header">
        <div>
            <h3 class="h6 mb-0">{{ $shift->shift_code }}</h3>
            <p class="small mb-0">{{ $shift->opener?->name }} · {{ $shift->shift_date->format('Y-m-d') }} · {{ ucfirst($shift->slot) }}</p>
        </div>
        <span class="badge {{ $badgeClass }}">{{ ucfirst($shift->status) }}</span>
    </header>
    <dl class="station-summary mb-3">
        <div><dt>Opening float</dt><dd>₱{{ number_format($shift->opening_cash, 2) }}</dd></div>
        <div><dt>Total cash sales</dt><dd>₱{{ number_format($breakdown['cash'] ?? 0, 2) }}</dd></div>
        <div><dt>Total non-cash sales</dt><dd>₱{{ number_format($nonCashSales[$shift->id] ?? 0, 2) }}</dd></div>
        <div><dt>Approved cash movements</dt><dd>₱{{ number_format($cashMovement, 2) }}</dd></div>
        <div><dt>Expected drawer cash</dt><dd>₱{{ number_format($expected, 2) }}</dd></div>
        <div><dt>Bank deposits (after closing)</dt><dd>₱{{ number_format($shift->deposits_sum_amount ?? 0, 2) }}</dd></div>
    </dl>
    <h4 class="h6">Non-cash payments</h4>
    <dl class="station-summary mb-3">
        @foreach(['card'=>'Card','gcash'=>'GCash','maya'=>'Maya','pricelocq'=>'PriceLOCQ'] as $method => $label)
            <div><dt>{{ $label }}</dt><dd>₱{{ number_format($breakdown[$method] ?? 0, 2) }}</dd></div>
        @endforeach
    </dl>
    @if($isOpen)
        @can('close-shift', $shift)
            <form class="station-actions border-top pt-3 mb-3" action="{{ route('shift.close', $shift) }}" method="post"
                  data-shift-close="{{ $expected }}">
                @csrf
                <h4 class="h6 w-100 mb-0">Close drawer</h4>
                <label>Actual counted cash (₱)
                    <input class="form-control" type="number" name="physical_cash" min="0" max="9999999999.99" step=".01"
                           inputmode="decimal" value="{{ old('physical_cash') }}" required>
                </label>
                <dl class="station-summary w-100 mb-0" aria-live="polite">
                    <div><dt>Cash variance</dt><dd data-cash-variance>—</dd></div>
                    <div><dt>Variance status</dt><dd data-cash-status>Pending count</dd></div>
                </dl>
                <label>Explanation / reason
                    <textarea class="form-control" name="notes" maxlength="500" aria-describedby="cash-explanation-{{ $shift->id }}">{{ old('notes') }}</textarea>
                    <small id="cash-explanation-{{ $shift->id }}" data-cash-explanation>Required for a cash shortage or excess.</small>
                </label>
                <button type="submit" class="btn btn-warning align-self-end">Close shift</button>
            </form>
        @endcan
        @can('variance.approve')
            <form class="station-actions border-top pt-3" action="{{ route('shift.movement', $shift) }}" method="post">
                @csrf
                <h4 class="h6 w-100 mb-0">Approved cash movement</h4>
                <label>Cash in (+) / out (−), ₱ <input class="form-control" type="number" name="amount" step=".01" required></label>
                <label>Approval reason <input class="form-control" name="reason" maxlength="255" required></label>
                <button class="btn btn-success align-self-end">Record approved movement</button>
            </form>
        @endcan
    @else
        @if($shift->notes)<p><strong>Closing explanation</strong> {{ $shift->notes }}</p>@endif
        <h4 id="cash-deposits-{{ $shift->id }}" class="h6">Cash deposits</h4>
        <div class="table-responsive mb-3" tabindex="0" role="region" aria-labelledby="cash-deposits-{{ $shift->id }}">
            <table class="table align-middle">
                <thead><tr><th scope="col">Bank</th><th scope="col">Reference</th><th scope="col" class="station-number">Amount (₱)</th><th scope="col">Deposit time</th></tr></thead>
                <tbody>
                    @forelse($depositPage as $deposit)
                        <tr>
                            <td>{{ $deposit->bank_name }}</td>
                            <td>{{ $deposit->reference_no ?? '—' }}</td>
                            <td class="station-number">{{ number_format($deposit->amount, 2) }}</td>
                            <td class="station-time">{{ $deposit->deposited_at->timezone(config('app.station_timezone'))->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td class="station-empty" colspan="4">No deposits recorded.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $depositPage->onEachSide(1)->links('station.partials.pagination', ['label' => 'Cash deposits for '.$shift->shift_code]) }}
        @can('cash.deposit')
            <form class="station-actions" action="{{ route('shift.deposit', $shift) }}" method="post">
                @csrf
                <input type="hidden" name="_record_details" value="{{ $detailsId }}">
                <label>Bank <input class="form-control" name="bank_name" required></label>
                <label>Reference <input class="form-control" name="reference_no" required></label>
                <label>Amount (₱) <input class="form-control" name="amount" type="number" min=".01" step=".01" required></label>
                <label>Deposit time <input class="form-control" name="deposited_at" type="datetime-local" required></label>
                <button class="btn btn-success align-self-end">Record deposit</button>
            </form>
        @endcan
    @endif
</div>
