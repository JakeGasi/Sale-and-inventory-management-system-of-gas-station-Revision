<?php

namespace App\Http\Controllers;

use App\Models\LubricantProduct;
use App\Models\Shift;
use App\Models\Variance;
use App\Services\LubricantReconciliation;
use App\Services\StationInventory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReconciliationController extends Controller
{
    public function index(Request $request, LubricantReconciliation $reconciliation)
    {
        $activeShift = Shift::current();
        $shift = $request->filled('shift_id') ? Shift::findOrFail($request->integer('shift_id')) : $activeShift;
        $closedBalances = DB::table('shift_lubricant_balances as balances')
            ->leftJoin('lubricant_counts as counts', function ($join) {
                $join->on('counts.shift_id', '=', 'balances.shift_id')
                    ->on('counts.lubricant_product_id', '=', 'balances.lubricant_product_id');
            });
        $closedShifts = Shift::where('status', 'closed')->whereIn('id', DB::table('shift_lubricant_balances')->select('shift_id'))
            ->addSelect(['pending_counts' => (clone $closedBalances)->whereColumn('balances.shift_id', 'shifts.id')
                ->selectRaw('COUNT(*)')->where(function ($query) {
                    $query->whereNull('counts.id')->orWhereColumn('counts.expected', '<>', 'balances.expected')
                        ->orWhereColumn('counts.pos_quantity', '<>', 'balances.pos_quantity');
                })])
            ->latest('id')->paginate(10, pageName: 'reconciliation_shifts_page')->withQueryString();

        $products = collect();
        $balances = collect();
        $shiftCounts = collect();
        if ($shift) {
            $shiftCounts = DB::table('lubricant_counts')->where('shift_id', $shift->id)->get()->keyBy('lubricant_product_id');
            if ($shift->status === 'closed') {
                $balances = DB::table('shift_lubricant_balances')->where('shift_id', $shift->id)->get()->keyBy('lubricant_product_id');
                $products = LubricantProduct::whereIntegerInRaw('id', $balances->keys())->orderBy('pack_size')->get();
            } else {
                $products = LubricantProduct::where('is_active', true)->orderBy('pack_size')->get();
                $balances = $reconciliation->forShift($shift, $products)->map(fn ($balance) => (object) $balance);
            }
        }

        $counts = DB::table('lubricant_counts as counts')
            ->join('lubricant_products as products', 'products.id', '=', 'counts.lubricant_product_id')
            ->leftJoin('shift_lubricant_balances as balances', function ($join) {
                $join->on('counts.shift_id', '=', 'balances.shift_id')
                    ->on('counts.lubricant_product_id', '=', 'balances.lubricant_product_id');
            })
            ->select('counts.shift_id', 'counts.lubricant_product_id', 'counts.pos_quantity',
                'counts.expected', 'counts.physical', 'counts.notes', 'products.name', 'products.pack_size',
                'balances.expected as shift_end_expected', 'balances.pos_quantity as shift_end_pos_quantity')
            ->latest('counts.id')->paginate(10)->withQueryString();

        return view('station.lubricants', compact('activeShift', 'shift', 'products', 'balances', 'shiftCounts', 'closedShifts', 'counts'));
    }

    public function count(Request $request, StationInventory $inventory, LubricantReconciliation $reconciliation)
    {
        $data = $request->validate([
            'lubricant_product_id' => 'required|integer|exists:lubricant_products,id',
            'shift_id' => 'sometimes|required|integer',
            'physical' => 'required|integer|min:0|max:9999999', 'notes' => 'nullable|string|max:255',
        ]);
        $inventory->transaction(function () use ($data, $request, $inventory, $reconciliation) {
            $shift = isset($data['shift_id']) ? Shift::findOrFail($data['shift_id']) : $inventory->shift();
            $product = LubricantProduct::findOrFail($data['lubricant_product_id']);
            $key = ['shift_id' => $shift->id, 'lubricant_product_id' => $product->id];

            if ($shift->status === 'closed') {
                $balance = DB::table('shift_lubricant_balances')->where($key)->first();
                abort_unless($balance, 409, 'This product has no saved shift-end inventory balance.');
                $expected = (int) $balance->expected;
                $pos = (int) $balance->pos_quantity;
            } else {
                if (! $product->is_active) {
                    throw ValidationException::withMessages(['lubricant_product_id' => 'Select an active lubricant product.']);
                }
                ['pos_quantity' => $pos, 'expected' => $expected] = $reconciliation->forShift($shift, collect([$product]))[$product->id];
            }

            $previous = DB::table('lubricant_counts')->where($key)->first();
            abort_if($previous && (! $request->user()->can('variance.approve') || empty($data['notes'])), 403, 'A supervisor must explain any count correction.');
            if ($expected === null || $expected < 0) {
                throw ValidationException::withMessages(['physical' => 'Expected stock is unavailable for this product and shift.']);
            }
            $physical = (int) $data['physical'];
            $snapshot = [
                'physical' => $physical, 'expected' => $expected,
                'pos_quantity' => $pos, 'notes' => $data['notes'] ?? null,
                'user_id' => $request->user()->id, 'updated_at' => now(),
            ];
            if ($previous === null) {
                // New counts supply the required legacy column. Corrections preserve the saved value.
                $snapshot += ['crew_quantity' => 0, 'created_at' => now()];
            }
            DB::table('lubricant_counts')->updateOrInsert($key, $snapshot);
            $count = DB::table('lubricant_counts')->where($key)->first();
            $inventory->audit($previous ? 'corrected' : 'counted', 'lubricant_count', $count->id, (array) $previous, (array) $count);

            $sameDiscrepancy = $previous && (int) $previous->physical === $physical && (int) $previous->expected === $expected;
            if ($physical !== $expected && ! $sameDiscrepancy) {
                $shift->variances()->create([
                    'variance_type' => 'lubricant', 'lubricant_product_id' => $product->id,
                    'expected_value' => $expected, 'actual_value' => $physical,
                    'variance_value' => $physical - $expected, 'is_flagged' => true,
                    'notes' => "Stock count for count #{$count->id}. Expected {$expected} packages, recorded {$physical}.",
                ]);
            }
        });

        return back()->with('success', 'Physical count saved.');
    }

    public function review(Request $request, Variance $variance, StationInventory $inventory)
    {
        $data = $request->validate(['status' => 'required|in:approved,rejected', 'reason' => 'required|string|max:500']);
        $inventory->transaction(function () use ($request, $data, $variance) {
            $variance = Variance::query()->lockForUpdate()->findOrFail($variance->id);
            abort_unless($variance->status === 'open', 409);
            $variance->update([
                'status' => $data['status'], 'approved_by' => $request->user()->id, 'approved_at' => now(),
                'notes' => trim($variance->notes."\nReview: ".$data['reason']),
            ]);
        });

        return back()->with('success', 'Variance review saved.');
    }

    public function reverse(Request $request, Variance $variance, StationInventory $inventory)
    {
        $data = $request->validate([
            'action' => 'required|in:reopened,voided',
            'reason' => 'required|string|max:500',
            'confirmed' => 'accepted_if:action,voided',
        ]);

        DB::transaction(function () use ($request, $variance, $inventory, $data) {
            $original = Variance::query()->lockForUpdate()->findOrFail($variance->id);
            abort_unless($original->status === 'approved' && ! $original->reversal()->exists(), 409,
                'Only an approved variance without an existing correction can be reopened or voided.');

            $replacement = Variance::create($original->only([
                'shift_id', 'variance_type', 'fuel_tank_id', 'lubricant_product_id',
                'expected_value', 'actual_value', 'variance_value', 'threshold', 'is_flagged',
            ]) + ['status' => 'open']);

            $reversal = $original->reversal()->create([
                'replacement_id' => $replacement->id,
                'user_id' => $request->user()->id,
                'action' => $data['action'],
                'reason' => $data['reason'],
            ]);

            $inventory->audit($reversal->action, Variance::class, $original->id, $original->getAttributes(), [
                'status' => $reversal->action,
                'reason' => $reversal->reason,
                'replacement_id' => $replacement->id,
            ]);
        }, 3);

        return back()->with('success', 'Variance review '.$data['action'].'. A corrected review is ready to submit.');
    }
}
