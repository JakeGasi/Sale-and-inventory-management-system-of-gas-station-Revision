<?php

namespace App\Http\Controllers;

use App\Models\Payment;
use App\Models\LubricantProduct;
use App\Models\Shift;
use App\Services\LubricantReconciliation;
use App\Services\StationInventory;
use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShiftController extends Controller
{
    public function index()
    {
        $openShifts = Shift::open()->latest('id')->paginate(10, pageName: 'open_shifts_page')
            ->withQueryString()->fragment('shift-open-heading');
        $closedShifts = Shift::where('status', 'closed')->withCount('deposits')->latest('id')
            ->paginate(10, pageName: 'closed_shifts_page')->withQueryString()->fragment('shift-closed-heading');
        $shiftIds = array_merge($openShifts->modelKeys(), $closedShifts->modelKeys());
        $deposits = $closedShifts->getCollection()->mapWithKeys(fn (Shift $shift) => [
            $shift->id => $shift->deposits()->orderBy('id')
                ->paginate(10, pageName: 'deposits_'.$shift->id.'_page', total: $shift->deposits_count)
                ->withQueryString()->fragment('cash-deposits-'.$shift->id),
        ]);
        $payments = Payment::query()->join('sales', 'payments.sale_id', '=', 'sales.id')
            ->where('sales.status', 'completed')->whereIn('shift_id', $shiftIds)
            ->selectRaw('shift_id, method, SUM(amount) AS total')->groupBy('shift_id', 'method')->get()->groupBy('shift_id');

        $movements = DB::table('shift_cash_movements')->whereIn('shift_id', $shiftIds)
            ->selectRaw('shift_id, SUM(amount) AS total')->groupBy('shift_id')->pluck('total', 'shift_id');

        return view('station.shifts', compact('openShifts', 'closedShifts', 'deposits', 'payments', 'movements'));
    }

    public function open(Request $request, StationInventory $inventory)
    {
        $data = $request->validate([
            'slot' => 'required|in:morning,evening',
            'opening_cash' => 'required|numeric|decimal:0,2|min:0|max:9999999999.99',
        ]);
        $inventory->transaction(function () use ($data, $request) {
            $date = today(config('app.station_timezone'))->toDateString();
            if (Shift::open()->exists() || Shift::where('shift_date', $date)->where('slot', $data['slot'])->exists()) {
                throw ValidationException::withMessages(['slot' => 'Close the active shift first. Each slot can open once per date.']);
            }
            Shift::create($data + [
                'shift_code' => today(config('app.station_timezone'))->format('Ymd').'-'.$data['slot'], 'shift_date' => $date,
                'opened_by' => $request->user()->id, 'opened_at' => now(), 'status' => 'open',
            ]);
        });

        return back()->with('success', 'Shift opened.');
    }

    public function close(Request $request, Shift $shift, StationInventory $inventory, LubricantReconciliation $reconciliation)
    {
        $data = $request->validate([
            'physical_cash' => 'required|numeric|decimal:0,2|min:0|max:9999999999.99',
            'notes' => 'nullable|string|max:500',
        ]);
        $inventory->transaction(function () use ($request, $shift, $data, $reconciliation) {
            abort_unless($shift->fresh()->status === 'open', 409, 'Shift is already closed.');
            $counts = DB::table('lubricant_counts')->where('shift_id', $shift->id)->get()->keyBy('lubricant_product_id');
            $products = LubricantProduct::whereIn('id', $counts->keys())->get()->keyBy('id');
            $balances = $reconciliation->forShift($shift, $products);
            foreach ($counts as $id => $count) {
                $balance = $balances[$id];
                $expected = $balance['expected'] ?? $products[$id]->current_stock;
                if ((int) $count->expected !== $expected || (int) $count->pos_quantity !== $balance['pos_quantity']) {
                    throw ValidationException::withMessages(['physical_cash' => 'Lubricant stock or sales changed after counting. Ask a supervisor to recheck the count before closing.']);
                }
            }
            $cash = Payment::where('method', 'cash')->whereHas('sale', fn ($q) => $q->completed()->where('shift_id', $shift->id))->sum('amount');
            $movements = DB::table('shift_cash_movements')->where('shift_id', $shift->id)->sum('amount');
            $expected = BigDecimal::of($shift->opening_cash)->plus($cash)->plus($movements);
            $variance = BigDecimal::of($data['physical_cash'])->minus($expected);
            $shift->update($data + [
                'closed_by' => $request->user()->id, 'closed_at' => now(), 'status' => 'closed',
                'expected_cash' => (string) $expected, 'cash_variance' => (string) $variance,
            ]);
            if (! $variance->isZero()) {
                $shift->variances()->create([
                    'variance_type' => 'cash', 'expected_value' => (string) $expected,
                    'actual_value' => $data['physical_cash'], 'variance_value' => (string) $variance,
                    'is_flagged' => true, 'notes' => $data['notes'] ?? null,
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
