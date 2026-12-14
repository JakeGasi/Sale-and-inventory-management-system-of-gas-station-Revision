<details class="card card-body mb-3" id="tank-defense-demo">
    <summary class="h5 mb-0">Defense demo · Conversion simulation</summary>
    <p class="mt-2 mb-2"><strong>Simulation only.</strong> This example uses hypothetical chart points and dip measurements for presentation. It runs independently of station charts, saved readings, and stock.</p>
    <p class="mb-2"><strong>Sample physical dips</strong> {{ implode(', ', $demonstration['readings']) }} mm</p>
    <p class="mb-2">
        <strong>Sample chart</strong>
        {{ $demonstration['points']->map(fn ($point) => $point['mm'].' mm = '.number_format($point['liters'], 0).' L')->implode(' · ') }}
    </p>
    <div class="table-responsive" tabindex="0" role="region" aria-label="Simulated conversion results">
        <table class="table align-middle">
            <thead><tr><th scope="col">Combination method</th><th scope="col">Sample chart mode</th><th scope="col">Combined dip</th><th scope="col">Simulated result</th></tr></thead>
            <tbody>
                @foreach($demonstration['results'] as $result)
                    <tr>
                        <th scope="row">{{ $result['method'] === 'mean' ? 'Arithmetic mean' : 'Median' }}</th>
                        <td>{{ $result['interpolate'] ? 'Interpolation enabled for this example' : 'Exact points only' }}</td>
                        <td class="station-number">{{ \App\Services\TankCalculator::formatCombinedMm($result['combined_mm']) }} mm</td>
                        <td>
                            @if(isset($result['liters']))
                                <strong>{{ number_format($result['liters'], 2) }} L</strong>
                            @else
                                No conversion. The combined dip falls between the 100 mm and 200 mm chart points.
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</details>
