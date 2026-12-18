<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\LubricantProduct;
use App\Models\Shift;
use App\Models\User;
use App\Models\Variance;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ShiftClosingTest extends TestCase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as private beginShiftTestTransaction;
    }

    public function beginDatabaseTransaction(): void
    {
        if (config('database.default') !== 'sqlite' || config('database.connections.sqlite.database') !== ':memory:' || config('database.connections.sqlite.url')) {
            throw new \RuntimeException('Shift closing tests require an isolated in-memory SQLite database.');
        }

        $this->artisan('migrate')->assertSuccessful();
        $this->beginShiftTestTransaction();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    #[DataProvider('acceptedCounts')]
    public function test_cashier_closes_without_physical_lubricant_counts(string $actual, ?string $notes, string $signed, string $status): void
    {
        $cashier = $this->staff('Cashier');
        $shift = $this->openShift($cashier);
        $product = $this->product();

        $this->get(route('shift.index'))->assertOk()->assertSee('data-shift-close="10000.00"', false)
            ->assertSee($cashier->name)->assertSee('Total non-cash sales')->assertSee('Bank deposits (after closing)');
        $this->post(route('shift.close', $shift), ['physical_cash' => $actual, 'notes' => $notes, 'expected_cash' => '1.00'])
            ->assertRedirect()->assertSessionHas('success', 'Shift closed.');

        $shift->refresh();
        $this->assertSame('closed', $shift->status);
        $this->assertSame($cashier->id, $shift->closed_by);
        $this->assertNotNull($shift->closed_at);
        $this->assertSame('10000.00', $shift->expected_cash);
        $this->assertSame($actual, $shift->physical_cash);
        $this->assertSame($signed, $shift->cash_variance);
        $this->assertSame($notes, $shift->notes);
        $this->assertDatabaseHas('shift_lubricant_balances', ['shift_id' => $shift->id, 'lubricant_product_id' => $product->id, 'expected' => 10, 'pos_quantity' => 0]);
        $this->assertDatabaseEmpty('lubricant_counts');
        $this->assertDatabaseEmpty('shift_cash_movements');
        $this->assertSame(10, $product->fresh()->current_stock);

        $audit = AuditLog::where('model_type', Shift::class)->where('model_id', $shift->id)->where('action', 'closed')->sole();
        $this->assertSame($cashier->id, $audit->user_id);
        $this->assertSame($signed, $audit->new_values['cash_variance']);
        $this->get(route('shift.index'))->assertOk()->assertSeeInOrder(['Closed shifts', $shift->shift_code, $status]);
        $this->get(route('lubricants.index', ['shift_id' => $shift->id]))->assertOk()->assertSee('Pending count')->assertDontSee('Matched');

        $this->post(route('shift.close', $shift), ['physical_cash' => $actual, 'notes' => $notes])->assertConflict();
        if ($signed === '0.00') {
            $this->assertDatabaseEmpty('variances');

            return;
        }

        $variance = $shift->variances()->sole();
        $this->assertSame(['10000.00', $actual, $signed, 'open', $notes], [
            $variance->expected_value, $variance->actual_value, $variance->variance_value, $variance->status, $variance->notes,
        ]);
        $this->post(route('variance.review', $variance), ['status' => 'approved', 'reason' => 'Unauthorized'])->assertForbidden();
        $this->post(route('shift.open'), ['slot' => 'evening', 'opening_cash' => '1.00'])->assertSessionHasNoErrors();
        $this->assertNotSame($shift->id, Shift::current()->id);

        $manager = $this->staff('Immediate Manager');
        $this->actingAs($manager)->get(route('variance.index'))->assertOk()
            ->assertSee($shift->shift_code)->assertSee($cashier->name)->assertSee($notes)->assertSee('Pending Review');
        $this->post(route('variance.review', $variance), ['status' => 'approved', 'reason' => 'Verified with the cashier.'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $variance->fresh()->status);
        $this->assertSame($manager->id, $variance->fresh()->approved_by);
        $this->assertSame($signed, $shift->fresh()->cash_variance);
        $this->get(route('variance.index'))->assertOk()->assertSee($notes)->assertSee('Verified with the cashier.');
    }

    public static function acceptedCounts(): array
    {
        return [
            'balanced and no explanation' => ['10000.00', null, '0.00', 'Balanced'],
            'shortage' => ['9500.00', 'Cash borrowed during the shift.', '-500.00', 'Shortage'],
            'excess' => ['10200.00', 'Additional cash found in the final count.', '200.00', 'Excess'],
            'zero actual' => ['0.00', 'Drawer was empty when counted.', '-10000.00', 'Shortage'],
            'one cent short' => ['9999.99', 'The drawer is one cent short.', '-0.01', 'Shortage'],
            'one cent over' => ['10000.01', 'The drawer is one cent over.', '0.01', 'Excess'],
        ];
    }

    #[DataProvider('rejectedCounts')]
    public function test_invalid_closing_leaves_no_records(array $input, string $error): void
    {
        $shift = $this->openShift($this->staff('Cashier'));
        $this->post(route('shift.close', $shift), $input)->assertRedirect()->assertSessionHasErrors($error);
        $this->assertSame('open', $shift->fresh()->status);
        $this->assertDatabaseEmpty('variances');
        $this->assertDatabaseEmpty('shift_lubricant_balances');
        $this->assertDatabaseMissing(AuditLog::class, ['model_type' => Shift::class, 'model_id' => $shift->id, 'action' => 'closed']);
    }

    public static function rejectedCounts(): array
    {
        return [
            'unexplained shortage' => [['physical_cash' => '9500.00'], 'notes'],
            'unexplained excess' => [['physical_cash' => '10200.00'], 'notes'],
            'whitespace only' => [['physical_cash' => '9500.00', 'notes' => " \t\n\u{00A0}\u{200B}"], 'notes'],
            'one cent short' => [['physical_cash' => '9999.99'], 'notes'],
            'one cent over' => [['physical_cash' => '10000.01'], 'notes'],
            'unexplained zero actual' => [['physical_cash' => '0.00'], 'notes'],
            'blank actual' => [['physical_cash' => ''], 'physical_cash'],
            'negative actual' => [['physical_cash' => '-0.01'], 'physical_cash'],
            'too many decimal places' => [['physical_cash' => '9999.999'], 'physical_cash'],
            'nonnumeric' => [['physical_cash' => 'cash'], 'physical_cash'],
        ];
    }

    public function test_only_the_shift_cashier_or_a_supervisor_can_close_it(): void
    {
        $shift = $this->openShift($this->staff('Cashier'));
        $this->actingAs($this->staff('Cashier'))->get(route('shift.index'))->assertOk()->assertDontSee('data-shift-close', false);
        $this->post(route('shift.close', $shift), ['physical_cash' => '10000.00'])->assertForbidden();
        $this->actingAs($this->staff('Pump Attendant'))->post(route('shift.close', $shift), ['physical_cash' => '10000.00'])->assertForbidden();
        $this->assertSame('open', $shift->fresh()->status);

        $head = $this->staff('Station Head');
        $this->actingAs($head)->post(route('shift.close', $shift), ['physical_cash' => '10000.00'])
            ->assertSessionHas('success');
        $this->assertSame($head->id, $shift->fresh()->closed_by);
    }

    public function test_each_station_slot_can_open_multiple_sessions_on_the_same_manila_date(): void
    {
        config(['app.station_timezone' => 'Asia/Manila']);
        $this->travelTo(CarbonImmutable::parse('2026-12-16 17:30:00', 'UTC'));
        $cashier = $this->staff('Cashier');

        foreach (['morning', 'evening'] as $slot) {
            foreach (['001', '002'] as $sequence) {
                $shift = $this->openShift($cashier, '100.00', $slot);
                $this->assertSame('20261217-'.$slot.'-'.$sequence, $shift->shift_code);
                $this->assertSame('2026-12-17', $shift->shift_date->toDateString());
                $this->post(route('shift.close', $shift), ['physical_cash' => '100.00'])->assertSessionHas('success');
            }
        }

        $this->assertSame(4, Shift::where('status', 'closed')->count());
        $this->assertSame(4, Shift::distinct()->count('shift_code'));
        $this->assertDatabaseCount('shifts', 4);
        $this->assertSame(4, AuditLog::where('model_type', Shift::class)->where('action', 'created')->count());
        $this->travel(1)->days();
        $this->assertSame('20261218-morning-001', $this->openShift($cashier)->shift_code);
    }

    public function test_opening_keeps_legacy_codes_and_advances_past_existing_sequence_numbers(): void
    {
        config(['app.station_timezone' => 'Asia/Manila']);
        $this->travelTo(CarbonImmutable::parse('2026-12-17 10:00:00', 'Asia/Manila'));
        $cashier = $this->staff('Cashier');
        $legacy = Shift::create([
            'shift_code' => '20261217-morning', 'shift_date' => '2026-12-17', 'slot' => 'morning',
            'opened_by' => $cashier->id, 'closed_by' => $cashier->id, 'opening_cash' => '150.00',
            'physical_cash' => '150.00', 'expected_cash' => '150.00', 'cash_variance' => '0.00', 'status' => 'closed',
        ]);
        $previous = $legacy->fresh()->getRawOriginal();

        $shift = $this->openShift($cashier);
        $this->assertSame('20261217-morning-002', $shift->shift_code);
        $this->post(route('shift.close', $shift), ['physical_cash' => '10000.00'])->assertSessionHas('success');
        $imported = Shift::create([
            'shift_code' => '20261217-morning-999', 'shift_date' => '2026-12-17', 'slot' => 'morning',
            'opened_by' => $cashier->id, 'status' => 'closed',
        ]);
        $previousImport = $imported->fresh()->getRawOriginal();

        $this->assertSame('20261217-morning-1000', $this->openShift($cashier)->shift_code);
        $this->assertSame($previous, $legacy->fresh()->getRawOriginal());
        $this->assertSame($previousImport, $imported->fresh()->getRawOriginal());
    }

    public function test_only_an_authorized_user_can_open_a_shift_and_an_active_shift_blocks_both_slots(): void
    {
        $this->actingAs($this->staff('Pump Attendant'))
            ->post(route('shift.open'), ['slot' => 'morning', 'opening_cash' => '0'])->assertForbidden();
        $this->assertDatabaseEmpty('shifts');

        $cashier = $this->staff('Cashier');
        $this->actingAs($cashier)->get(route('shift.index'))->assertOk()
            ->assertSee("Open today's shift", false)->assertSee('value="morning"', false)->assertSee('value="evening"', false);
        $shift = $this->openShift($cashier);
        $message = 'An active shift already exists. Please close it before opening a new shift.';
        $this->get(route('shift.index'))->assertOk()
            ->assertSee('class="alert alert-success" role="status">Shift opened.</div>', false)
            ->assertSee('Active shifts')->assertSee($shift->shift_code)
            ->assertDontSee($message)->assertDontSee('name="opening_cash"', false);

        foreach (['morning', 'evening'] as $slot) {
            $this->post(route('shift.open'), ['slot' => $slot, 'opening_cash' => '5.00'])
                ->assertSessionHasErrors(['slot' => $message]);
        }
        $this->assertTrue(Shift::open()->sole()->is($shift));
        $this->assertDatabaseCount('shifts', 1);

        $this->post(route('shift.close', $shift), ['physical_cash' => '10000.00'])->assertSessionHas('success');
        $this->get(route('shift.index'))->assertOk()->assertSee("Open today's shift", false)->assertDontSee($message);
    }

    public function test_pending_counts_use_the_frozen_stock_with_later_sales_and_adjustments(): void
    {
        $this->freezeTime();
        $cashier = $this->staff('Cashier');
        $head = $this->staff('Station Head');
        $shift = $this->openShift($cashier, '100.05');
        $oil = $this->product();
        $other = $this->product('OTHER');
        $count = ['shift_id' => $shift->id, 'lubricant_product_id' => $oil->id];

        $this->actingAs($head)->post(route('lubricants.count'), $count + ['physical' => 10])->assertSessionHas('success');
        $change = ['type' => 'lubricant', 'item_id' => $oil->id, 'reason' => 'Test stock movement'];
        $this->post(route('inventory.adjust'), $change + ['kind' => 'delivery', 'quantity' => 4])->assertSessionHas('success');
        $this->post(route('inventory.adjust'), $change + ['kind' => 'adjustment', 'quantity' => -1])->assertSessionHas('success');
        $this->post(route('shift.movement', $shift), ['amount' => '-5.06', 'reason' => 'Safe drop'])->assertSessionHas('success');

        $this->actingAs($cashier);
        $cashCheckout = $this->sell($oil, 2, 'cash', '50.00');
        $this->sell($oil, 1, 'gcash');
        $voidCheckout = $this->sell($oil, 1, 'cash', '25.00');
        $void = $shift->sales()->where('checkout_key', $voidCheckout['checkout_key'])->sole();
        $this->actingAs($head)->post(route('pos.void', $void), ['reason' => 'Canceled', 'confirmed' => '1'])->assertSessionHas('success');

        $this->actingAs($cashier)->get(route('shift.index'))->assertOk()->assertSee('data-shift-close="135.23"', false)
            ->assertSee('₱40.24')->assertSee('₱20.12')->assertSee('₱-5.06');
        $this->post(route('shift.close', $shift), ['physical_cash' => '135.22', 'notes' => 'One cent short.'])->assertSessionHas('success');
        $this->assertSame('135.23', $shift->fresh()->expected_cash);
        $this->post(route('shift.deposit', $shift), [
            'bank_name' => 'Test Bank', 'reference_no' => 'POST-CLOSE', 'amount' => '35.23',
            'deposited_at' => now(config('app.station_timezone'))->format('Y-m-d\TH:i'),
        ])->assertSessionHas('success');
        $this->assertSame('135.23', $shift->fresh()->expected_cash);

        $sale = $shift->sales()->where('checkout_key', $cashCheckout['checkout_key'])->sole();
        $this->post(route('pos.checkout'), $cashCheckout)->assertRedirect(route('pos.receipt', $sale));
        $this->post(route('pos.checkout'), array_replace($cashCheckout, ['checkout_key' => (string) Str::uuid()]))->assertSessionHasErrors('shift');
        $this->assertSame(3, $shift->sales()->count());

        $originalShift = $shift->fresh()->getRawOriginal();
        $originalBalances = DB::table('shift_lubricant_balances')->where('shift_id', $shift->id)
            ->orderBy('lubricant_product_id')->get()->map(fn ($row) => (array) $row)->all();
        $nextShift = $this->openShift($cashier, '25.00');
        $this->assertSame($shift->shift_date->toDateString(), $nextShift->shift_date->toDateString());
        $this->assertSame($shift->slot, $nextShift->slot);
        $this->assertNotSame($shift->id, $nextShift->id);
        $this->assertSame(10, $oil->fresh()->current_stock);
        $this->assertSame('open', $shift->variances()->where('variance_type', 'cash')->sole()->status);
        $this->sell($oil, 2, 'gcash');
        $this->post(route('lubricants.count'), ['shift_id' => $shift->id, 'lubricant_product_id' => $other->id, 'physical' => 10])->assertForbidden();

        $page = $this->actingAs($head)->get(route('lubricants.index', ['shift_id' => $shift->id]))->assertOk()
            ->assertSee('Recount pending')->assertSee('Pending count')->assertDontSee('Matched');
        $this->assertEquals(2, $page->viewData('closedShifts')->sole()->pending_counts);
        $this->assertDatabaseHas('lubricant_counts', $count + ['expected' => 10, 'physical' => 10, 'pos_quantity' => 0]);
        $this->post(route('lubricants.count'), $count + ['physical' => 9, 'notes' => 'Verified shift-end count'])->assertSessionHas('success');
        $this->assertDatabaseHas('lubricant_counts', $count + ['expected' => 10, 'physical' => 9, 'pos_quantity' => 3]);
        $this->assertDatabaseHas('variances', $count + ['variance_type' => 'lubricant', 'variance_value' => -1, 'status' => 'open']);

        $this->actingAs($this->staff('Pump Attendant'))->post(route('lubricants.count'), [
            'shift_id' => $shift->id, 'lubricant_product_id' => $other->id, 'physical' => 10,
        ])->assertSessionHas('success');
        $page = $this->get(route('lubricants.index', ['shift_id' => $shift->id]))->assertOk()->assertSee('Mismatch')->assertSee('Matched');
        $this->assertEquals(0, $page->viewData('closedShifts')->sole()->pending_counts);
        $this->assertSame(8, $oil->fresh()->current_stock);
        $this->assertSame(3, $shift->sales()->count());
        $this->assertSame('closed', $shift->fresh()->status);
        $this->assertSame($nextShift->id, Shift::current()->id);

        $this->actingAs($head)->post(route('shift.movement', $nextShift), ['amount' => '3.00', 'reason' => 'Extra float'])->assertSessionHas('success');
        $this->actingAs($cashier)->post(route('shift.close', $nextShift), ['physical_cash' => '28.00'])->assertSessionHas('success');
        $this->post(route('shift.deposit', $nextShift), [
            'bank_name' => 'Test Bank', 'reference_no' => 'NEXT-SHIFT', 'amount' => '10.00',
            'deposited_at' => now(config('app.station_timezone'))->format('Y-m-d\TH:i'),
        ])->assertSessionHas('success');

        $this->assertSame($originalShift, $shift->fresh()->getRawOriginal());
        $this->assertSame($originalBalances, DB::table('shift_lubricant_balances')->where('shift_id', $shift->id)
            ->orderBy('lubricant_product_id')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertSame('28.00', $nextShift->fresh()->expected_cash);
        $this->assertSame('40.24', $nextShift->sales()->sole()->payments()->sole()->amount);
        $this->assertSame('35.23', $shift->deposits()->sole()->amount);
        $this->assertSame('10.00', $nextShift->deposits()->sole()->amount);
        $this->assertDatabaseHas('shift_cash_movements', ['shift_id' => $shift->id, 'amount' => -5.06]);
        $this->assertDatabaseHas('shift_cash_movements', ['shift_id' => $nextShift->id, 'amount' => 3]);
        $this->assertDatabaseHas('shift_lubricant_balances', ['shift_id' => $nextShift->id, 'lubricant_product_id' => $oil->id, 'expected' => 8]);
        $this->assertSame(2, Variance::count());

        $this->actingAs($this->staff('Immediate Manager'));
        foreach ([['period' => 'daily', 'date' => $shift->shift_date->toDateString()], ['period' => 'yearly', 'year' => $shift->shift_date->year]] as $filters) {
            $report = $this->get(route('reports.index', $filters))->assertOk()->assertViewHas('count', 3);
            $this->assertEqualsWithDelta(100.60, (float) $report->viewData('total'), .001);
            $this->assertEqualsWithDelta(40.24, (float) $report->viewData('payments')['cash'], .001);
            $this->assertEqualsWithDelta(60.36, (float) $report->viewData('payments')['gcash'], .001);
            $reported = $report->viewData('recent')->getCollection();
            $this->assertCount(3, $reported->modelKeys());
            $this->assertEqualsCanonicalizing([$shift->id, $shift->id, $nextShift->id], $reported->pluck('shift_id')->all());
        }
    }

    private function staff(string $role): User
    {
        return User::factory()->create(['is_active' => true])->assignRole($role);
    }

    private function openShift(User $cashier, string $opening = '10000.00', string $slot = 'morning'): Shift
    {
        $this->actingAs($cashier)->post(route('shift.open'), ['slot' => $slot, 'opening_cash' => $opening])->assertSessionHas('success');

        return Shift::open()->sole();
    }

    private function product(string $sku = 'SHIFT-OIL'): LubricantProduct
    {
        return LubricantProduct::create([
            'sku' => $sku, 'name' => 'Test oil '.$sku, 'category' => 'other', 'pack_size' => '1L', 'unit_price' => '20.12', 'current_stock' => 10,
        ]);
    }

    private function sell(LubricantProduct $product, int $packages, string $method, ?string $tendered = null): array
    {
        $checkout = [
            'checkout_key' => (string) Str::uuid(), 'payment_method' => $method, 'amount_tendered' => $tendered,
            'cart' => [['type' => 'lubricant', 'item_id' => $product->id, 'basis' => 'packages', 'amount' => (string) $packages,
                'unit_price' => $product->unit_price, 'pack_size' => $product->pack_size]],
            'quoted_total' => $packages === 1 ? '20.12' : '40.24',
        ];
        $this->post(route('pos.checkout'), $checkout)->assertSessionHasNoErrors()->assertRedirect();

        return $checkout;
    }
}
