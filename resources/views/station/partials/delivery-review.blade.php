@php
    $reviewId = 'delivery-review-'.$delivery->id;
    $editingReview = old('_review_delivery') == $delivery->id && $errors->any();
    $reviewErrors = $editingReview
        ? collect($errors->messages())->only(['basis', 'notes', 'received_liters', 'delivery', 'quantity', 'shift'])->all()
        : [];
@endphp
<div data-delivery-review>
    <div class="station-delivery-review-buttons" data-review-buttons hidden>
        <button type="button" class="btn btn-sm btn-outline-success" data-review-decision="received" aria-controls="{{ $reviewId }}" aria-haspopup="dialog">Approve</button>
        <button type="button" class="btn btn-sm btn-outline-danger" data-review-decision="reject" aria-controls="{{ $reviewId }}" aria-haspopup="dialog">Reject</button>
    </div>
    <details data-review-fallback @if($editingReview) open @endif>
        <summary class="btn btn-sm btn-outline-primary text-nowrap">Review delivery</summary>
        <form action="{{ route('delivery.post', $delivery) }}" method="post" class="d-grid gap-2 station-review-form">
            @csrf
            <input type="hidden" name="_review_delivery" value="{{ $delivery->id }}">
            @if($reviewErrors !== [])
                <ul class="alert alert-danger mb-0 ps-4" role="alert">
                    @foreach($reviewErrors as $messages)
                        @foreach($messages as $message)<li>{{ $message }}</li>@endforeach
                    @endforeach
                </ul>
            @endif
            <label data-review-picker>Decision
                <select class="form-select form-select-sm" name="basis" required>
                    <option value="">Select decision</option>
                    <option value="received" @selected($editingReview && old('basis') === 'received')>Approve and post actual received liters</option>
                    <option value="reject" @selected($editingReview && old('basis') === 'reject')>Reject delivery</option>
                </select>
            </label>
            @if($received === null)
                <label data-review-liters>Actual received liters to approve
                    <input class="form-control form-control-sm" name="received_liters" type="number" min=".01" max="9999999999.99" step=".01" value="{{ $editingReview && is_numeric(old('received_liters')) ? old('received_liters') : '' }}">
                </label>
            @endif
            <label><span data-review-notes-label>Remarks (required for rejection)</span>
                <textarea class="form-control form-control-sm" name="notes" maxlength="500" rows="3">{{ $editingReview && is_string(old('notes')) ? old('notes') : '' }}</textarea>
            </label>
            <div class="d-flex justify-content-end gap-2 flex-wrap">
                <button type="button" class="btn btn-sm btn-outline-primary" data-review-cancel hidden>Cancel</button>
                <button class="btn btn-sm btn-warning" data-review-submit>Confirm review</button>
            </div>
        </form>
    </details>
    <dialog id="{{ $reviewId }}" class="station-delivery-dialog" aria-labelledby="{{ $reviewId }}-title">
        <div class="station-payment-head">
            <h3 id="{{ $reviewId }}-title" class="h5 mb-0" data-review-title>Review delivery</h3>
        </div>
        <div class="station-payment-body">
            <p class="mb-2">Delivery {{ $delivery->delivery_no }} · {{ $delivery->tank?->name }}</p>
            <p class="mb-3" data-review-approve-copy>
                @if($received !== null)
                    Add {{ number_format($received, 2) }} L to fuel inventory?
                @else
                    Enter the quantity to add to fuel inventory.
                @endif
            </p>
            <p class="mb-3" data-review-reject-copy>Reject this delivery and leave fuel stock unchanged?</p>
        </div>
    </dialog>
</div>
