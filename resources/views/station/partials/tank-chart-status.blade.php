@if($chart['min_mm'] === null)
    <span class="badge text-bg-warning">Needs a chart</span>
@elseif(!$chart['ready'])
    <span class="badge text-bg-warning">Needs chart confirmation</span>
@else
    <span class="badge text-bg-light">Chart configured</span>
    <span class="d-block">{{ $chart['reference'] }}</span>
@endif
@if($chart['min_mm'] !== null)
    <div class="small">Chart range {{ number_format($chart['min_mm']) }}–{{ number_format($chart['max_mm']) }} mm · Maximum {{ number_format($chart['max_liters'], 2) }} L</div>
    @if($chart['capacity_warning'])
        <p class="small text-danger mb-0">
            <strong>Check chart coverage.</strong> The chart maps up to {{ number_format($chart['max_liters'], 2) }} L for a {{ number_format($capacity, 2) }} L tank.
        </p>
    @endif
@endif
