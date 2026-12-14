<?php

namespace App\Http\Controllers;

use App\Http\Requests\TankReadingRequest;
use App\Models\DipReading;
use App\Models\FuelTank;
use App\Models\Shift;
use App\Services\StationInventory;
use App\Services\TankCalculator;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TankReadingController extends Controller
{
    public function index(TankCalculator $calculator)
    {
        $tanks = FuelTank::where('is_active', true)->withChartCoverage()->orderBy('code')->get();

        return view('tank-readings.index', [
            'tanks' => $tanks,
            'chartProfiles' => $tanks->mapWithKeys(fn (FuelTank $tank) => [$tank->id => $tank->chartProfile()]),
            'shift' => Shift::current(),
            'history' => DipReading::with('tank', 'recordedBy')->latest('recorded_at')->latest('id')->paginate(10)->withQueryString(),
            'demonstration' => $calculator->demonstration(),
        ]);
    }

    public function calculate(TankReadingRequest $request, TankCalculator $calculator, StationInventory $inventory)
    {
        $data = $request->validated();
        $result = $inventory->transaction(fn () => $calculator->preview(FuelTank::findOrFail($data['fuel_tank_id']), $data['readings']));
        $response = back()->withFragment('tank-volume-calculation')->withInput()->with('tank_preview', $result);

        return isset($result['error'])
            ? $response->withErrors(['readings' => $result['error']])
            : $response->with('success', 'Calculated physical stock: '.$result['liters'].' L.');
    }

    public function store(TankReadingRequest $request, TankCalculator $calculator, StationInventory $inventory)
    {
        $data = $request->validated();
        $inventory->transaction(function () use ($data, $request, $calculator, $inventory) {
            $shift = $inventory->shift();
            $tank = FuelTank::findOrFail($data['fuel_tank_id']);
            $existing = $shift->dipReadings()->where('fuel_tank_id', $tank->id)->where('reading_type', $data['reading_type'])->first();
            if ($existing && (! $request->user()->can('variance.approve') || empty($data['notes']))) {
                throw ValidationException::withMessages(['notes' => 'A supervisor must provide a reason to correct an existing reading.']);
            }
            $expected = $tank->current_liters;
            if ($data['reading_type'] === 'opening') {
                $expected = DB::table('inventory_entries')->where('shift_id', $shift->id)
                    ->where('item_type', 'fuel')->where('item_id', $tank->id)->oldest('id')->value('before_qty') ?? $expected;
            }
            if ($existing) {
                $expected = json_decode($existing->measurement_details ?? 'null', true)['expected_liters'] ?? $expected;
            }
            $measurement = $calculator->calculate($tank, $data['readings']);
            $variance = BigDecimal::of($measurement['liters'])->minus($expected);
            $reading = $existing ?? new DipReading([
                'shift_id' => $shift->id, 'fuel_tank_id' => $tank->id, 'reading_type' => $data['reading_type'],
            ]);
            $reading->fill([
                'dip_mm' => $data['readings'][0], 'liters' => $measurement['liters'],
                'recorded_by' => $request->user()->id, 'recorded_at' => now(), 'notes' => $data['notes'] ?? null,
            ]);
            $reading->measurement_details = json_encode($measurement + [
                'readings' => $data['readings'], 'expected_liters' => $expected, 'variance_liters' => (string) $variance,
            ], JSON_THROW_ON_ERROR);
            $reading->save();

            if (! $variance->isZero()) {
                $shift->variances()->create([
                    'variance_type' => 'fuel_dip', 'fuel_tank_id' => $tank->id, 'expected_value' => $expected,
                    'actual_value' => $measurement['liters'], 'variance_value' => (string) $variance,
                    'is_flagged' => true, 'notes' => "Reading #{$reading->id}. ".($data['notes'] ?? ''),
                ]);
            }
        });

        return back()->with('success', 'Physical tank reading recorded.');
    }
}
