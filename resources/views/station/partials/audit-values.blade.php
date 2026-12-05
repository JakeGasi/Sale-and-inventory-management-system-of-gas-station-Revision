@if($values === null)
    <span class="text-body-secondary">No values recorded</span>
@elseif($values === [])
    <span class="text-body-secondary">Empty list</span>
@else
    <dl class="station-audit-values mb-0">
        @foreach($values as $key => $value)
            <div>
                <dt>{{ $key }}</dt>
                <dd class="mb-0">
                    @if(is_array($value))
                        @include('station.partials.audit-values', ['values' => $value])
                    @elseif($value === null)
                        <span class="text-body-secondary">null</span>
                    @elseif(is_bool($value))
                        {{ $value ? 'true' : 'false' }}
                    @elseif($value === '')
                        <span class="text-body-secondary">Empty string</span>
                    @else
                        <span class="station-audit-value">{{ $value }}</span>
                    @endif
                </dd>
            </div>
        @endforeach
    </dl>
@endif
