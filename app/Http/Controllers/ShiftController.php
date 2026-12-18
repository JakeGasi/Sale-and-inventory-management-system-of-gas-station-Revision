<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\Shift;
use App\Services\LubricantReconciliation;
use App\Services\StationInventory;
use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ShiftController extends Controller
{
    public function index()
    {
        $openShifts = Shift::open()->with('opener')->latest('id')->paginate(10, pageName: 'open_shifts_page')
            ->withQueryString()->fragment('shift-open-heading');
        $closedShifts = Shift::where('status', 'closed')->with('opener')->withCount('deposits')->withSum('deposits', 'amount')->latest('id')
            ->paginate(10, pageName: 'closed_shifts_page')->withQueryString()->fragment('shift-closed-heading');
        $shiftIds = array_merge($openShifts->modelKeys(), $closedShifts->modelKeys());
        $deposits = $closedShifts->getCollection()->mapWithKeys(fn (Shift $shift) => [
            $shift->id => $shift->deposits()->orderBy('id')
                ->paginate(10, pageName: 'deposits_'.$shift->id.'_page', total: $shift->deposits_count)
                ->withQueryString()->fragment('cash-deposits-'.$shift->id),
        ]);
        $payments = $this->paymentsFor($shiftIds)->get()->groupBy('shift_id');
        $movements = $this->movementsFor($shiftIds)->pluck('total', 'shift_id');
        $nonCashSales = $payments->map(fn (Collection $rows) => (string) $rows
            ->reject(fn (Payment $payment) => $payment->method->value === 'cash')
            ->reduce(fn (BigDecimal $total, Payment $payment) => $total->plus($payment->total), BigDecimal::zero()));
        $expectedCash = $openShifts->getCollection()->mapWithKeys(fn (Shift $shift) => [
            $shift->id => (string) $this->expectedCash($shift, $payments->get($shift->id), $movements->get($shift->id)),
        ]);

        return view('station.shifts', compact('openShifts', 'closedShifts', 'deposits', 'payments', 'movements', 'expectedCash', 'nonCashSales'));
    }

    private function paymentsFor(array $shiftIds)
    {
        return Payment::query()->join('sales', 'payments.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')->whereIn('shift_id', $shiftIds)
            ->selectRaw('shift_id, method, ROUND(SUM(amount), 2) AS total')->groupBy('shift_id', 'method');
    }

    private function movementsFor(array $shiftIds)
    {
        return DB::table('shift_cash_movements')->whereIn('shift_id', $shiftIds)
            ->selectRaw('shift_id, ROUND(SUM(amount), 2) AS total')->groupBy('shift_id');
    }

    private function expectedCash(Shift $shift, ?Collection $payments, int|float|string|null $movements): BigDecimal
    {
        $cash = $payments?->firstWhere('method.value', 'cash')?->total ?? 0;

        // Bank deposits are recorded after the drawer count. Signed movements affect the drawer.
        return BigDecimal::of($shift->opening_cash)->plus($cash)->plus($movements ?? 0)->toScale(2);
    }

    public function open(Request $request, StationInventory $inventory)
    {
        $data = $request->validate([
            'slot' => 'required|in:morning,evening',
            'opening_cash' => 'required|numeric|decimal:0,2|min:0|max:9999999999.99',
        ]);
        $inventory->transaction(function () use ($data, $request) {
            if (Shift::open()->exists()) {
                throw ValidationException::withMessages(['slot' => Shift::ACTIVE_SHIFT_MESSAGE]);
            }

            $openedAt = now();
            $stationDate = $openedAt->copy()->timezone(config('app.station_timezone'));
            Shift::create($data + [
                'shift_code' => $this->nextShiftCode($stationDate, $data['slot']), 'shift_date' => $stationDate->toDateString(),
                'opened_by' => $request->user()->id, 'opened_at' => $openedAt, 'status' => 'open',
            ]);
        });

        return back()->with('success', 'Shift opened.');
    }

    private function nextShiftCode(Carbon $date, string $slot): string
    {
        $prefix = $date->format('Ymd').'-'.$slot.'-';
        // Legacy sessions count toward the sequence even when their codes have no suffix.
        $sequence = Shift::whereDate('shift_date', $date->toDateString())->where('slot', $slot)->count();
        foreach (Shift::where('shift_code', 'like', $prefix.'%')->pluck('shift_code') as $code) {
            $suffix = substr($code, strlen($prefix));
            if (ctype_digit($suffix)) {
                $sequence = max($sequence, (int) $suffix);
            }
        }

        return $prefix.sprintf('%03d', $sequence + 1);
    }

    public function close(Request $request, Shift $shift, StationInventory $inventory, LubricantReconciliation $reconciliation)
    {
        $data = $request->validate([
            'physical_cash' => 'required|numeric|decimal:0,2|min:0|max:9999999999.99',
            'notes' => 'nullable|string|max:500',
        ]);
        $inventory->transaction(function () use ($request, $shift, $data, $reconciliation) {
            $shift = Shift::query()->lockForUpdate()->findOrFail($shift->id);
            abort_unless($shift->status === 'open', 409, 'Shift is already closed.');

            $expected = $this->expectedCash($shift, $this->paymentsFor([$shift->id])->get(), $this->movementsFor([$shift->id])->first()?->total);
            $actual = BigDecimal::of($data['physical_cash'])->toScale(2);
            $variance = $actual->minus($expected);
            $notes = Str::trim($data['notes'] ?? '');
            if (! $variance->isZero() && $notes === '') {
                throw ValidationException::withMessages(['notes' => 'Enter an explanation for the cash shortage or excess before closing.']);
            }

            $limit = BigDecimal::of('9999999999.99');
            if ($expected->abs()->isGreaterThan($limit) || $variance->abs()->isGreaterThan($limit)) {
                throw ValidationException::withMessages(['physical_cash' => 'The expected drawer cash or variance exceeds the supported amount.']);
            }

            $reconciliation->snapshot($shift);
            $shift->recordClosing([
                'closed_by' => $request->user()->id, 'closed_at' => now(), 'status' => 'closed',
                'expected_cash' => (string) $expected, 'physical_cash' => (string) $actual,
                'cash_variance' => (string) $variance, 'notes' => $notes === '' ? null : $notes,
            ]);
            if (! $variance->isZero()) {
                $shift->variances()->firstOrCreate(['variance_type' => 'cash'], [
                    'expected_value' => (string) $expected, 'actual_value' => (string) $actual,
                    'variance_value' => (string) $variance, 'is_flagged' => true, 'status' => 'open', 'notes' => $notes,
                ]);
            }
        });

        return back()->with('success', 'Shift closed.');
    }

    public function movement(Request $request, Shift $shift, StationInventory $inventory)
    {
        $data = $request->validate([
            'amount' => 'required|numeric|decimal:0,2|between:-9999999,9999999|not_in:0',
            'reason' => 'required|string|max:255',
        ]);
        $inventory->transaction(function () use ($request, $shift, $data, $inventory) {
            abort_unless($shift->fresh()->status === 'open', 409);
            $entry = $data + ['shift_id' => $shift->id, 'user_id' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()];
            $id = DB::table('shift_cash_movements')->insertGetId($entry);
            $inventory->audit('approved', 'shift_cash_movement', $id, [], $entry);
        });

        return back()->with('success', 'Approved cash movement recorded.');
    }

    public function deposit(Request $request, Shift $shift)
    {
        $data = $request->validate([
            'bank_name' => 'required|string|max:100', 'reference_no' => 'required|string|max:100',
            'amount' => 'required|numeric|decimal:0,2|gt:0|max:9999999999.99',
            'deposited_at' => 'required|date_format:Y-m-d\TH:i',
        ]);
        abort_unless($shift->status === 'closed', 409, 'Close the shift before recording the bank deposit.');
        $data['deposited_at'] = Carbon::parse($data['deposited_at'], config('app.station_timezone'))->utc();
        abort_if($data['deposited_at']->isFuture(), 422, 'Deposit time is in the future.');
        $shift->deposits()->create($data + ['deposited_by' => $request->user()->id]);

        return back()->with('success', 'Bank deposit recorded.');
    }
}
