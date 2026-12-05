<form id="station-promotion" class="card card-body" action="{{ route('inventory.promotion') }}" method="post">
    @csrf
    <h2 class="h5">Station promotion</h2>
    <p>The cashier can apply this percentage to the sale subtotal. Clear the name to disable it.</p>
    <div class="station-actions">
        <label>Promotion name <input class="form-control" name="promotion" maxlength="150" value="{{ old('promotion', $promotion->promotion) }}"></label>
        <label>Discount (%) <input class="form-control" name="discount_percent" type="number" min="0" max="100" step=".01" value="{{ old('discount_percent', $promotion->discount_percent) }}" required></label>
    </div>
    <label class="my-3"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> The station confirmed this promotion rule.</label>
    <button class="btn btn-warning align-self-start">Save promotion</button>
</form>
