@extends('layouts.station')
@section('title', 'Shifts and cash closing')
@section('content')
@if($openShifts->total() === 0)
    @can('shift.open')
        <form method="post" action="{{ route('shift.open') }}" class="card card-body mb-3">
            @csrf
            <h2 class="h5">Open today's shift</h2>
            <div class="station-actions">
                <label>Slot <select class="form-select" name="slot"><option value="morning">Morning</option><option value="evening">Evening</option></select></label>
                <label>Opening float (₱) <input class="form-control" name="opening_cash" type="number" min="0" step=".01" required></label>
                <button class="btn btn-warning">Open shift</button>
            </div>
        </form>
    @endcan
@endif

@foreach(['open' => $openShifts, 'closed' => $closedShifts] as $status => $records)
    @php
        $isOpen = $status === 'open';
        $heading = $isOpen ? 'Active shifts' : 'Closed shifts';
        $badgeClass = $isOpen ? 'text-bg-success' : 'text-bg-secondary';
    @endphp
    <section class="card station-reference-table mb-3">
        <header class="card-header station-section-heading station-table-section-heading station-shift-section-heading">
            <h2 id="shift-{{ $status }}-heading" class="h5 mb-0">{{ $heading }}</h2>
            @if($records->isNotEmpty())<span class="badge {{ $badgeClass }}">{{ ucfirst($status) }}</span>@endif
        </header>
        <div class="table-responsive station-record-table station-scroll-table" tabindex="0" role="region" aria-labelledby="shift-{{ $status }}-heading">
            <table class="table align-middle">
                <thead>
                    <tr>
                        <th scope="col">Shift code</th>
                        <th scope="col">Cashier</th>
                        <th scope="col">Date</th>
                        <th scope="col">Slot</th>
                        <th scope="col">Status</th>
                        <th scope="col" class="station-number">Opening float (₱)</th>
                        <th scope="col" class="station-number">Expected drawer cash (₱)</th>
                        <th scope="col" class="station-number">Counted cash (₱)</th>
                        <th scope="col" class="station-number">Cash variance (₱)</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($records as $shift)
                        @php
                            $detailsId = 'shift-details-'.$shift->id;
                            $depositPage = $deposits->get($shift->id);
                            $showDetails = $isOpen || old('_record_details') === $detailsId
                                || ($depositPage && request()->has($depositPage->getPageName()));
                            $breakdown = ($payments[$shift->id] ?? collect())->mapWithKeys(fn ($row) => [$row->method->value => $row->total]);
                            $cashMovement = $movements[$shift->id] ?? 0;
                            $expected = $isOpen ? $expectedCash[$shift->id] : $shift->expected_cash;
                            [$varianceStatus, $varianceBadge] = match (true) {
                                $shift->cash_variance === null => ['Pending count', 'text-bg-light'],
                                $shift->cash_variance < 0 => ['Shortage', 'text-bg-danger'],
                                $shift->cash_variance > 0 => ['Excess', 'text-bg-warning'],
                                default => ['Balanced', 'text-bg-success'],
                            };
                        @endphp
                        <tr>
                            <th scope="row">
                                <span class="d-block text-nowrap">{{ $shift->shift_code }}</span>
                                <button type="button" class="btn btn-sm btn-outline-primary mt-1" data-record-details hidden
                                        aria-label="Details for shift {{ $shift->shift_code }}" aria-controls="{{ $detailsId }}"
                                        aria-expanded="{{ $showDetails ? 'true' : 'false' }}">Details</button>
                            </th>
                            <td>{{ $shift->opener?->name }}</td>
                            <td class="station-time">{{ $shift->shift_date->format('Y-m-d') }}</td>
                            <td>{{ ucfirst($shift->slot) }}</td>
                            <td><span class="badge {{ $badgeClass }}">{{ ucfirst($shift->status) }}</span></td>
                            <td class="station-number">{{ number_format($shift->opening_cash, 2) }}</td>
                            <td class="station-number">{{ number_format($expected, 2) }}</td>
                            <td class="station-number">{{ $shift->physical_cash === null ? 'Pending' : number_format($shift->physical_cash, 2) }}</td>
                            <td class="station-number">
                                @if($shift->cash_variance !== null)<span class="d-block">{{ sprintf('%+.2f', $shift->cash_variance) }}</span>@endif
                                <span class="badge {{ $varianceBadge }}">{{ $varianceStatus }}</span>
                            </td>
                        </tr>
                        <tr id="{{ $detailsId }}" class="station-record-panel">
                            <td colspan="9">
                                @include('station.partials.shift-details')
                            </td>
                        </tr>
                    @empty
                        <tr><td class="station-empty" colspan="9">{{ $isOpen ? 'No active shifts.' : 'No closed shifts recorded.' }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $records->onEachSide(1)->links('station.partials.pagination', ['label' => $heading]) }}
    </section>
@endforeach
@endsection
