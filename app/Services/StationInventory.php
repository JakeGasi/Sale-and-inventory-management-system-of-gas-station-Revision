<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FuelTank;
use App\Models\LubricantProduct;
use App\Models\Shift;
use Brick\Math\BigDecimal;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StationInventory
{
    // Serialize stock events and shift transitions at this single station.
    public function transaction(callable $operation): mixed
    {
        $connection = DB::connection();

        return $connection->transaction(function () use ($connection, $operation) {
            $settings = $connection->table('station_settings')->where('id', 1);
            if ($connection->getDriverName() === 'sqlite') {
                // SQLite needs a write to acquire its lock before reading the station state.
                (clone $settings)->update(['id' => 1]);
            }

            return $operation($settings->lockForUpdate()->firstOrFail());
        }, 3);
    }

    public function shift(): Shift
    {
        return Shift::current() ?? throw ValidationException::withMessages(['shift' => 'Open a station shift first.']);
    }

    public function change(
        string $type,
        int $id,
        string $quantity,
        string $kind,
        string $reference,
        ?Shift $shift,
        ?int $actorId = null,
        ?CarbonInterface $recordedAt = null,
    ): void {
        $item = $type === 'fuel' ? FuelTank::findOrFail($id) : LubricantProduct::findOrFail($id);
        $column = $type === 'fuel' ? 'current_liters' : 'current_stock';
        $before = BigDecimal::of($item->$column);
        $after = $before->plus($quantity);
        if ($after->isNegative() || $after->isGreaterThan($type === 'fuel' ? '9999999999.99' : '2147483647') || ($type === 'fuel' && $after->isGreaterThan($item->capacity_liters))) {
            throw ValidationException::withMessages(['quantity' => "Stock or tank capacity exceeded for {$item->name}."]);
        }

        $item->fill([$column => (string) $after]);
        if ($recordedAt !== null) {
            $item->updated_at = $recordedAt;
        }
        $item->saveQuietly();
        $timestamp = $recordedAt ?? now();
        $ledgerId = DB::table('inventory_entries')->insertGetId([
            'shift_id' => $shift?->id, 'user_id' => $actorId ?? auth()->id(), 'item_type' => $type, 'item_id' => $id,
            'kind' => $kind, 'before_qty' => (string) $before, 'change_qty' => $quantity,
            'after_qty' => (string) $after, 'reference' => $reference,
            'created_at' => $timestamp, 'updated_at' => $timestamp,
        ]);
        $this->audit($kind, $item::class, $id, [$column => (string) $before], [
            $column => (string) $after, 'inventory_entry_id' => $ledgerId, 'reference' => $reference,
        ], $actorId, $recordedAt);
    }

    public function baseline(string $type, int $id): void
    {
        DB::table('inventory_entries')->insert([
            'shift_id' => Shift::current()?->id, 'user_id' => auth()->id(), 'item_type' => $type,
            'item_id' => $id, 'kind' => 'baseline', 'before_qty' => 0, 'change_qty' => 0,
            'after_qty' => 0, 'reference' => 'New inventory item', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function audit(
        string $action,
        string $record,
        int $id,
        array $before,
        array $after,
        ?int $actorId = null,
        ?CarbonInterface $recordedAt = null,
    ): void {
        $audit = new AuditLog([
            'user_id' => $actorId ?? auth()->id(), 'action' => $action, 'model_type' => $record,
            'model_id' => $id, 'old_values' => $before, 'new_values' => $after,
        ]);
        if ($recordedAt !== null) {
            $audit->created_at = $recordedAt;
            $audit->updated_at = $recordedAt;
        }
        $audit->save();
    }
}
