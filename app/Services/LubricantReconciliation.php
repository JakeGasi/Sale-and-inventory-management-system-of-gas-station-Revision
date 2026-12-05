<?php

namespace App\Services;

use App\Models\LubricantProduct;
use App\Models\SaleItem;
use App\Models\Shift;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class LubricantReconciliation
{
    public function forShift(Shift $shift, Collection $products): Collection
    {
        if ($products->isEmpty()) {
            return collect();
        }

        $productIds = $products->pluck('id');
        $pos = SaleItem::where('item_type', 'lubricant')->whereIn('lubricant_product_id', $productIds)
            ->whereHas('sale', fn ($sales) => $sales->completed()->where('shift_id', $shift->id))
            ->selectRaw('lubricant_product_id, SUM(qty) AS packages')
            ->groupBy('lubricant_product_id')->pluck('packages', 'lubricant_product_id');

        $ledger = DB::table('inventory_entries')->where('item_type', 'lubricant')->whereIn('item_id', $productIds);
        $movements = $ledger->clone()->where('shift_id', $shift->id)->selectRaw(
            'item_id, MIN(id) AS first_entry, SUM(CASE WHEN kind IN (?, ?) THEN change_qty ELSE 0 END) AS received_and_adjusted',
            ['delivery', 'adjustment'],
        )->groupBy('item_id')->get()->keyBy('item_id');
        $opening = $ledger->clone()->whereIn('id', $movements->pluck('first_entry'))->pluck('before_qty', 'item_id');

        return $products->mapWithKeys(function (LubricantProduct $product) use ($shift, $pos, $ledger, $movements, $opening) {
            $id = $product->id;
            $sold = (int) $pos->get($id, 0);
            $openingStock = $opening->get($id);
            if ($openingStock === null && $sold > 0 && $shift->opened_at !== null) {
                $openingStock = $ledger->clone()->where('item_id', $id)->where('created_at', '<', $shift->opened_at)
                    ->latest('id')->value('after_qty');
            }
            if ($openingStock === null && $sold === 0) {
                $openingStock = $product->current_stock;
            }

            return [$id => [
                'pos_quantity' => $sold,
                'expected' => $openingStock === null ? null
                    : (int) $openingStock + (int) ($movements->get($id)?->received_and_adjusted ?? 0) - $sold,
            ]];
        });
    }
}
