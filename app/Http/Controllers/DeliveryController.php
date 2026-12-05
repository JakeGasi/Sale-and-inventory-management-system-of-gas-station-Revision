<?php

namespace App\Http\Controllers;

use App\Http\Requests\DeliveryRequest;
use App\Models\Delivery;
use App\Models\FuelTank;
use App\Services\StationInventory;
use Brick\Math\BigDecimal;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

class DeliveryController extends Controller
{
    public function index()
    {
        $history = Delivery::with('tank')->latest('delivered_at')->latest('id');

        return view('station.deliveries', [
            'tanks' => FuelTank::where('is_active', true)->get(),
            'latestDelivery' => (clone $history)->first(),
            'deliveries' => $history->paginate(30),
        ]);
    }

    public function store(DeliveryRequest $request, StationInventory $inventory)
    {
        $data = $request->validated();
        $data['delivered_at'] = Carbon::parse($data['delivered_at'], config('app.station_timezone'))->utc();
        abort_if($data['delivered_at']->isFuture(), 422, 'Delivery time is in the future.');
        $inventory->transaction(function () use ($data, $inventory) {
            $shift = $inventory->shift();
            $received = BigDecimal::of($data['received_liters'])->toScale(2);
            $delivery = new Delivery(Arr::except($data, ['received_liters', 'pre', 'post']) + [
                'shift_id' => $shift->id, 'status' => 'pending',
                'variance_liters' => (string) $received->minus($data['invoice_liters']),
            ]);
            $details = ['received_liters' => (string) $received];
            foreach (['pre', 'post'] as $key) {
                $readings = $data[$key] ?? [];
                if (array_filter($readings, fn ($reading) => $reading !== null) !== []) {
                    $details[$key] = ['readings' => $readings];
                }
            }
            $delivery->measurement_details = $details;
            $delivery->save();
        });

        return back()->with('success', 'Delivery recorded for supervisor review.');
    }

    public function post(Request $request, Delivery $delivery, StationInventory $inventory)
    {
        $data = $request->validate([
            'basis' => 'required|in:received,reject',
            'notes' => 'required|string|max:500',
            'received_liters' => 'nullable|'.DeliveryRequest::LITERS,
        ]);
        $inventory->transaction(function () use ($request, $delivery, $data, $inventory) {
            $delivery->refresh();
            abort_unless($delivery->status === 'pending', 409, 'This delivery has already been reviewed.');
            $delivery->fill(['approved_by' => $request->user()->id, 'approved_at' => now(), 'notes' => $data['notes']]);
            if ($data['basis'] === 'reject') {
                $delivery->status = 'rejected';
                $delivery->save();

                return;
            }

            $received = $delivery->receivedLiters() ?? $data['received_liters'] ?? null;
            if ($received === null || ! BigDecimal::of($received)->isPositive()) {
                throw ValidationException::withMessages(['received_liters' => 'Enter the actual received liters before approving this delivery.']);
            }
            $qty = (string) BigDecimal::of($received)->toScale(2);
            $inventory->change('fuel', $delivery->fuel_tank_id, $qty, 'delivery', $delivery->delivery_no, $inventory->shift());
            $delivery->measurement_details = ['received_liters' => $qty] + ($delivery->measurement_details ?? []);
            $delivery->posted_liters = $qty;
            $delivery->posting_basis = 'received';
            $delivery->status = 'approved';
            $delivery->save();
        });

        return back()->with('success', 'Delivery review saved.');
    }
}
