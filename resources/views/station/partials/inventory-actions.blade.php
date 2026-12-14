<div class="station-record-details">
    @can('price.adjust')
        <h3 class="h6 mb-0">Edit {{ $fuel ? 'tank and fuel grade' : 'product' }}</h3>
        @include('station.master-form', ['record' => $item])
        @if($fuel)
            @php
                $editingChart = old('_record_details') === $detailsId && $errors->hasAny(['reference', 'method', 'interpolate', 'points', 'confirmed']);
                $method = $editingChart ? old('method', $chart['method']) : $chart['method'];
                $interpolate = $editingChart ? old('interpolate', $chart['interpolate']) : $chart['interpolate'];
                $savedPoints = $item->charts->sortBy('mm')->map(fn ($point) => $point->mm.','.$point->liters)->implode("\n");
            @endphp
            <details @if($editingChart) open @endif>
                <summary>Tank chart</summary>
                <div class="station-panel my-2">
                    <p class="fw-semibold mb-1">Saved chart coverage for {{ $item->code }}</p>
                    @include('station.partials.tank-chart-status', ['chart' => $chart, 'capacity' => $item->capacity_liters])
                </div>
                <form class="row g-2 py-2" method="post" action="{{ route('inventory.chart', $item) }}">
                    @csrf
                    <input type="hidden" name="_record_details" value="{{ $detailsId }}">
                    <label class="col-md-4">Official chart reference <input class="form-control" name="reference" value="{{ $editingChart ? old('reference', $chart['reference']) : $chart['reference'] }}" required></label>
                    <label class="col-md-4">Combine readings
                        <select class="form-select" name="method"><option value="">Select station-approved method</option>
                            <option value="median" @selected($method === 'median')>Median</option>
                            <option value="mean" @selected($method === 'mean')>Arithmetic mean</option>
                        </select>
                    </label>
                    <label class="col-md-4">Between-chart values
                        <select class="form-select" name="interpolate">
                            <option value="0" @selected(!$interpolate)>Use exact points only</option>
                            <option value="1" @selected($interpolate)>Linear interpolation, rounded half up to 0.01 L</option>
                        </select>
                    </label>
                    <p class="col-12 small text-secondary mb-0">Exact mode requires the combined dip to match a listed depth. Enable interpolation only if the station has validated it for this chart and combination method.</p>
                    <label class="col-12">Chart points
                        <textarea class="form-control" name="points" rows="4" aria-describedby="{{ $detailsId }}-chart-format" required>{{ $editingChart ? old('points', $savedPoints) : $savedPoints }}</textarea>
                        <small id="{{ $detailsId }}-chart-format" class="d-block text-secondary">Enter one <code>mm,liters</code> pair per line. For example, <code>100,50</code> maps a depth of 100 mm to 50 L. Use at least two points with increasing depths and nondecreasing volumes within tank capacity.</small>
                        @if($editingChart)
                            @error('points')<small class="text-danger">{{ $message }}</small>@enderror
                        @endif
                    </label>
                    <label class="col-12"><input class="form-check-input" type="checkbox" name="confirmed" value="1" required> The station validated this chart, units, method, and any interpolation or rounding shown.</label>
                    <div><button class="btn btn-warning">Save chart</button></div>
                </form>
            </details>
        @endif
    @endcan
    @can('inventory.adjust')
        <section class="station-inventory-movement">
            <h3 class="h6 mb-0">Record stock movement</h3>
            <form class="py-2" method="post" action="{{ route('inventory.adjust') }}">
                @csrf
                <input type="hidden" name="_record_details" value="{{ $detailsId }}">
                <input type="hidden" name="type" value="{{ $type }}"><input type="hidden" name="item_id" value="{{ $item->id }}">
                <label>Movement <select class="form-select" name="kind"><option value="adjustment">Adjustment</option>@unless($fuel)<option value="delivery">Receipt</option>@endunless</select></label>
                <label>Signed change ({{ $fuel ? 'L' : 'packages' }}) <input class="form-control" type="number" name="quantity" step="{{ $fuel ? '.01' : '1' }}" required></label>
                <label class="col-12">Reason / reference <input class="form-control" name="reason" maxlength="220" required></label>
                <button class="btn btn-warning">Post movement</button>
            </form>
        </section>
    @endcan
</div>
