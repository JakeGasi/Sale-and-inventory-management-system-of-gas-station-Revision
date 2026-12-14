@php($fuel = $type === 'fuel')
<form class="row g-2 py-2" method="post" action="{{ route($fuel ? 'inventory.tank' : 'inventory.lubricant', $record ? [$record] : []) }}">
    @csrf
    @if($record)<input type="hidden" name="_record_details" value="{{ $detailsId }}">@endif
    @if($fuel)
        <label class="col-md-3">Tank code <input class="form-control" name="code" value="{{ $record?->code }}" maxlength="20" required></label>
        <p class="col-12 mb-0">Enter an existing grade and type to assign this tank, or enter a new grade.</p>
        <label class="col-md-3">Fuel grade <input class="form-control" name="name" value="{{ $record?->name }}" required></label>
        <label class="col-md-3">Fuel type <input class="form-control" name="product_type" value="{{ $record?->product_type }}" maxlength="50" required></label>
        <label class="col-md-3">Tank capacity (L) <input class="form-control" name="capacity_liters" type="number" min=".01" step=".01" value="{{ $record?->capacity_liters }}" required></label>
        <label class="col-md-3">Price (₱/L) <input class="form-control" name="price_per_liter" type="number" min="0" step=".0001" value="{{ $record?->price_per_liter }}" required></label>
    @else
        <label class="col-md-3">SKU <input class="form-control" name="sku" value="{{ $record?->sku }}" maxlength="40" required></label>
        <label class="col-md-3">Product name <input class="form-control" name="name" value="{{ $record?->name }}" required></label>
        <label class="col-md-3">Category <select class="form-select" name="category">
            @foreach(['fully_synthetic','multigrade','4t_motorcycle','gear_oil','other'] as $category)
            <option value="{{ $category }}" @selected($record?->category === $category)>{{ ucfirst(str_replace('_', ' ', $category)) }}</option>
            @endforeach
        </select></label>
        <label class="col-md-3">Pack size <select class="form-select" name="pack_size"><option>1L</option><option @selected($record?->pack_size === '4L')>4L</option></select></label>
        <label class="col-md-3">Price (₱/package) <input class="form-control" name="unit_price" type="number" min="0" step=".01" value="{{ $record?->unit_price }}" required></label>
    @endif
    <label class="col-md-3">Reorder level ({{ $fuel ? 'L' : 'packages' }}) <input class="form-control" name="low_stock_threshold" type="number" min="0" step="{{ $fuel ? '.01' : '1' }}" value="{{ $record?->low_stock_threshold }}" required></label>
    <label class="col-md-3">Status <select class="form-select" name="is_active"><option value="1">Active</option><option value="0" @selected($record && !$record->is_active)>Inactive</option></select></label>
    <div class="col-12"><button class="btn btn-warning">Save changes</button></div>
</form>
