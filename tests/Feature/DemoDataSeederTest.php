<?php

namespace Tests\Feature;

use App\Models\Delivery;
use App\Models\FuelProduct;
use App\Models\FuelTank;
use App\Models\LubricantProduct;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Shift;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoDataSeeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class DemoDataSeederTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'sqlite' || DB::connection()->getDatabaseName() !== ':memory:') {
            throw new RuntimeException('Demo data tests require an in-memory database.');
        }
        $this->artisan('migrate')->assertSuccessful();
    }

    public function test_default_seeding_supports_manual_entry_into_an_empty_station(): void
    {
        $this->seed(DatabaseSeeder::class);
        $this->assertDatabaseCount('users', 0);
        $this->assertDatabaseCount('fuel_tanks', 0);
        $this->assertDatabaseCount('lubricant_products', 0);
        $this->assertDatabaseCount('tank_charts', 0);
        $this->assertDatabaseCount('inventory_entries', 0);

        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $this->actingAs($manager);

        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('salesSummary', fn ($summary) => $summary['count'] === 0 && (float) $summary['total'] === 0.0)
            ->assertSee('No deliveries recorded.');
        $this->get(route('sales.index'))->assertOk()
            ->assertSee('No completed sales in the selected period.');
        $this->get(route('reports.index'))->assertOk()
            ->assertSee('₱0.00')
            ->assertSee('No completed sales in this period.')
            ->assertDontSee('class="station-report-trend"', false)
            ->assertSee('No inventory items are configured.')
            ->assertSee('No transactions in this period.');
        $this->get(route('pos.index'))->assertOk()
            ->assertSee('Open a shift to post sales.')
            ->assertSee('Add fuel or lubricant to start.');
        $this->get(route('shift.index'))->assertOk()->assertSee('No active shifts.');
        $this->get(route('delivery.index'))->assertOk()->assertSee('No deliveries recorded.');
        $this->get(route('tank.readings'))->assertOk()->assertSee('No tank readings recorded.');
        $this->get(route('lubricants.index'))->assertOk()->assertSee('No closing counts recorded.');
        $this->get(route('variance.index'))->assertOk()->assertSee('No variances recorded.');
    }

    public function test_demo_seeding_is_repeatable_and_reconciles_stock_payments_and_shifts(): void
    {
        $grade = FuelProduct::create(['name' => 'Extreme 91', 'product_type' => 'gasoline']);
        $existingTank = $grade->tanks()->create([
            'code' => 'EXISTING-91', 'name' => 'Extreme 91', 'product_type' => 'gasoline',
            'capacity_liters' => '15000.00', 'current_liters' => '8400.00', 'price_per_liter' => '55.00',
        ]);
        $existing = $existingTank->fresh()->getAttributes();

        $this->seed(DemoDataSeeder::class);
        $tables = [
            'fuel_products', 'fuel_tanks', 'lubricant_products', 'inventory_entries', 'deliveries', 'users',
            'shifts', 'sales', 'sale_items', 'payments', 'lubricant_movements', 'lubricant_counts',
            'shift_cash_movements', 'cash_deposits', 'variances', 'audit_logs', 'role_has_permissions', 'model_has_roles',
        ];
        $snapshot = collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()]);

        $this->seed(DemoDataSeeder::class);
        $this->assertSame($snapshot->all(), collect($tables)->mapWithKeys(fn ($table) => [$table => DB::table($table)->count()])->all());
        $this->assertSame($existing, $existingTank->fresh()->getAttributes());
        $this->assertSame(4, FuelProduct::count());
        $this->assertDatabaseCount('dip_readings', 0);
        $this->assertDatabaseCount('tank_charts', 0);
        $manager = User::where('email', 'demo-manager@seaoil.test')->firstOrFail();
        $this->assertTrue($manager->can('report.daily'));

        $this->assertSame(2, Delivery::where('status', 'pending')->where('variance_liters', '!=', 0)->count());
        foreach (Delivery::all() as $delivery) {
            $received = $delivery->receivedLiters();
            $this->assertNotNull($received);
            $this->assertEqualsWithDelta((float) $received - (float) $delivery->invoice_liters, (float) $delivery->variance_liters, .001);
            $this->assertNull($delivery->pre_dip_mm);
            $this->assertNull($delivery->post_dip_mm);
            $this->assertNull($delivery->computed_liters);
            $this->assertSame(['received_liters' => $received], $delivery->measurement_details);
            $posted = DB::table('inventory_entries')->where('kind', 'delivery')->where('reference', $delivery->delivery_no);
            if ($delivery->status === 'approved') {
                $this->assertSame(1, $posted->count());
                $this->assertEquals((float) $received, (float) $posted->value('change_qty'));
            } else {
                $this->assertFalse($posted->exists());
            }
        }
        $tanks = FuelTank::where('code', 'like', 'DEMO-%')->get();
        $products = LubricantProduct::where('sku', 'like', 'DEMO-%')->get();
        $this->assertCount(4, $tanks);
        $this->assertCount(4, $products);
        $this->assertTrue($tanks->contains(fn (FuelTank $tank) => $tank->isLowStock()));
        $this->assertTrue($products->contains(fn (LubricantProduct $product) => $product->isLowStock()));
        foreach (['fuel' => $tanks, 'lubricant' => $products] as $type => $items) {
            foreach ($items as $item) {
                $ledger = DB::table('inventory_entries')->where('item_type', $type)->where('item_id', $item->id)->orderBy('id')->get();
                $this->assertSame('baseline', $ledger->first()->kind);
                $sold = SaleItem::where($type === 'fuel' ? 'fuel_tank_id' : 'lubricant_product_id', $item->id)
                    ->whereHas('sale', fn ($sales) => $sales->completed())->sum('qty');
                $this->assertEqualsWithDelta(-$sold, $ledger->where('kind', 'sale')->sum('change_qty'), .001);
                $balance = (float) $ledger->first()->before_qty;
                foreach ($ledger as $entry) {
                    $this->assertEqualsWithDelta($balance, (float) $entry->before_qty, .001);
                    $balance += (float) $entry->change_qty;
                    $this->assertEqualsWithDelta($balance, (float) $entry->after_qty, .001);
                }
                $this->assertEqualsWithDelta($balance, (float) ($type === 'fuel' ? $item->current_liters : $item->current_stock), .001);
            }
        }
        $this->assertSame(12, Sale::completed()->count());
        $this->assertDatabaseCount('sale_items', 15);
        $this->assertSame(5, DB::table('payments')->distinct()->count('method'));
        foreach (Sale::completed()->with('items', 'payments')->get() as $sale) {
            $this->assertEqualsWithDelta((float) $sale->total, $sale->items->sum('line_total'), .001);
            $this->assertEqualsWithDelta((float) $sale->total, $sale->payments->sum('amount'), .001);
        }
        $this->assertSame(2, Shift::where('status', 'closed')->count());
        foreach (Shift::with('deposits')->get() as $shift) {
            $cash = DB::table('payments')->where('method', 'cash')->whereIn('sale_id', $shift->sales()->completed()->select('id'))->sum('amount');
            $movements = DB::table('shift_cash_movements')->where('shift_id', $shift->id)->sum('amount');
            $expected = (float) $shift->opening_cash + $cash + $movements;
            $this->assertEqualsWithDelta($expected, (float) $shift->expected_cash, .001);
            $this->assertEqualsWithDelta($expected + (float) $shift->cash_variance, (float) $shift->physical_cash, .001);
            $this->assertEqualsWithDelta((float) $shift->physical_cash - (float) $shift->opening_cash, $shift->deposits->sum('amount'), .001);
        }
        $this->assertDatabaseCount('lubricant_counts', 2);
        $this->assertDatabaseCount('cash_deposits', 2);
        $this->assertDatabaseHas('variances', ['variance_type' => 'cash', 'variance_value' => -15]);
        $this->assertDatabaseHas('variances', ['variance_type' => 'lubricant', 'variance_value' => -1]);
        $sale = Sale::where('receipt_no', 'DEMO-OR-01-001')->firstOrFail();
        $this->assertDatabaseHas('audit_logs', ['model_type' => Sale::class, 'model_id' => $sale->id, 'user_id' => $sale->cashier_id]);

        $this->actingAs($manager)->get(route('dashboard'))->assertOk()
            ->assertSee('Low-stock lubricants')->assertSee('DEMO-DLV-02-3');
        $this->get(route('sales.index', ['period' => 'last7']))->assertOk()
            ->assertSee('Showing 1–10 of 12 records')->assertDontSee('DEMO-OR-01-001');
        $this->get(route('sales.index', ['period' => 'last7', 'page' => 2]))->assertOk()
            ->assertSee('Showing 11–12 of 12 records')
            ->assertSee('DEMO-OR-01-001')->assertDontSee('Manila')->assertDontSee('Asia');
    }

    public function test_demo_seeding_rejects_a_production_environment(): void
    {
        $this->app['env'] = 'production';
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('DemoDataSeeder requires a separate local development database');

        $this->app->make(DemoDataSeeder::class)->run();
    }
}
