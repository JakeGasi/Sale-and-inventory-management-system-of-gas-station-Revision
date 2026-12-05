<?php

namespace Database\Seeders;

use App\Enums\PaymentMethod;
use App\Models\Delivery;
use App\Models\FuelProduct;
use App\Models\FuelTank;
use App\Models\LubricantMovement;
use App\Models\LubricantProduct;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\User;
use App\Services\StationInventory;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DemoDataSeeder extends Seeder
{
    use WithoutModelEvents;

    private const FIRST_SHIFT = 'DEMO-SHIFT-01';

    public function __construct(private readonly StationInventory $inventory) {}

    public function run(): void
    {
        $this->checkDatabase();

        $password = Str::password(20);
        // Commit the whole dataset together. The first shift identifies a completed seed on reruns.
        $seeded = $this->inventory->transaction(function () use ($password) {
            $firstShift = Shift::where('shift_code', self::FIRST_SHIFT)->first();
            if ($firstShift !== null) {
                if ($firstShift->opener?->employee_id !== 'DEMO-CASHIER-AM') {
                    throw new RuntimeException('The reserved first demo shift reference is already in use.');
                }

                return false;
            }

            [$morning, $evening] = $this->availableDays();
            $setup = $morning->setTime(5, 30);
            $manager = $this->staff('MANAGER', 'Mara Santos', 'Immediate Manager', 'morning', $password, $setup);
            $cashierAm = $this->staff('CASHIER-AM', 'Paolo Reyes', 'Cashier', 'morning', $password, $setup);
            $cashierPm = $this->staff('CASHIER-PM', 'Liza Cruz', 'Cashier', 'evening', $password, $setup);
            $attendant = $this->staff('CREW', 'Joel Ramos', 'Pump Attendant', 'morning', $password, $setup);
            $stock = $this->openingStock($manager, $setup);

            $this->seedShift('01', 'morning', $morning->setTime(6, 0), $cashierAm, $manager, $attendant, $stock, [
                ['91', '5000.00', '5000.00', true],
                ['DIESEL', '5000.00', '4975.00', true],
                ['95', '3200.00', '3200.00', true],
            ], [
                [PaymentMethod::Cash, ['91' => '36.50']],
                [PaymentMethod::Card, ['DIESEL' => '74.20']],
                [PaymentMethod::GCash, ['95' => '28.75', 'FS-1L' => '1']],
                [PaymentMethod::Maya, ['97' => '26.75']],
                [PaymentMethod::PriceLOCQ, ['DIESEL' => '42.50']],
                [PaymentMethod::Cash, ['MG-4L' => '1']],
            ]);

            $this->seedShift('02', 'evening', $evening->setTime(14, 0), $cashierPm, $manager, $attendant, $stock, [
                ['95', '2000.00', '2008.50', true],
                ['97', '2500.00', '2482.50', false],
                ['91', '3500.00', '3480.00', false],
            ], [
                [PaymentMethod::Cash, ['91' => '32.00', 'MG-1L' => '1']],
                [PaymentMethod::GCash, ['97' => '45.20']],
                [PaymentMethod::Card, ['DIESEL' => '130.00']],
                [PaymentMethod::Maya, ['95' => '18.60', 'FS-4L' => '1']],
                [PaymentMethod::PriceLOCQ, ['97' => '30.00']],
                [PaymentMethod::Cash, ['MG-4L' => '2']],
            ]);

            return true;
        });

        if ($seeded) {
            $this->command?->info('Demo records created. Choose Last 7 days in Sales to start reviewing recent transactions.');
            $this->command?->line('Demo manager login: demo-manager@seaoil.test');
            $this->command?->line('Temporary password for the new demo accounts: '.$password);
        } else {
            $this->command?->info('Demo records are already present.');
        }
    }

    private function checkDatabase(): void
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $database = $connection->getDatabaseName();
        if (app()->environment('testing') && $driver === 'sqlite' && $database === ':memory:') {
            return;
        }

        if ($driver === 'sqlite') {
            $database = realpath($database) ?: $database;
        }
        $name = $driver === 'sqlite' ? pathinfo($database, PATHINFO_FILENAME) : $database;
        $hosts = (array) $connection->getConfig('host');
        $localTarget = match ($driver) {
            'sqlite' => is_file($database),
            'mysql', 'mariadb' => $hosts !== [] && array_diff($hosts, ['127.0.0.1', 'localhost', '::1']) === [],
            default => false,
        };
        if (! app()->environment('local', 'demo', 'testing') || ! $localTarget
            || ! preg_match('/(?:^|[_-])(?:demo|dev|development|test|testing)$/i', $name)
            || preg_match('/restor|recover|prod|backup/i', $database)) {
            throw new RuntimeException('DemoDataSeeder requires a separate local development database, such as gas_station_demo.');
        }
    }

    private function availableDays(): array
    {
        $dates = [];
        for ($day = CarbonImmutable::yesterday(config('app.station_timezone')); count($dates) < 2; $day = $day->subDay()) {
            if (! Shift::whereDate('shift_date', $day->toDateString())->exists()) {
                $dates[] = $day;
            }
        }

        return array_reverse($dates);
    }

    private function staff(string $code, string $name, string $roleName, string $slot, string $password, CarbonImmutable $at): User
    {
        $role = Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        if ($role->wasRecentlyCreated) {
            foreach (RolePermissionSeeder::defaultRolePermissions()[$roleName] as $permission) {
                $role->givePermissionTo(Permission::findOrCreate($permission, 'web'));
            }
        }

        $user = User::create([
            'employee_id' => 'DEMO-'.$code,
            'name' => $name,
            'email' => 'demo-'.strtolower($code).'@seaoil.test',
            'password' => $password,
            'shift_slot' => $slot,
            'is_active' => true,
        ] + $this->timestamps($at));
        $user->assignRole($role);

        return $user;
    }

    private function openingStock(User $manager, CarbonImmutable $at): array
    {
        $stock = [];
        foreach ([
            ['91', 'Extreme 91', 'gasoline', '16000.00', '4200.00', '2200.00', '58.90'],
            ['95', 'Extreme 95', 'gasoline', '15000.00', '1800.00', '1400.00', '61.35'],
            ['97', 'Extreme 97', 'gasoline', '12000.00', '1260.00', '1200.00', '64.75'],
            ['DIESEL', 'Exceed Diesel', 'diesel', '18000.00', '2500.00', '1800.00', '54.60'],
        ] as [$code, $name, $type, $capacity, $opening, $threshold, $price]) {
            $grade = FuelProduct::firstOrCreate(['name' => $name, 'product_type' => $type], $this->timestamps($at));
            $tank = $grade->tanks()->create([
                'code' => 'DEMO-'.$code, 'name' => $name, 'product_type' => $type, 'capacity_liters' => $capacity,
                'current_liters' => $opening, 'low_stock_threshold' => $threshold, 'price_per_liter' => $price,
            ] + $this->timestamps($at));
            $this->baseline('fuel', $tank, $opening, $manager, $at);
            $stock[$code] = $tank;
        }

        foreach ([
            ['FS-1L', 'SeaOil Fully Synthetic 5W-30', 'fully_synthetic', '1L', 19, 6, '460.00', '330.00'],
            ['FS-4L', 'SeaOil Fully Synthetic 5W-30', 'fully_synthetic', '4L', 7, 3, '1720.00', '1250.00'],
            ['MG-1L', 'SeaOil Multigrade 20W-50', 'multigrade', '1L', 16, 6, '325.00', '230.00'],
            ['MG-4L', 'SeaOil Multigrade 20W-50', 'multigrade', '4L', 5, 3, '1220.00', '880.00'],
        ] as [$sku, $name, $category, $pack, $opening, $threshold, $price, $cost]) {
            $product = LubricantProduct::create([
                'sku' => 'DEMO-'.$sku, 'brand' => 'SeaOil', 'name' => $name, 'category' => $category, 'pack_size' => $pack,
                'current_stock' => $opening, 'low_stock_threshold' => $threshold, 'unit_price' => $price, 'cost_price' => $cost,
            ] + $this->timestamps($at));
            $this->baseline('lubricant', $product, (string) $opening, $manager, $at);
            $stock[$sku] = $product;
        }

        return $stock;
    }

    private function baseline(string $type, FuelTank|LubricantProduct $item, string $opening, User $actor, CarbonImmutable $at): void
    {
        $reference = ($item instanceof FuelTank ? $item->code : $item->sku).'-OPEN';
        DB::table('inventory_entries')->insert([
            'user_id' => $actor->id, 'item_type' => $type, 'item_id' => $item->id, 'kind' => 'baseline',
            'before_qty' => $opening, 'change_qty' => 0, 'after_qty' => $opening, 'reference' => $reference,
        ] + $this->timestamps($at));
        $this->audit('created', $item, $actor, $at, ['reference' => $reference, 'opening_stock' => $opening]);
    }

    private function seedShift(
        string $number,
        string $slot,
        CarbonImmutable $openedAt,
        User $cashier,
        User $manager,
        User $attendant,
        array $stock,
        array $deliveries,
        array $receipts,
    ): void {
        $shift = Shift::create([
            'shift_code' => 'DEMO-SHIFT-'.$number, 'shift_date' => $openedAt->toDateString(), 'slot' => $slot,
            'opened_by' => $cashier->id, 'opened_at' => $openedAt->utc(), 'opening_cash' => '2500.00', 'status' => 'open',
        ] + $this->timestamps($openedAt));
        $this->audit('created', $shift, $cashier, $openedAt, ['shift_code' => $shift->shift_code, 'opening_cash' => $shift->opening_cash]);

        foreach ($deliveries as $index => [$code, $invoice, $received, $approved]) {
            $reference = 'DEMO-DLV-'.$number.'-'.($index + 1);
            $this->delivery($shift, $stock[$code], $manager, $reference, $invoice, $received, $approved, $openedAt->addMinutes(30 + $index * 20));
        }
        if ($slot === 'morning') {
            $this->stockChange($stock['FS-1L'], '12', 'delivery', 'DEMO-LUBE-RECEIPT-01', $shift, $manager, $openedAt->addMinutes(95));
            $this->stockChange($stock['MG-1L'], '10', 'delivery', 'DEMO-LUBE-RECEIPT-02', $shift, $manager, $openedAt->addMinutes(100));
        }

        foreach ($receipts as $index => [$method, $items]) {
            $reference = sprintf('DEMO-OR-%s-%03d', $number, $index + 1);
            $this->sale($shift, $cashier, $reference, $method, $items, $stock, $openedAt->addMinutes(120 + $index * 40));
        }
        if ($slot === 'evening') {
            $this->stockChange($stock['MG-1L'], '-1', 'adjustment', 'DEMO-ADJ-01 Damaged package removed', $shift, $manager, $openedAt->addHours(6));
        }

        $countedAt = $openedAt->addHours(7);
        $this->countLubricant($shift, $stock['MG-4L'], $attendant, $slot === 'evening', $countedAt);
        $this->closeShift($shift, $cashier, $manager, $openedAt->addHours(8));
    }

    private function delivery(
        Shift $shift,
        FuelTank $tank,
        User $manager,
        string $reference,
        string $invoice,
        string $received,
        bool $approved,
        CarbonImmutable $at,
    ): void {
        $difference = BigDecimal::of($received)->minus($invoice);
        $delivery = $shift->deliveries()->create([
            'delivery_no' => $reference, 'fuel_tank_id' => $tank->id,
            'supplier' => 'Davao Fuel Distribution (Demo)', 'po_number' => $reference.'-PO', 'invoice_number' => $reference.'-INV',
            'invoice_liters' => $invoice, 'measurement_details' => ['received_liters' => $received], 'variance_liters' => (string) $difference,
            'status' => $approved ? 'approved' : 'pending', 'delivered_at' => $at->utc(),
            'approved_by' => $approved ? $manager->id : null, 'approved_at' => $approved ? $at->utc() : null,
            'posting_basis' => $approved ? 'received' : null, 'posted_liters' => $approved ? $received : null,
            'notes' => $approved ? 'Posted the received liters on the delivery meter ticket.' : 'Delivery meter ticket differs from the invoice. Awaiting supervisor review.',
        ] + $this->timestamps($at));
        if ($approved) {
            $this->stockChange($tank, $received, 'delivery', $reference, $shift, $manager, $at);
        }
        $this->audit($approved ? 'approved' : 'created', $delivery, $manager, $at, [
            'delivery_no' => $reference, 'invoice_liters' => $invoice, 'received_liters' => $received,
            'posted_liters' => $approved ? $received : null, 'status' => $delivery->status,
        ]);
    }

    private function sale(
        Shift $shift,
        User $cashier,
        string $receipt,
        PaymentMethod $method,
        array $items,
        array $stock,
        CarbonImmutable $at,
    ): void {
        $total = BigDecimal::zero();
        $lines = [];
        foreach ($items as $code => $quantity) {
            $item = $stock[$code];
            $isFuel = $item instanceof FuelTank;
            $price = $isFuel ? $item->price_per_liter : $item->unit_price;
            $lineTotal = BigDecimal::of($quantity)->multipliedBy($price)->toScale(2, RoundingMode::HalfUp);
            $total = $total->plus($lineTotal);
            $lines[$code] = [
                'item_type' => $isFuel ? 'fuel' : 'lubricant', 'fuel_tank_id' => $isFuel ? $item->id : null,
                'lubricant_product_id' => $isFuel ? null : $item->id,
                'description' => $isFuel ? $item->name : $item->name.' ('.$item->pack_size.')',
                'qty' => $quantity, 'unit' => $isFuel ? 'L' : 'pkg', 'unit_price' => $price, 'line_total' => (string) $lineTotal,
            ];
        }
        $sale = $shift->sales()->create([
            'receipt_no' => $receipt, 'checkout_key' => (string) Str::uuid(), 'cashier_id' => $cashier->id,
            'subtotal' => (string) $total, 'total' => (string) $total, 'payment_status' => 'paid', 'status' => 'completed',
        ] + $this->timestamps($at));
        foreach ($lines as $code => $line) {
            $sale->items()->create($line + $this->timestamps($at));
            $this->stockChange($stock[$code], (string) BigDecimal::of($line['qty'])->negated(), 'sale', $receipt, $shift, $cashier, $at);
        }
        $tendered = $method === PaymentMethod::Cash
            ? $total->dividedBy(100, 0, RoundingMode::Ceiling)->multipliedBy(100)
            : null;
        $sale->payments()->create([
            'method' => $method, 'amount' => (string) $total, 'tendered' => $tendered === null ? null : (string) $tendered,
            'change_amount' => $tendered === null ? '0.00' : (string) $tendered->minus($total),
            'reference_no' => $method->isCashless() ? 'PAY-'.$receipt : null,
        ] + $this->timestamps($at));
        $this->audit('created', $sale, $cashier, $at, ['receipt_no' => $receipt, 'total' => (string) $total, 'method' => $method->value]);
    }

    private function stockChange(
        FuelTank|LubricantProduct $item,
        string $quantity,
        string $kind,
        string $reference,
        Shift $shift,
        User $actor,
        CarbonImmutable $at,
    ): void {
        $type = $item instanceof FuelTank ? 'fuel' : 'lubricant';
        $this->inventory->change($type, $item->id, $quantity, $kind, $reference, $shift, $actor->id, $at->utc());
    }

    private function countLubricant(Shift $shift, LubricantProduct $product, User $attendant, bool $short, CarbonImmutable $at): void
    {
        $pos = (int) SaleItem::where('lubricant_product_id', $product->id)
            ->whereHas('sale', fn ($sales) => $sales->completed()->where('shift_id', $shift->id))->sum('qty');
        $crew = $pos + ($short ? 1 : 0);
        LubricantMovement::create([
            'lubricant_product_id' => $product->id, 'movement_type' => 'crew_tally', 'qty' => $crew,
            'reference_type' => 'shift', 'reference_id' => $shift->id, 'user_id' => $attendant->id,
            'notes' => 'Demo end-of-shift tally.',
        ] + $this->timestamps($at->subMinutes(10)));
        $expected = $product->fresh()->current_stock;
        $counts = [
            'shift_id' => $shift->id, 'lubricant_product_id' => $product->id, 'user_id' => $attendant->id,
            'physical' => $expected - ($short ? 1 : 0), 'expected' => $expected, 'crew_quantity' => $crew, 'pos_quantity' => $pos,
            'notes' => $short ? 'One package unaccounted for. Pending supervisor review.' : 'Physical count and sales tally match.',
        ];
        $countId = DB::table('lubricant_counts')->insertGetId($counts + $this->timestamps($at));
        $this->inventory->audit('counted', 'lubricant_count', $countId, [], $counts, $attendant->id, $at->utc());
        if ($short) {
            $variance = $shift->variances()->create([
                'variance_type' => 'lubricant', 'lubricant_product_id' => $product->id,
                'expected_value' => $expected, 'actual_value' => $counts['physical'], 'variance_value' => -1,
                'is_flagged' => true, 'notes' => "Demo count #{$countId}. Crew {$crew}, POS {$pos}.",
            ] + $this->timestamps($at));
            $this->audit('created', $variance, $attendant, $at, ['count_id' => $countId, 'variance_value' => -1]);
        }
    }

    private function closeShift(Shift $shift, User $cashier, User $manager, CarbonImmutable $at): void
    {
        $cashSales = BigDecimal::of($shift->sales()->completed()->join('payments', 'payments.sale_id', '=', 'sales.id')
            ->where('payments.method', 'cash')->sum('payments.amount'));
        $cashPull = $shift->slot === 'evening' ? '-500.00' : '0.00';
        if ($shift->slot === 'evening') {
            $movementAt = $at->subMinutes(25);
            $movement = ['shift_id' => $shift->id, 'user_id' => $manager->id, 'amount' => $cashPull, 'reason' => 'DEMO-CASH-01 Safe drop during peak hours'];
            $movementId = DB::table('shift_cash_movements')->insertGetId($movement + $this->timestamps($movementAt));
            $this->inventory->audit('approved', 'shift_cash_movement', $movementId, [], $movement, $manager->id, $movementAt->utc());
        }
        $expected = BigDecimal::of($shift->opening_cash)->plus($cashSales)->plus($cashPull);
        $variance = $shift->slot === 'evening' ? '-15.00' : '0.00';
        $physical = $expected->plus($variance);
        $closing = [
            'status' => 'closed', 'closed_by' => $cashier->id, 'closed_at' => $at->utc(),
            'expected_cash' => (string) $expected, 'physical_cash' => (string) $physical, 'cash_variance' => $variance,
            'notes' => $shift->slot === 'evening' ? 'Cash count showed a small shortage.' : 'Cash drawer balanced.',
        ];
        $shift->update($closing + ['updated_at' => $at->utc()]);
        $this->audit('closed', $shift, $cashier, $at, $closing);
        if ($shift->slot === 'evening') {
            $record = $shift->variances()->create([
                'variance_type' => 'cash', 'expected_value' => (string) $expected, 'actual_value' => (string) $physical,
                'variance_value' => $variance, 'is_flagged' => true, 'notes' => 'Demo evening drawer shortage.',
            ] + $this->timestamps($at));
            $this->audit('created', $record, $cashier, $at, ['variance_value' => $variance]);
        }
        $depositAt = $at->addMinutes(20);
        $deposit = $shift->deposits()->create([
            'bank_name' => 'Demo Bank', 'reference_no' => str_replace('SHIFT', 'DEP', $shift->shift_code),
            'amount' => (string) $physical->minus($shift->opening_cash), 'deposited_by' => $manager->id,
            'deposited_at' => $depositAt->utc(),
        ] + $this->timestamps($depositAt));
        $this->audit('created', $deposit, $manager, $depositAt, ['reference_no' => $deposit->reference_no, 'amount' => $deposit->amount]);
    }

    private function audit(string $action, Model $record, User $actor, CarbonImmutable $at, array $values): void
    {
        $this->inventory->audit($action, $record::class, $record->getKey(), [], $values, $actor->id, $at->utc());
    }

    private function timestamps(CarbonImmutable $at): array
    {
        return ['created_at' => $at->utc(), 'updated_at' => $at->utc()];
    }
}
