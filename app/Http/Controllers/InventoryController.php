<?php

namespace App\Http\Controllers;

use App\Http\Requests\TankChartRequest;
use App\Models\FuelProduct;
use App\Models\FuelTank;
use App\Models\LubricantProduct;
use App\Models\Shift;
use App\Services\StationInventory;
use Brick\Math\BigDecimal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InventoryController extends Controller
{
    public function settings()
    {
        return view('station.settings', ['promotion' => DB::table('station_settings')->find(1)]);
    }

    public function index()
    {
        return view('station.inventory', [
            'activeTanks' => FuelTank::where('is_active', true)->withChartCoverage()->orderBy('id')->get(),
            'tanks' => FuelTank::with('charts')->withChartCoverage()->orderBy('id')->paginate(10, pageName: 'tanks_page')
                ->withQueryString()->fragment('inventory-fuel'),
            'grades' => FuelProduct::orderBy('name')->get(),
            'products' => LubricantProduct::orderBy('id')->paginate(10, pageName: 'lubricants_page')
                ->withQueryString()->fragment('inventory-lubricant'),
            'promotion' => DB::table('station_settings')->find(1),
        ]);
    }

    public function tank(Request $request, StationInventory $inventory, ?FuelTank $tank = null)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('fuel_tanks')->ignore($tank?->id)],
            'name' => 'required|string|max:255', 'product_type' => 'required|string|max:50',
            'capacity_liters' => 'required|numeric|decimal:0,2|gt:0|max:9999999999.99',
            'low_stock_threshold' => 'required|numeric|decimal:0,2|min:0|lte:capacity_liters',
            'price_per_liter' => 'required|numeric|decimal:0,4|min:0|max:999999.9999',
            'is_active' => 'required|boolean',
        ]);
        $inventory->transaction(function () use ($tank, $data, $inventory) {
            $tank = $tank?->fresh() ?? new FuelTank;
            $maxChart = $tank->exists ? $tank->charts()->max('liters') : 0;
            if (BigDecimal::of($data['capacity_liters'])->isLessThan(max($tank->current_liters ?? 0, $maxChart ?? 0))) {
                throw ValidationException::withMessages(['capacity_liters' => 'Capacity must cover current stock and chart volumes.']);
            }
            $grade = FuelProduct::firstOrCreate(['name' => $data['name'], 'product_type' => $data['product_type']]);
            $tank->fuelProduct()->associate($grade);
            $tank->fill($grade->only(['name', 'product_type']) + $data)->save();
            if ($tank->wasRecentlyCreated) {
                $inventory->baseline('fuel', $tank->id);
            }
        });

        return back()->with('success', 'Tank and fuel assignment saved.');
    }

    public function grade(Request $request, FuelProduct $grade, StationInventory $inventory)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('fuel_products')->where('product_type', $request->input('product_type'))->ignore($grade)],
            'product_type' => 'required|string|max:50',
        ]);
        $inventory->transaction(function () use ($grade, $data) {
            $grade->update($data);
            // Keep the legacy labels available to existing consumers.
            foreach ($grade->tanks as $tank) {
                $tank->update($data);
            }
        });

        return back()->with('success', 'Fuel grade updated for its assigned tanks.');
    }

    public function lubricant(Request $request, StationInventory $inventory, ?LubricantProduct $product = null)
    {
        $data = $request->validate([
            'sku' => ['required', 'string', 'max:40', Rule::unique('lubricant_products')->ignore($product?->id)],
            'name' => 'required|string|max:255',
            'category' => 'required|in:fully_synthetic,multigrade,4t_motorcycle,gear_oil,other',
            'pack_size' => 'required|in:1L,4L', 'unit_price' => 'required|numeric|decimal:0,2|min:0|max:99999999.99',
            'low_stock_threshold' => 'required|integer|min:0|max:9999999', 'is_active' => 'required|boolean',
        ]);
        $inventory->transaction(function () use ($product, $data, $inventory) {
            $product = $product?->fresh() ?? new LubricantProduct;
            $product->fill($data)->save();
            if ($product->wasRecentlyCreated) {
                $inventory->baseline('lubricant', $product->id);
            }
        });

        return back()->with('success', 'Lubricant product saved.');
    }

    public function chart(TankChartRequest $request, FuelTank $tank, StationInventory $inventory)
    {
        $data = $request->validated();
        $inventory->transaction(function () use ($request, $tank, $inventory, $data) {
            $tank->refresh();
            $points = [];
            $lastMm = -1;
            $lastLiters = BigDecimal::zero();
            foreach (preg_split('/\R/', trim($data['points'])) as $row) {
                if (! preg_match('/^\s*(\d{1,6})\s*,\s*(\d{1,10}(?:\.\d{1,2})?)\s*$/', $row, $match)) {
                    throw ValidationException::withMessages(['points' => 'Enter one mm,liters pair per line.']);
                }
                $mm = (int) $match[1];
                $liters = BigDecimal::of($match[2]);
                if ($mm <= $lastMm || $liters->isLessThan($lastLiters) || $liters->isGreaterThan($tank->capacity_liters)) {
                    throw ValidationException::withMessages(['points' => 'Use increasing millimeters and nondecreasing volumes within capacity.']);
                }
                $points[] = ['mm' => $mm, 'liters' => (string) $liters];
                $lastMm = $mm;
                $lastLiters = $liters;
            }
            if (count($points) < 2) {
                throw ValidationException::withMessages(['points' => 'Provide at least two chart points.']);
            }
            $old = $tank->charts()->get(['mm', 'liters'])->toArray();
            $tank->charts()->delete();
            $tank->charts()->createMany($points);
            $tank->calibration = json_encode([
                'reference' => $data['reference'], 'method' => $data['method'],
                'interpolate' => (bool) $data['interpolate'], 'confirmed_by' => $request->user()->id,
                'confirmed_at' => now()->toDateTimeString(),
            ], JSON_THROW_ON_ERROR);
            $tank->save();
            $inventory->audit('calibrated', 'tank_chart', $tank->id, ['points' => $old], ['points' => $points]);
        });

        return back()->with('success', 'Validated chart saved.');
    }

    public function adjust(Request $request, StationInventory $inventory)
    {
        $data = $request->validate([
            'type' => 'required|in:fuel,lubricant', 'item_id' => 'required|integer',
            'quantity' => $request->input('type') === 'fuel'
                ? 'required|numeric|decimal:0,2|between:-9999999,9999999'
                : 'required|integer|between:-9999999,9999999',
            'reason' => 'required|string|max:220', 'kind' => 'required|in:adjustment,delivery',
        ]);
        if (BigDecimal::of($data['quantity'])->isZero() ||
            ($data['kind'] === 'delivery' && ($data['type'] !== 'lubricant' || $data['quantity'] <= 0))) {
            throw ValidationException::withMessages(['quantity' => 'Adjustments must be nonzero. Use Deliveries for fuel receipts and positive packages for lubricant receipts.']);
        }
        $inventory->transaction(fn () => $inventory->change($data['type'], $data['item_id'], $data['quantity'], $data['kind'], $data['reason'], Shift::current()));

        return back()->with('success', 'Stock movement recorded.');
    }

    public function promotion(Request $request, StationInventory $inventory)
    {
        $data = $request->validate([
            'promotion' => 'nullable|string|max:150',
            'discount_percent' => 'required|numeric|decimal:0,2|between:0,100',
            'confirmed' => 'accepted',
        ]);
        $inventory->transaction(function ($settings) use ($data, $inventory) {
            $new = ['promotion' => $data['promotion'] ?? null, 'discount_percent' => $data['discount_percent']];
            DB::table('station_settings')->where('id', 1)->update($new);
            $inventory->audit('updated', 'promotion', 1, (array) $settings, $new);
        });

        return back()->with('success', 'Promotion settings saved.');
    }
}
