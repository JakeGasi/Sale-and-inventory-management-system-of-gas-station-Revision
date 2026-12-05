<?php

namespace App\Http\Controllers;

use App\Http\Requests\CheckoutRequest;
use App\Models\FuelTank;
use App\Models\LubricantProduct;
use App\Models\Sale;
use App\Models\Shift;
use App\Services\StationInventory;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PosController extends Controller
{
    public function index(Request $request)
    {
        $shift = Shift::current();
        $tanks = FuelTank::where('is_active', true)->get();
        $lubricants = LubricantProduct::where('is_active', true)->get();
        $cart = $request->session()->get('station_cart', []);
        $key = $request->session()->get('checkout_key');
        $promotion = DB::table('station_settings')->find(1);
        $cartInputs = array_values(array_map($this->cartInput(...), $cart));
        $oldCart = $request->old('cart');
        $restoredCart = is_string($oldCart) ? json_decode($oldCart, true, 8) : $oldCart;
        $restoredCart = is_array($restoredCart) && array_is_list($restoredCart) ? $restoredCart : null;

        $subtotal = $this->subtotal($cart);
        $promotionalTotal = (string) $subtotal->minus($this->discount($subtotal, $promotion->discount_percent));
        $subtotal = (string) $subtotal;

        return view('pos.index', compact('shift', 'tanks', 'lubricants', 'cart', 'key', 'cartInputs', 'restoredCart', 'promotion', 'subtotal', 'promotionalTotal'));
    }

    public function addToCart(Request $request)
    {
        $data = $request->validate([
            'type' => 'required|in:fuel,lubricant', 'item_id' => 'required|integer',
            'basis' => 'required_if:type,fuel|nullable|in:liters,pesos',
            'amount' => $request->input('type') === 'fuel'
                ? 'required|numeric|decimal:0,2|gt:0|max:9999999'
                : 'required|integer|min:1|max:9999999',
        ]);
        $fuel = $data['type'] === 'fuel';
        $type = $fuel ? FuelTank::class : LubricantProduct::class;
        $item = $type::where('is_active', true)->findOrFail($data['item_id']);
        $basis = $fuel ? $data['basis'] : 'packages';
        $line = $this->quote($item, $basis, BigDecimal::of($data['amount']), 'amount');
        $cart = $request->session()->get('station_cart', []);
        $reserved = collect($cart)->where('item_type', $data['type'])->where('item_id', $item->id)
            ->reduce(fn (BigDecimal $total, array $line) => $total->plus($line['qty']), BigDecimal::zero());
        if ($reserved->plus($line['qty'])->isGreaterThan($fuel ? $item->current_liters : $item->current_stock)) {
            throw ValidationException::withMessages(['amount' => 'Enter a positive sale within available stock.']);
        }
        $cart[(string) Str::uuid()] = $line + ['basis' => $basis, 'amount' => $data['amount']];
        $request->session()->put(['station_cart' => $cart, 'checkout_key' => (string) Str::uuid()]);

        return back();
    }

    public function removeFromCart(Request $request)
    {
        $id = $request->validate(['line' => 'required|uuid'])['line'];
        $request->session()->forget('station_cart.'.$id);
        $request->session()->put('checkout_key', (string) Str::uuid());

        return back();
    }

    public function checkout(CheckoutRequest $request, StationInventory $inventory)
    {
        $data = $request->validated();
        $clientCart = isset($data['cart']);
        $sale = $inventory->transaction(function ($settings) use ($request, $data, $inventory, $clientCart) {
            $existing = Sale::where('checkout_key', $data['checkout_key'])->where('cashier_id', $request->user()->id)->first();
            if ($existing) {
                return $existing;
            }
            $sessionCart = $request->session()->get('station_cart', []);
            if (! $clientCart && (! $sessionCart || $request->session()->get('checkout_key') !== $data['checkout_key'])) {
                throw ValidationException::withMessages(['cart' => 'The cart changed. Refresh POS and try again.']);
            }
            $shift = $inventory->shift();
            $cart = $this->checkoutCart($data['cart'] ?? array_map($this->cartInput(...), $sessionCart), $clientCart);
            $subtotal = $this->subtotal($cart);
            $apply = ! empty($data['promotion']) && $settings->promotion;
            $discount = $apply ? $this->discount($subtotal, $settings->discount_percent) : BigDecimal::zero();
            $total = $subtotal->minus($discount);
            if ($clientCart && (! $total->isEqualTo($data['quoted_total']) || (! empty($data['promotion']) && ! $apply))) {
                throw ValidationException::withMessages(['cart' => 'The amount due changed. Review the updated cart before checkout.']);
            }
            $cash = $data['payment_method'] === 'cash';
            $tendered = $cash ? BigDecimal::of($data['amount_tendered']) : $total;
            if ($tendered->isLessThan($total) || $subtotal->isGreaterThan('9999999999.99')) {
                throw ValidationException::withMessages(['amount_tendered' => 'Check the amount tendered and sale total.']);
            }

            $sale = new Sale([
                'receipt_no' => 'OR-'.strtoupper(Str::random(16)), 'shift_id' => $shift->id,
                'cashier_id' => $request->user()->id, 'subtotal' => (string) $subtotal,
                'total' => (string) $total, 'discount_total' => (string) $discount,
                'notes' => $apply ? $settings->promotion.' ('.$settings->discount_percent.'%)' : null,
                'status' => 'completed',
            ]);
            $sale->checkout_key = $data['checkout_key'];
            $sale->save();

            foreach ($cart as $line) {
                $fuel = $line['item_type'] === 'fuel';
                $sale->items()->create($line + [
                    'fuel_tank_id' => $fuel ? $line['item_id'] : null,
                    'lubricant_product_id' => $fuel ? null : $line['item_id'],
                ]);
                $inventory->change($line['item_type'], $line['item_id'], (string) BigDecimal::of($line['qty'])->negated(), 'sale', $sale->receipt_no, $shift);
            }
            $sale->payments()->create([
                'method' => $data['payment_method'], 'amount' => (string) $total,
                'tendered' => $cash ? (string) $tendered : null,
                'change_amount' => (string) $tendered->minus($total),
                'reference_no' => $data['reference_no'] ?? null,
            ]);

            return $sale;
        });

        $sessionKey = $clientCart ? ($data['cart_session_key'] ?? null) : $data['checkout_key'];
        if ($sessionKey !== null && $request->session()->get('checkout_key') === $sessionKey) {
            $request->session()->forget(['station_cart', 'checkout_key']);
        }

        return redirect()->route('pos.receipt', $sale);
    }

    private function cartInput(array $line): array
    {
        $fuel = $line['item_type'] === 'fuel';
        $basis = $line['basis'] ?? ($fuel ? 'liters' : 'packages');
        $amount = $line['amount'] ?? $line['qty'];
        // Older session carts only stored the quoted quantity and total.
        if (! isset($line['basis']) && $fuel && ! BigDecimal::of($line['qty'])->multipliedBy($line['unit_price'])
            ->toScale(2, RoundingMode::HALF_UP)->isEqualTo($line['line_total'])) {
            $basis = 'pesos';
            $amount = $line['line_total'];
        }

        return [
            'type' => $line['item_type'], 'item_id' => $line['item_id'], 'basis' => $basis,
            'amount' => $amount, 'unit_price' => $line['unit_price'], 'pack_size' => $line['pack_size'] ?? null,
        ];
    }

    private function checkoutCart(array $inputs, bool $combineLines): array
    {
        $ids = collect($inputs)->groupBy('type')->map->pluck('item_id');
        $products = [
            'fuel' => FuelTank::where('is_active', true)->whereKey($ids->get('fuel', collect())->all())->get()->keyBy('id'),
            'lubricant' => LubricantProduct::where('is_active', true)->whereKey($ids->get('lubricant', collect())->all())->get()->keyBy('id'),
        ];
        $cart = [];
        $quantities = [];
        foreach ($inputs as $input) {
            $type = $input['type'];
            $id = $input['item_id'];
            $item = $products[$type]->get($id);
            if (! $item) {
                throw ValidationException::withMessages(['cart' => 'A product is no longer available. Review the cart before checkout.']);
            }

            $line = $this->quote($item, $input['basis'], BigDecimal::of($input['amount']), 'cart');
            if (! BigDecimal::of($line['unit_price'])->isEqualTo($input['unit_price'])
                || (($combineLines || isset($input['pack_size'])) && $line['pack_size'] !== ($input['pack_size'] ?? null))) {
                $message = $combineLines ? 'Review the updated cart before checkout.' : 'Remove the product and add it again.';
                throw ValidationException::withMessages(['cart' => "The price or package changed for {$item->name}. {$message}"]);
            }

            $key = $type.':'.$id;
            $qty = ($quantities[$key] ?? BigDecimal::zero())->plus($line['qty']);
            if ($qty->isGreaterThan($type === 'fuel' ? $item->current_liters : $item->current_stock)) {
                throw ValidationException::withMessages(['quantity' => "Available stock was exceeded for {$item->name}."]);
            }
            $quantities[$key] = $qty;

            if ($combineLines && isset($cart[$key])) {
                $line['qty'] = (string) $qty;
                $line['line_total'] = (string) BigDecimal::of($cart[$key]['line_total'])->plus($line['line_total']);
            }
            $cart[$combineLines ? $key : count($cart)] = $line;
        }

        return $cart;
    }

    private function quote(FuelTank|LubricantProduct $item, string $basis, BigDecimal $amount, string $errorKey): array
    {
        $fuel = $item instanceof FuelTank;
        $price = BigDecimal::of($fuel ? $item->price_per_liter : $item->unit_price);
        if ($price->isLessThanOrEqualTo(0) || $price->isGreaterThan('999999.9999')) {
            throw ValidationException::withMessages([$errorKey => "Set a valid selling price for {$item->name}."]);
        }
        if ($fuel === ($basis === 'packages') || (! $fuel && ! $amount->isEqualTo($amount->toScale(0, RoundingMode::DOWN)))) {
            throw ValidationException::withMessages([$errorKey => 'Enter a valid fuel amount or a whole number of packages.']);
        }
        $pesos = $basis === 'pesos';
        $qty = $pesos ? $amount->dividedBy($price, 2, RoundingMode::HALF_UP) : $amount;
        $lineTotal = $pesos ? $amount : $qty->multipliedBy($price)->toScale(2, RoundingMode::HALF_UP);
        if ($qty->isLessThanOrEqualTo(0) || $lineTotal->isLessThanOrEqualTo(0)) {
            throw ValidationException::withMessages([$errorKey => 'Enter a positive sale within available stock.']);
        }

        return [
            'item_type' => $fuel ? 'fuel' : 'lubricant', 'item_id' => $item->id, 'description' => $item->name,
            'qty' => (string) $qty, 'unit' => $fuel ? 'L' : 'pkg', 'pack_size' => $fuel ? null : $item->pack_size,
            'unit_price' => (string) $price, 'line_total' => (string) $lineTotal,
        ];
    }

    public function void(Request $request, Sale $sale, StationInventory $inventory)
    {
        $reason = $request->validate(['reason' => 'required|string|max:500', 'confirmed' => 'accepted'])['reason'];
        $inventory->transaction(function () use ($request, $sale, $inventory, $reason) {
            $sale->refresh();
            $shift = $inventory->shift();
            abort_unless($sale->status === 'completed' && $sale->shift_id == $shift->id && $sale->checkout_key, 409, 'Only a checkout from the open shift can be voided.');
            foreach ($sale->items as $line) {
                $inventory->change($line->item_type, $line->fuel_tank_id ?? $line->lubricant_product_id, $line->qty, 'void', $sale->receipt_no, $shift);
            }
            $sale->update([
                'status' => 'void', 'voided_by' => $request->user()->id, 'voided_at' => now(), 'void_reason' => $reason,
            ]);
        });

        return back()->with('success', 'Sale voided and stock restored.');
    }

    public function printReceipt(Request $request, Sale $sale)
    {
        abort_unless($sale->cashier_id == $request->user()->id || $request->user()->can('report.daily'), 403);

        return view('receipts.thermal', ['sale' => $sale->load('items', 'payments', 'cashier')]);
    }

    private function subtotal(array $cart): BigDecimal
    {
        return array_reduce($cart, fn (BigDecimal $sum, array $line) => $sum->plus($line['line_total']), BigDecimal::of('0.00'));
    }

    private function discount(BigDecimal $subtotal, string|float|int $percent): BigDecimal
    {
        return $subtotal->multipliedBy($percent)->dividedBy(100, 2, RoundingMode::HALF_UP);
    }
}
