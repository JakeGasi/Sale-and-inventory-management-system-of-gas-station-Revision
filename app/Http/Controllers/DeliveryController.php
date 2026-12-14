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
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeliveryController extends Controller
{
    public function index()
    {
        $history = Delivery::with(['tank', 'approver'])->latest('delivered_at')->latest('id');

        return view('station.deliveries', [
            'tanks' => FuelTank::where('is_active', true)->get(),
            'latestDelivery' => (clone $history)->first(),
            'deliveries' => $history->paginate(10)->withQueryString(),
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

        return back()->with('success', 'Delivery recorded and awaiting manager review.');
    }

    public function post(Request $request, Delivery $delivery, StationInventory $inventory)
    {
        $data = $request->validate([
            'basis' => 'required|in:received,reject',
            'notes' => 'required_if:basis,reject|nullable|string|max:500',
            'received_liters' => 'exclude_unless:basis,received|nullable|'.DeliveryRequest::LITERS,
        ], [
            'notes.required_if' => 'Enter a rejection reason.',
        ]);
        $status = $data['basis'] === 'reject' ? 'rejected' : 'approved';
        $inventory->transaction(function () use ($request, $delivery, $data, $status, $inventory) {
            $delivery = Delivery::query()->lockForUpdate()->findOrFail($delivery->id);
            abort_unless($delivery->status === 'pending', 409, 'This delivery has already been reviewed.');

            $notes = $data['notes'] ?? null;
            if (Delivery::reviewRemarksNeedVerification($status, $notes)) {
                throw ValidationException::withMessages(['notes' => $status === 'rejected'
                    ? 'Enter a reason that explains why the delivery was rejected.'
                    : 'Approval remarks must agree with the approval decision.']);
            }

            $reviewedAt = now();
            if ($status === 'approved') {
                $received = $delivery->receivedLiters() ?? $data['received_liters'] ?? null;
                if ($received === null || ! BigDecimal::of($received)->isPositive()) {
                    throw ValidationException::withMessages(['received_liters' => 'Enter the actual received liters before approving this delivery.']);
                }
                if ($delivery->posted_liters !== null || DB::table('inventory_entries')
                    ->where('item_type', 'fuel')->where('item_id', $delivery->fuel_tank_id)
                    ->where('kind', 'delivery')->where('reference', $delivery->delivery_no)->exists()) {
                    throw ValidationException::withMessages(['delivery' => 'Stock has already been posted for this delivery. Verify its inventory record before reviewing it.']);
                }

                $qty = (string) BigDecimal::of($received)->toScale(2);
                $inventory->change('fuel', $delivery->fuel_tank_id, $qty, 'delivery', $delivery->delivery_no, $inventory->shift(), $request->user()->id, $reviewedAt);
                $delivery->measurement_details = ['received_liters' => $qty] + ($delivery->measurement_details ?? []);
                $delivery->posted_liters = $qty;
                $delivery->posting_basis = 'received';
            }

            $delivery->update([
                'status' => $status,
                'approved_by' => $request->user()->id,
                'reviewed_by_name' => $request->user()->name,
                'approved_at' => $reviewedAt,
                'notes' => $notes,
            ]);
        });

        return back()->with('success', $status === 'approved'
            ? 'Delivery approved. Actual received liters were added to inventory.'
            : 'Delivery rejected.');
    }
}
