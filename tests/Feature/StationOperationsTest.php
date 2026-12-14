<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Delivery;
use App\Models\DipReading;
use App\Models\FuelProduct;
use App\Models\FuelTank;
use App\Models\LubricantProduct;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\User;
use App\Models\Variance;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StationOperationsTest extends TestCase
{
    use DatabaseTransactions {
        beginDatabaseTransaction as private beginStationTestTransaction;
    }

    public function beginDatabaseTransaction(): void
    {
        $database = config('database.connections.'.config('database.default').'.database');
        if (getenv('STATION_VERIFY_MARIADB') === '1' && config('database.default') !== 'mysql') {
            throw new \RuntimeException('MariaDB verification was requested, but the test is not connected to MariaDB.');
        }
        if (config('database.default') === 'sqlite' && $database === ':memory:') {
            $this->artisan('migrate')->assertSuccessful();
        } elseif (config('database.default') !== 'mysql' || $database !== 'seaoil_upgrade_verify_20261129') {
            throw new \RuntimeException('Station tests require an isolated verification database.');
        }

        $this->beginStationTestTransaction();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_staff_and_audit_pagination_apply_filters_before_selecting_rows(): void
    {
        $manager = User::factory()->create(['is_active' => true, 'name' => 'Pagination Manager'])->assignRole('Immediate Manager');
        $this->actingAs($manager);

        $staffIds = [];
        for ($number = 1; $number <= 12; $number++) {
            $staffIds[] = User::factory()->create(['name' => sprintf('Clerk %% %02d', $number)])->id;
        }
        User::factory()->create(['name' => 'Clerk Extra']);

        $staff = $this->get(route('users.index', ['q' => 'CLERK %']))->assertOk()
            ->assertSee('Showing 1–10 of 12 records');
        $this->assertSame(array_slice($staffIds, 0, 10), $staff->viewData('users')->modelKeys());
        $this->assertSame(14, $staff->viewData('staffSummary')['Total staff']);
        $staffNext = $staff->viewData('users')->nextPageUrl();
        $staff->assertSee($staffNext);
        $staffPageTwo = $this->get($staffNext)->assertOk()->assertSee('Showing 11–12 of 12 records');
        $this->assertSame('CLERK %', $staffPageTwo->viewData('search'));
        $this->assertSame(array_slice($staffIds, 10), $staffPageTwo->viewData('users')->modelKeys());
        $staffPageTwo->assertSee(route('users.index', ['edit' => $staffIds[10], 'q' => 'CLERK %', 'page' => 2]).'#staff-'.$staffIds[10]);
        $this->get(route('users.index', ['q' => 'Unknown member']))->assertOk()
            ->assertSee('No staff accounts match your search.')->assertSee('Showing 0 of 0 records')
            ->assertDontSee('Staff accounts pagination');

        $entry = [
            'user_id' => $manager->id, 'action' => 'pagination_reviewed', 'model_type' => 'stock_count',
            'model_id' => 77, 'created_at' => '2026-12-03 00:00:00',
        ];
        $auditIds = [];
        foreach ($staffIds as $staffId) {
            $auditIds[] = DB::table('audit_logs')->insertGetId($entry + ['new_values' => json_encode(['staff_id' => $staffId])]);
        }
        DB::table('audit_logs')->insert(array_replace($entry, ['model_id' => 78]));
        $filters = ['actor' => 'Pagination Manager', 'action' => $entry['action'], 'record' => 77];
        $audit = $this->get(route('audit.index', $filters))->assertOk()->assertSee('Showing 1–10 of 12 records');
        $auditNext = $audit->viewData('logs')->nextPageUrl();
        $audit->assertSee($auditNext);
        $auditPageTwo = $this->get($auditNext)->assertOk()->assertSee('Showing 11–12 of 12 records');
        $this->assertEquals($filters, $auditPageTwo->viewData('filters'));
        $this->assertSame(array_slice(array_reverse($auditIds), 10), $auditPageTwo->viewData('logs')->modelKeys());
    }

    public function test_sales_and_report_pagination_preserve_full_totals_and_print_rows(): void
    {
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $shift = DB::table('shifts')->insertGetId([
            'shift_code' => 'PAGINATION-SALES', 'shift_date' => '2026-12-03', 'slot' => 'morning', 'opened_by' => $manager->id,
        ]);
        $sale = ['shift_id' => $shift, 'cashier_id' => $manager->id, 'total' => 50, 'created_at' => '2026-12-03 01:00:00'];
        $saleIds = [];
        for ($number = 1; $number <= 12; $number++) {
            $saleId = DB::table('sales')->insertGetId($sale + ['receipt_no' => 'PAGINATION-'.$number]);
            DB::table('payments')->insert(['sale_id' => $saleId, 'method' => 'cash', 'amount' => 50]);
            $saleIds[] = $saleId;
        }
        DB::table('sales')->insert(array_replace($sale, ['receipt_no' => 'PAGINATION-OUTSIDE', 'created_at' => '2026-12-04 01:00:00']));

        $this->actingAs($manager);
        $date = ['date' => '2026-12-03'];
        foreach (['sales.index' => ['date', 'transactions'], 'reports.index' => ['daily', 'recent']] as $route => [$period, $rows]) {
            $first = $this->get(route($route, ['period' => $period] + $date))->assertOk()
                ->assertSee('Showing 1–10 of 12 records');
            $this->assertSame(array_slice(array_reverse($saleIds), 0, 10), $first->viewData($rows)->modelKeys());
            $next = $first->viewData($rows)->nextPageUrl();
            $first->assertSee($next);
            $second = $this->get($next)->assertOk()->assertSee('Showing 11–12 of 12 records')->assertDontSee('PAGINATION-OUTSIDE');
            $this->assertSame(array_slice(array_reverse($saleIds), 10), $second->viewData($rows)->modelKeys());
            $this->assertSame($date['date'], $second->viewData('date'));
            $this->assertSame($period, $second->viewData('period'));
            $this->assertSame(12, $second->viewData('count'));
            $this->assertEquals(600, $second->viewData('total'));
            $this->assertEquals(600, $second->viewData('payments')['cash']);
        }

        $print = $this->get(route('reports.index', ['period' => 'daily', 'print' => 1, 'page' => 2] + $date))
            ->assertOk()->assertDontSee('Report transactions pagination');
        $this->assertSame(array_reverse($saleIds), $print->viewData('recent')->modelKeys());
        $this->assertEquals(600, $print->viewData('total'));
    }

    public function test_shift_and_deposit_pages_are_independent(): void
    {
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $open = DB::table('shifts')->insertGetId([
            'shift_code' => 'PAGINATION-OPEN', 'shift_date' => '2026-12-03', 'slot' => 'morning', 'opened_by' => $manager->id,
        ]);
        $closedIds = [];
        for ($day = 1; $day <= 12; $day++) {
            $closedIds[] = DB::table('shifts')->insertGetId([
                'shift_code' => 'PAGINATION-CLOSED-'.$day, 'shift_date' => sprintf('2026-11-%02d', $day),
                'slot' => 'evening', 'status' => 'closed', 'opened_by' => $manager->id,
            ]);
        }
        $shiftId = $closedIds[0];
        $depositIds = [];
        for ($number = 1; $number <= 12; $number++) {
            $depositIds[] = DB::table('cash_deposits')->insertGetId([
                'shift_id' => $shiftId, 'bank_name' => 'Demo Bank', 'reference_no' => 'DEPOSIT-'.$number,
                'amount' => 50, 'deposited_at' => '2026-11-02 00:00:00', 'deposited_by' => $manager->id,
            ]);
        }

        $this->actingAs($manager);
        $first = $this->get(route('shift.index', ['open_shifts_page' => 1]))->assertOk()
            ->assertSee('Showing 1–10 of 12 records');
        $next = $first->viewData('closedShifts')->nextPageUrl();
        $first->assertSee($next);
        $second = $this->get($next)->assertOk()->assertSee('Showing 11–12 of 12 records');
        $this->assertSame([$open], $second->viewData('openShifts')->modelKeys());
        $this->assertSame(array_slice(array_reverse($closedIds), 10), $second->viewData('closedShifts')->modelKeys());
        $depositsNext = $second->viewData('deposits')[$shiftId]->nextPageUrl();
        $second->assertSee($depositsNext);
        $depositPage = $this->get($depositsNext)->assertOk()->assertSee('DEPOSIT-12');
        $this->assertSame(2, $depositPage->viewData('closedShifts')->currentPage());
        $this->assertSame([$open], $depositPage->viewData('openShifts')->modelKeys());
        $this->assertSame(array_slice($depositIds, 10), $depositPage->viewData('deposits')[$shiftId]->modelKeys());
    }

    public function test_sales_module_matches_reports_and_respects_receipt_access(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-03 10:00:00', 'Asia/Manila'));
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $cashier = User::factory()->create(['is_active' => true])->assignRole('Cashier');
        $shift = DB::table('shifts')->insertGetId([
            'shift_code' => 'SUMMARY-TEST', 'shift_date' => '2026-12-03', 'slot' => 'morning', 'opened_by' => $manager->id,
        ]);
        $receipts = [
            ['LAST-YEAR', '2025-12-31 15:59:59', '15.00', ['cash' => '15.00']],
            ['YEAR', '2025-12-31 16:00:00', '10.00', ['card' => '10.00']],
            ['OLDER', '2026-11-26 15:59:59', '25.00', ['cash' => '25.00']],
            ['WEEK', '2026-11-29 16:00:00', '20.00', ['gcash' => '20.00']],
            ['MONTH', '2026-11-30 16:00:00', '30.00', ['maya' => '30.00']],
            ['YESTERDAY', '2026-12-02 15:59:59', '40.00', ['pricelocq' => '40.00']],
            ['TODAY-SPLIT', '2026-12-02 16:00:00', '101.01', ['cash' => '51.01', 'card' => '50.00']],
            ['TODAY-CASH', '2026-12-02 16:30:00', '20.00', ['cash' => '20.00']],
            ['VOID', '2026-12-03 00:00:00', '999.00', ['cash' => '999.00'], 'void'],
            ['TOMORROW', '2026-12-03 16:00:00', '50.00', ['cash' => '50.00']],
        ];
        $saleIds = [];
        foreach ($receipts as $receipt) {
            [$number, $date, $total, $paymentAmounts] = $receipt;
            $saleId = DB::table('sales')->insertGetId([
                'receipt_no' => 'SUMMARY-'.$number, 'shift_id' => $shift,
                'cashier_id' => $number === 'TODAY-CASH' ? $cashier->id : $manager->id,
                'total' => $total, 'status' => $receipt[4] ?? 'completed', 'created_at' => $date,
            ]);
            $saleIds[$number] = $saleId;
            foreach ($paymentAmounts as $method => $amount) {
                DB::table('payments')->insert(['sale_id' => $saleId, 'method' => $method, 'amount' => $amount]);
            }
        }

        $this->actingAs($manager)->get(route('dashboard'))->assertOk()
            ->assertSee('Tank Levels')->assertSee('Recent deliveries')
            ->assertSee('Sales overview')->assertSee('aria-label="Completed sales chart"', false)
            ->assertSee('₱121.01')->assertSee('2 completed transactions')
            ->assertDontSee('Completed transactions</h2>', false)->assertDontSee('SUMMARY-TODAY-CASH');
        foreach (['daily' => [121.01, 2, 6], 'weekly' => [211.01, 5, 7], 'monthly' => [236.01, 6, 6]] as $period => [$total, $count, $buckets]) {
            $dashboard = $this->get(route('dashboard', ['period' => $period]))->assertOk();
            $this->assertEquals($total, $dashboard->viewData('salesSummary')['total']);
            $this->assertSame($count, $dashboard->viewData('salesSummary')['count']);
            $trend = $dashboard->viewData('trend');
            $this->assertCount($buckets, $trend);
            $this->assertEqualsWithDelta($total, array_sum(array_column($trend, 'total')), .0001);
        }

        $summaries = [];
        foreach (['today' => [121.01, 2], 'week' => [211.01, 5], 'month' => [191.01, 4], 'year' => [246.01, 7]] as $range => [$total, $count]) {
            $sales = $this->get(route('sales.index', ['period' => $range]))->assertOk()
                ->assertSee('Open full sales report')->assertSee('Sales trend')
                ->assertSee('aria-label="Completed sales chart"', false);
            $summary = $sales->original->getData();
            $this->assertEquals($total, $summary['total']);
            $this->assertSame($count, $summary['count']);
            $this->assertSame($count, $summary['transactions']->total());
            $this->assertEqualsWithDelta($total, array_sum(array_column($summary['trend'], 'total')), .0001);
            $summaries[$range] = $summary;
        }
        $this->assertSame('60.51', $summaries['today']['average']);
        $this->assertSame(['SUMMARY-TODAY-CASH', 'SUMMARY-TODAY-SPLIT'], $summaries['today']['transactions']->pluck('receipt_no')->all());
        $this->assertSame($cashier->name, $summaries['today']['transactions']->first()->cashier->name);
        $this->assertCount(7, $summaries['year']['transactions']);
        $this->assertEquals(
            ['cash' => '96.01', 'card' => '60.00', 'gcash' => '20.00', 'maya' => '30.00', 'pricelocq' => '40.00'],
            $summaries['year']['payments']->map(fn ($amount) => number_format($amount, 2))->all(),
        );

        $report = $this->get(route('reports.index'))->assertOk();
        $this->assertEquals($report->viewData('total'), $summaries['today']['total']);
        $this->assertSame($report->viewData('count'), $summaries['today']['count']);
        $this->assertEquals($report->viewData('payments'), $summaries['today']['payments']);
        $this->assertEquals($report->viewData('trendTotals'), $summaries['today']['trendTotals']);
        $this->get(route('sales.index', ['period' => 'date', 'date' => '2026-12-02']))->assertOk()
            ->assertSee('SUMMARY-YESTERDAY')->assertDontSee('SUMMARY-TODAY-SPLIT')
            ->assertViewHas('total', fn ($total) => (float) $total === 40.0);
        $this->get(route('sales.index', ['period' => 'date', 'date' => '2026-11-28']))->assertOk()
            ->assertSee('No completed sales in the selected period.')
            ->assertDontSee('aria-label="Completed sales chart"', false);
        $this->get(route('pos.receipt', $saleIds['TODAY-CASH']))->assertOk()->assertSee('Print receipt');

        $dailyViewer = User::factory()->create(['is_active' => true])->givePermissionTo('report.daily');
        $this->actingAs($dailyViewer)->get(route('sales.index'))->assertOk()->assertDontSee('Year to date')
            ->assertDontSee('aria-label="View receipt', false);
        $this->get(route('sales.index', ['period' => 'year']))->assertForbidden();

        $this->actingAs($cashier)->get(route('sales.index'))->assertOk()->assertSee('SUMMARY-TODAY-CASH')
            ->assertDontSee('SUMMARY-TODAY-SPLIT')->assertDontSee('Open full sales report')
            ->assertViewHas('count', 1)->assertViewHas('total', fn ($total) => (float) $total === 20.0)
            ->assertViewHas('payments', fn ($payments) => (float) $payments['cash'] === 20.0);
        $this->get(route('pos.receipt', $saleIds['TODAY-CASH']))->assertOk();
        $this->get(route('pos.receipt', $saleIds['TODAY-SPLIT']))->assertForbidden();
        $crew = User::factory()->create(['is_active' => true])->assignRole('Pump Attendant');
        $this->actingAs($crew)->get(route('sales.index'))->assertForbidden();
        $this->get(route('dashboard'))->assertForbidden();
        $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00:00', 'Asia/Manila'));
        $this->actingAs($manager)->get(route('dashboard'))->assertOk()
            ->assertViewHas('period', 'weekly')
            ->assertSee('aria-label="Completed sales chart"', false);
        $this->get(route('dashboard', ['period' => 'daily']))->assertOk()
            ->assertViewHas('period', 'daily')
            ->assertSee('No completed sales in the selected period.')
            ->assertDontSee('aria-label="Completed sales chart"', false);
        $this->travelTo(CarbonImmutable::parse('2026-12-15 10:00:00', 'Asia/Manila'));
        $this->get(route('dashboard'))->assertOk()
            ->assertViewHas('period', 'monthly')
            ->assertSee('aria-label="Completed sales chart"', false);
        $this->travelTo(CarbonImmutable::parse('2027-01-05 10:00:00', 'Asia/Manila'));
        $this->get(route('dashboard'))->assertOk()
            ->assertSee('No completed sales in the selected period.')
            ->assertDontSee('aria-label="Completed sales chart"', false);
    }

    public function test_staff_details_and_deactivation_preserve_access_settings_and_history(): void
    {
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $staff = User::factory()->create(['is_active' => true, 'shift_slot' => 'morning'])->assignRole('Cashier');
        $admin = User::factory()->create(['is_active' => true])->assignRole(Role::findOrCreate('System Admin', 'web'));
        $shift = DB::table('shifts')->insertGetId([
            'shift_code' => 'STAFF-TEST', 'shift_date' => '2026-11-30', 'slot' => 'morning', 'opened_by' => $staff->id,
        ]);
        $sale = DB::table('sales')->insertGetId(['receipt_no' => 'STAFF-TEST', 'shift_id' => $shift, 'cashier_id' => $staff->id]);
        $audit = DB::table('audit_logs')->insertGetId(['user_id' => $staff->id, 'action' => 'staff_test', 'model_type' => Sale::class, 'model_id' => $sale]);
        $details = route('users.details.update', $staff);
        $access = route('users.update', $staff);
        $delete = route('users.destroy', $staff);

        $this->actingAs($staff)->patch($details, [])->assertForbidden();
        $this->delete($delete, ['confirmed' => '1'])->assertForbidden();
        $edit = route('users.index', ['edit' => $staff->id]);
        $this->actingAs($manager)->get($edit)
            ->assertOk()->assertSee('Update')->assertSee('Cancel')->assertSee('Save access')->assertSee('Confirm delete');
        $this->patch($details, ['name' => '', 'email' => 'bad-email'])
            ->assertRedirect($edit.'#staff-'.$staff->id)
            ->assertSessionHasErrorsIn('staffDetails', ['name', 'email']);
        $this->patch($details, ['name' => 'Updated Cashier', 'email' => $manager->email])->assertSessionHasErrorsIn('staffDetails', ['email']);
        $this->patch($details, ['name' => 'Updated Cashier', 'email' => $staff->email, 'is_active' => 0])
            ->assertRedirect(route('users.index').'#staff-'.$staff->id);
        $this->patch($details, ['name' => 'Updated Cashier', 'email' => 'updated-cashier@example.test'])->assertRedirect();
        $staff->refresh();
        $this->assertSame('updated-cashier@example.test', $staff->email);
        $this->assertSame('Updated Cashier', $staff->name);
        $this->assertSame('morning', $staff->shift_slot);
        $this->assertTrue($staff->is_active);
        $this->assertTrue($staff->hasRole('Cashier'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'details_updated', 'model_id' => $staff->id, 'user_id' => $manager->id]);

        $this->patch($access, ['role' => ['Cashier', 'Pump Attendant'], 'is_active' => '1'])
            ->assertSessionHasErrors('role');
        $this->patch($access, [
            'role' => 'Pump Attendant', 'shift_slot' => 'evening', 'is_active' => '0',
            'name' => 'Ignored name', 'email' => 'ignored@example.test',
        ])->assertSessionHas('success', 'Staff role, assigned shift, and account status saved.');
        $staff->refresh();
        $this->assertSame(['Pump Attendant'], $staff->getRoleNames()->all());
        $this->assertSame('evening', $staff->shift_slot);
        $this->assertFalse($staff->is_active);
        $this->assertSame('Updated Cashier', $staff->name);
        $this->assertSame('updated-cashier@example.test', $staff->email);
        $this->assertDatabaseHas('audit_logs', ['action' => 'permissions_updated', 'model_id' => $staff->id, 'user_id' => $manager->id]);
        $this->patch($access, ['role' => 'Pump Attendant', 'shift_slot' => 'evening', 'is_active' => '1'])
            ->assertSessionHas('success', 'Staff role, assigned shift, and account status saved.');

        $this->delete($delete)->assertSessionHasErrors(['confirmed' => 'Confirm that you want to deactivate this staff account.']);
        $this->get(route('users.index', ['edit' => $manager->id]))
            ->assertOk()->assertSee('Your account')->assertSee('Last active System Admin')
            ->assertDontSee('id="staff-delete-'.$manager->id.'"', false);
        $this->patch(route('users.details.update', $manager), ['name' => 'Updated Manager', 'email' => $manager->email])
            ->assertRedirect(route('users.index').'#staff-'.$manager->id)
            ->assertSessionHas('success', 'Staff details updated.');
        $this->assertSame('Updated Manager', $manager->fresh()->name);
        $this->assertDatabaseHas('audit_logs', ['action' => 'details_updated', 'model_id' => $manager->id, 'user_id' => $manager->id]);
        $this->delete(route('users.destroy', $manager), ['confirmed' => '1'])->assertForbidden();
        $this->delete(route('users.destroy', $admin), ['confirmed' => '1'])->assertForbidden();
        $this->patch(route('users.update', $admin), ['role' => 'Cashier', 'is_active' => '1'])->assertForbidden();
        $this->delete($delete, ['confirmed' => '1'])->assertSessionHas('success', 'Staff account deactivated.');
        $this->assertFalse($staff->fresh()->is_active);
        $this->assertDatabaseHas('shifts', ['id' => $shift, 'opened_by' => $staff->id]);
        $this->assertDatabaseHas('sales', ['id' => $sale, 'cashier_id' => $staff->id]);
        $this->assertDatabaseHas('audit_logs', ['id' => $audit, 'user_id' => $staff->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'deactivated', 'model_id' => $staff->id, 'user_id' => $manager->id]);
    }

    public function test_staff_manager_can_save_their_own_shift_without_changing_role_or_status(): void
    {
        $manager = User::factory()->create(['is_active' => true, 'shift_slot' => 'evening'])->assignRole('Immediate Manager');
        $staff = User::factory()->create(['is_active' => true, 'shift_slot' => 'Relief'])->assignRole('Cashier');
        $access = route('users.update', $manager);
        $this->actingAs($manager)->get(route('users.index'))->assertOk()
            ->assertSee('name="shift_slot" form="staff-access-'.$manager->id.'"', false)
            ->assertSee('<option value="evening" selected>Evening</option>', false)
            ->assertSee('<option value="Relief" selected>Relief</option>', false);

        $this->patch($access, ['shift_slot' => 'morning'])->assertSessionHas('success', 'Your assigned shift was saved.');
        $this->assertSame('morning', $manager->fresh()->shift_slot);
        $this->patch($access, ['shift_slot' => 'evening', 'role' => 'Cashier'])->assertForbidden();
        $this->patch($access, ['shift_slot' => 'evening', 'is_active' => '0'])->assertForbidden();
        $manager->refresh();
        $this->assertSame('morning', $manager->shift_slot);
        $this->assertSame(['Immediate Manager'], $manager->getRoleNames()->all());
        $this->assertTrue($manager->is_active);

        $this->patch($access, ['shift_slot' => ''])->assertSessionHas('success', 'Your assigned shift was saved.');
        $this->assertNull($manager->fresh()->shift_slot);
        $this->assertDatabaseHas('audit_logs', ['action' => 'permissions_updated', 'model_id' => $manager->id, 'user_id' => $manager->id]);
        $this->actingAs($staff)->patch(route('users.update', $staff), ['shift_slot' => 'morning'])->assertForbidden();
        $this->assertSame('Relief', $staff->fresh()->shift_slot);
    }

    public function test_approved_variance_reversal_preserves_approval_and_opens_one_corrected_review(): void
    {
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $head = User::factory()->create(['is_active' => true])->assignRole('Station Head');
        $admin = User::factory()->create(['is_active' => true])->assignRole(Role::findOrCreate('System Admin', 'web'));
        $original = Variance::create([
            'variance_type' => 'cash', 'expected_value' => 100, 'actual_value' => 90, 'variance_value' => -10,
            'status' => 'open', 'notes' => 'Original reconciliation.',
        ]);
        $review = ['status' => 'approved', 'reason' => 'Original approval'];
        $this->actingAs($head)->post(route('variance.review', $original), $review)->assertSessionHasNoErrors();
        $original->refresh();
        $snapshot = $original->getAttributes();
        $reverse = route('variance.reverse', $original);
        $void = ['action' => 'voided', 'reason' => 'Wrong initial decision'];
        $this->post($reverse, $void + ['confirmed' => '1'])->assertForbidden();
        $this->actingAs($manager)->post($reverse, $void)->assertSessionHasErrors('confirmed');
        $this->post($reverse, ['action' => 'reopened', 'reason' => '   '])->assertSessionHasErrors('reason');
        $this->assertSame(1, Variance::count());

        $this->actingAs($admin)->post($reverse, $void + ['confirmed' => '1'])->assertSessionHasNoErrors();
        $this->assertSame($snapshot, $original->fresh()->getAttributes());
        $event = $original->reversal()->sole();
        $this->assertSame($admin->id, $event->user_id);
        $this->assertNotNull($event->created_at);
        $this->assertSame($void['reason'], $event->reason);
        $this->assertDatabaseHas('audit_logs', [
            'model_type' => Variance::class, 'model_id' => $original->id, 'action' => 'voided', 'user_id' => $admin->id,
        ]);
        $this->post($reverse, $void + ['confirmed' => '1'])->assertConflict();
        $this->assertSame(2, Variance::count());
        $this->get(route('variance.index'))->assertOk()->assertSee('Voided')->assertSee('Submit corrected review');

        $replacement = Variance::findOrFail($event->replacement_id);
        $this->assertSame('open', $replacement->status);
        $this->assertNull($replacement->approved_by);
        $this->assertSame($original->variance_value, $replacement->variance_value);
        $this->post(route('variance.review', $replacement), ['status' => 'approved', 'reason' => 'Corrected decision'])
            ->assertSessionHasNoErrors();
        $this->actingAs($manager)->post(route('variance.reverse', $replacement), [
            'action' => 'reopened', 'reason' => 'Further supporting evidence',
        ])->assertSessionHasNoErrors();
        $this->get(route('variance.index'))->assertOk()->assertSee('Reopened');
    }

    public function test_tank_previews_show_blocked_combined_dips_and_isolate_the_defense_example(): void
    {
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $operator = User::factory()->create(['is_active' => true])->assignRole('Operator');
        FuelTank::create(['code' => 'T-01', 'name' => 'Extreme 91', 'product_type' => 'gasoline', 'capacity_liters' => '500.00']);
        $tank = FuelTank::create([
            'code' => 'T-04', 'name' => 'Exceed Diesel', 'product_type' => 'diesel',
            'capacity_liters' => '2000.00', 'current_liters' => '600.00',
        ]);
        $this->actingAs($manager)->post(route('shift.open'), ['slot' => 'morning', 'opening_cash' => '0'])->assertSessionHasNoErrors();
        $this->post(route('inventory.chart', $tank), [
            'reference' => 'Demo-T04-Chart', 'method' => 'mean', 'interpolate' => 0, 'confirmed' => 1,
            'points' => "0,0\n100,50\n200,100\n300,150",
        ])->assertSessionHasNoErrors();
        $savedChart = $tank->fresh()->calibration;
        $reading = ['fuel_tank_id' => $tank->id, 'reading_type' => 'opening', 'readings' => [100, 200, 100]];

        $this->get(route('inventory.index'))->assertOk()
            ->assertSee('Saved chart coverage for T-04')->assertSee('0–300 mm')
            ->assertSee('The chart maps up to 150.00 L for a 2,000.00 L tank.')
            ->assertSee('Needs a chart')->assertSee('mm,liters');
        $this->get(route('tank.readings'))->assertOk()
            ->assertSee('Physical dip 1 (mm)')->assertSee('The combined dip must match a depth listed on the saved chart.')
            ->assertSee('Conversion simulation')->assertSee('66.67 L');

        $this->from(route('tank.readings'))->post(route('tank.calculate'), $reading)
            ->assertRedirect(route('tank.readings').'#tank-volume-calculation')
            ->assertSessionHasErrors('readings')
            ->assertSessionHas('tank_preview.combined_mm', '400/3');
        $this->get(route('tank.readings'))->assertOk()
            ->assertSeeInOrder(['Combined dip before conversion', '133.33 mm', 'Exact points only.', 'requires unapproved interpolation.'])
            ->assertDontSee('Preview volume');
        $this->post(route('tank.readings.store'), $reading)->assertSessionHasErrors('readings');

        $this->post(route('tank.calculate'), array_replace($reading, ['readings' => [100, 100, 100]]))
            ->assertSessionHasNoErrors()->assertSessionHas('tank_preview.liters', '50.00');
        $this->actingAs($operator)->get(route('tank.readings'))->assertOk()
            ->assertSee('Conversion simulation')->assertDontSee('Save physical reading');
        $this->post(route('tank.calculate'), $reading)->assertForbidden();

        $this->assertDatabaseCount('dip_readings', 0);
        $this->assertDatabaseCount('variances', 0);
        $this->assertDatabaseCount('inventory_entries', 0);
        $this->assertDatabaseCount('deliveries', 0);
        $this->assertDatabaseCount('tank_charts', 4);
        $this->assertSame($savedChart, $tank->fresh()->calibration);
        $this->assertSame('600.00', $tank->fresh()->current_liters);
        $this->assertSame('2000.00', $tank->fresh()->capacity_liters);
    }

    public function test_station_workflow_reconciles_sales_stock_and_cash(): void
    {
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $cashier = User::factory()->create(['is_active' => true])->assignRole('Cashier');
        $crew = User::factory()->create(['is_active' => true])->assignRole('Pump Attendant');
        $tank = FuelTank::create([
            'code' => 'TEST', 'name' => 'Test Fuel', 'product_type' => 'gasoline', 'capacity_liters' => 200,
            'current_liters' => 100, 'low_stock_threshold' => 99, 'price_per_liter' => 53,
        ]);
        $product = LubricantProduct::create([
            'sku' => 'TEST-1L', 'name' => 'Test Lubricant', 'category' => 'other', 'pack_size' => '1L',
            'unit_price' => 20, 'current_stock' => 5, 'low_stock_threshold' => 5,
        ]);

        $this->get(route('login'))->assertOk()->assertSee('Station sign-in');
        $this->post(route('login'), ['email' => $cashier->email, 'password' => 'password'])->assertRedirect(route('pos.index'));
        $this->assertAuthenticatedAs($cashier);
        $this->get(route('pos.index'))->assertOk()->assertSee('POS Terminal')->assertDontSee('Manage Staff');
        $this->post(route('shift.open'), ['slot' => 'morning', 'opening_cash' => '100'])->assertRedirect();
        $shift = Shift::current();
        $this->post(route('shift.open'), ['slot' => 'evening', 'opening_cash' => 0])->assertSessionHasErrors('slot');

        $reading = ['fuel_tank_id' => $tank->id, 'reading_type' => 'opening', 'readings' => [101, 99, 100]];
        $this->actingAs($crew)->post(route('tank.calculate'), $reading)->assertSessionHasErrors('readings');
        $this->post(route('inventory.adjust'), [])->assertForbidden();

        $this->actingAs($manager)->post(route('inventory.chart', $tank), [
            'reference' => 'TEST ONLY', 'method' => 'median', 'interpolate' => 0,
            'confirmed' => 1, 'points' => "0,0\n99,97\n100,98\n110,108\n200,200",
        ])->assertSessionHasNoErrors();
        $this->actingAs($crew)->post(route('tank.calculate'), $reading)->assertSessionHas('success');
        $this->assertSame(0, DipReading::count());
        $this->post(route('tank.readings.store'), $reading)->assertSessionHasNoErrors();
        $this->assertSame('98.00', DipReading::sole()->liters);
        $this->assertSame('100.00', $tank->fresh()->current_liters);
        $this->assertSame('-2.00', Variance::sole()->variance_value);
        $this->assertSame($crew->id, DipReading::sole()->recorded_by);
        $this->assertSame(5, $product->fresh()->current_stock);
        $this->post(route('pos.checkout'), [])->assertForbidden();

        $this->actingAs($cashier);
        $this->post(route('pos.cart'), ['type' => 'fuel', 'item_id' => $tank->id, 'basis' => 'pesos', 'amount' => '100.00'])->assertSessionHasNoErrors();
        $checkout = ['checkout_key' => session('checkout_key'), 'payment_method' => 'cash', 'amount_tendered' => '99'];
        $this->post(route('pos.checkout'), $checkout)->assertSessionHasErrors('amount_tendered');
        $this->assertSame('100.00', $tank->fresh()->current_liters);
        $checkout['amount_tendered'] = '120';
        $this->post(route('pos.checkout'), $checkout)->assertRedirect();
        $sale = Sale::sole();
        $this->post(route('pos.checkout'), $checkout)->assertRedirect(route('pos.receipt', $sale));
        $this->assertSame(1, Sale::count());
        $this->assertSame('98.11', $tank->fresh()->current_liters);
        $this->assertSame('100.00', $sale->total);
        $this->assertSame($cashier->id, $sale->cashier_id);
        $this->get(route('pos.receipt', $sale))->assertOk();

        $this->post(route('pos.cart'), ['type' => 'lubricant', 'item_id' => $product->id, 'amount' => '1'])->assertSessionHasNoErrors();
        $this->post(route('pos.checkout'), ['checkout_key' => session('checkout_key'), 'payment_method' => 'gcash'])->assertRedirect();
        $this->assertSame(4, $product->fresh()->current_stock);

        $this->actingAs($manager);
        foreach (['dashboard', 'sales.index', 'inventory.index', 'delivery.index', 'tank.readings', 'shift.index', 'lubricants.index', 'reports.index', 'variance.index', 'audit.index', 'users.index', 'station.settings'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $this->get(route('dashboard'))->assertSee('Low stock')->assertDontSee($sale->receipt_no);
        $this->get(route('sales.index'))->assertSee('120.00')->assertSee($sale->receipt_no)->assertSee('Sales trend');
        foreach (['today' => 6, 'last7' => 7, 'last30' => 6] as $period => $buckets) {
            $sales = $this->get(route('sales.index', ['period' => $period]))->assertOk()->assertViewHas('period', $period);
            $this->assertCount($buckets, $sales->viewData('trend'));
            $this->assertSame(120.0, (float) array_sum(array_column($sales->viewData('trend'), 'total')));
        }
        $this->actingAs($cashier)->get(route('station.settings'))->assertForbidden();
        $this->actingAs($manager);
        $this->get(route('reports.index', ['period' => 'yearly']))->assertOk()->assertSee('120.00')->assertSee('98.11');
        $this->post(route('shift.movement', $shift), ['amount' => '-10', 'reason' => 'TEST withdrawal'])->assertSessionHasNoErrors();

        $this->post(route('delivery.store'), [
            'delivery_no' => 'TEST-D1', 'fuel_tank_id' => $tank->id, 'supplier' => 'Test supplier',
            'invoice_liters' => '12', 'received_liters' => '10.25', 'delivered_at' => now('Asia/Manila')->format('Y-m-d\TH:i'),
            'pre' => [100, 100, 100], 'post' => [110, 110, 110],
        ])->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertOk()->assertSee('TEST-D1')->assertSee('Test supplier')->assertViewHas('todayDeliveries', 1);
        $delivery = Delivery::sole();
        $this->assertNull($delivery->computed_liters);
        $this->assertSame('10.25', $delivery->receivedLiters());
        $this->assertSame('-1.75', $delivery->variance_liters);
        $this->assertSame('98.11', $tank->fresh()->current_liters);
        $this->post(route('delivery.post', $delivery), ['basis' => 'received', 'notes' => 'TEST approval'])->assertSessionHasNoErrors();
        $this->post(route('delivery.post', $delivery), ['basis' => 'received', 'notes' => 'TEST duplicate'])->assertConflict();
        $this->assertSame('108.36', $tank->fresh()->current_liters);
        $this->assertEquals(10.25, $delivery->fresh()->posted_liters);
        $this->get(route('reports.index'))->assertSee('108.36');

        $this->actingAs($crew)->post(route('lubricants.count'), ['lubricant_product_id' => $product->id, 'physical' => 3])->assertSessionHasNoErrors();
        $count = DB::table('lubricant_counts')->first();
        $this->assertEquals([0, 1, 4, 3], [$count->crew_quantity, $count->pos_quantity, $count->expected, $count->physical]);
        $this->assertDatabaseHas('variances', [
            'shift_id' => $shift->id, 'lubricant_product_id' => $product->id,
            'expected_value' => 4, 'actual_value' => 3, 'variance_value' => -1,
        ]);
        $this->get(route('lubricants.index'))->assertOk()
            ->assertSee('Count history')->assertSee('Mismatch');
        $this->get(route('reports.index'))->assertForbidden();

        $this->actingAs($cashier)->post(route('shift.close', $shift), ['physical_cash' => 189, 'notes' => 'TEST shortage'])->assertSessionHasNoErrors();
        $this->assertSame('190.00', $shift->fresh()->expected_cash);
        $this->assertSame('-1.00', $shift->fresh()->cash_variance);
        $this->get(route('shift.index'))->assertOk()->assertSee('GCash');
    }

    public function test_lubricant_count_history_uses_completed_pos_sales_without_manual_tallies(): void
    {
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $cashier = User::factory()->create(['is_active' => true])->assignRole('Cashier');
        $crew = User::factory()->create(['is_active' => true])->assignRole('Pump Attendant');
        $oil = LubricantProduct::create([
            'sku' => 'MOTO-1L', 'name' => 'Motorcycle Oil', 'category' => '4t_motorcycle',
            'pack_size' => '1L', 'current_stock' => 17, 'unit_price' => '150.00',
        ]);
        $large = LubricantProduct::create([
            'sku' => 'MOTO-4L', 'name' => 'Motorcycle Oil', 'category' => '4t_motorcycle',
            'pack_size' => '4L', 'current_stock' => 8, 'unit_price' => '500.00',
        ]);
        $previous = Shift::create([
            'shift_code' => 'PREVIOUS-OIL', 'shift_date' => today()->subDay()->toDateString(), 'slot' => 'morning',
            'opened_by' => $cashier->id, 'status' => 'closed',
        ]);
        $previous->sales()->create(['receipt_no' => 'PREVIOUS-OIL-SALE', 'cashier_id' => $cashier->id, 'status' => 'completed'])
            ->items()->create(['item_type' => 'lubricant', 'lubricant_product_id' => $oil->id, 'description' => 'Motorcycle Oil', 'qty' => 3, 'unit_price' => 150, 'line_total' => 450]);
        DB::table('lubricant_counts')->insert([
            'shift_id' => $previous->id, 'lubricant_product_id' => $large->id, 'user_id' => $manager->id,
            'expected' => 8, 'physical' => 8, 'pos_quantity' => 0, 'crew_quantity' => 5, 'notes' => 'Previous shift checked',
        ]);

        $this->actingAs($manager)->post(route('shift.open'), ['slot' => 'morning', 'opening_cash' => 100])->assertSessionHasNoErrors();
        $shift = Shift::current();
        $oneLiter = ['shift_id' => $shift->id, 'lubricant_product_id' => $oil->id];
        $legacyTally = DB::table('lubricant_movements')->insertGetId([
            'reference_type' => 'shift', 'reference_id' => $shift->id, 'lubricant_product_id' => $oil->id,
            'movement_type' => 'crew_tally', 'qty' => 9, 'user_id' => $crew->id,
        ]);
        $this->post('/lubricants/tallies', $oneLiter + ['qty' => 4])->assertNotFound();
        foreach (['delivery' => 3, 'adjustment' => -2] as $kind => $amount) {
            $this->post(route('inventory.adjust'), [
                'type' => 'lubricant', 'item_id' => $oil->id, 'kind' => $kind, 'quantity' => $amount, 'reason' => 'Recorded stock movement',
            ])->assertSessionHasNoErrors();
        }

        $this->actingAs($cashier);
        $this->post(route('pos.cart'), ['type' => 'lubricant', 'item_id' => $oil->id, 'amount' => '4'])->assertSessionHasNoErrors();
        $this->post(route('pos.cart'), ['type' => 'lubricant', 'item_id' => $large->id, 'amount' => '2'])->assertSessionHasNoErrors();
        $this->post(route('pos.checkout'), ['checkout_key' => session('checkout_key'), 'payment_method' => 'cash', 'amount_tendered' => 1600])
            ->assertSessionHasNoErrors();
        $this->post(route('pos.cart'), ['type' => 'lubricant', 'item_id' => $oil->id, 'amount' => '1'])->assertSessionHasNoErrors();
        $this->post(route('pos.checkout'), ['checkout_key' => session('checkout_key'), 'payment_method' => 'cash', 'amount_tendered' => 150])
            ->assertSessionHasNoErrors();
        $void = $shift->sales()->latest('id')->firstOrFail();
        $this->actingAs($manager)->post(route('pos.void', $void), ['reason' => 'Canceled before pickup', 'confirmed' => '1'])
            ->assertSessionHasNoErrors();

        $this->actingAs($crew)->post(route('lubricants.count'), $oneLiter + ['physical' => 14, 'notes' => 'approved'])
            ->assertSessionHasNoErrors();
        $this->assertSame(0, Variance::where('shift_id', $shift->id)->count());
        $page = $this->get(route('lubricants.index'))->assertOk()
            ->assertSee('Shift-end count')
            ->assertSeeInOrder(['Count history', 'Shift ID', 'Product', 'POS sales (packages)',
                'Expected packages', 'Physical packages', 'Status', 'Explanation'])
            ->assertSee('Matched')->assertDontSee('Mismatch')
            ->assertSee('Previous shift checked')->assertSee('>approved<', false)
            ->assertDontSee('Crew tally')->assertDontSee('Crew entries')
            ->assertDontSee('name="qty"', false)->assertDontSee('/lubricants/tallies', false);
        $rows = $page->viewData('counts')->keyBy('lubricant_product_id');
        $this->assertCount(2, $rows);
        $this->assertEquals([4, 14, 14], [
            $rows[$oil->id]->pos_quantity, $rows[$oil->id]->expected, $rows[$oil->id]->physical,
        ]);
        $this->assertEquals([0, 8, 8], [
            $rows[$large->id]->pos_quantity, $rows[$large->id]->expected, $rows[$large->id]->physical,
        ]);

        $this->post(route('lubricants.count'), ['shift_id' => $previous->id, 'lubricant_product_id' => $oil->id, 'physical' => 14])->assertConflict();
        $this->assertDatabaseHas('lubricant_movements', ['id' => $legacyTally, 'qty' => 9]);
        $this->assertDatabaseHas('lubricant_counts', ['shift_id' => $previous->id, 'lubricant_product_id' => $large->id, 'crew_quantity' => 5]);
        $this->assertSame(14, $oil->fresh()->current_stock);
    }

    public function test_deliveries_post_actual_liters_without_a_chart_and_keep_dips_as_optional_records(): void
    {
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $tank = FuelTank::create([
            'code' => 'CHARTLESS', 'name' => 'Extreme91', 'product_type' => 'gasoline',
            'capacity_liters' => '200.00', 'current_liters' => '100.00', 'price_per_liter' => '53.00',
        ]);
        $this->actingAs($manager)->post(route('shift.open'), ['slot' => 'morning', 'opening_cash' => '100.00'])->assertSessionHasNoErrors();
        $this->get(route('delivery.index'))->assertOk()->assertSee('No validated chart')
            ->assertSee('Inventory still uses actual received delivery liters and completed POS sales.')
            ->assertDontSee('Conversion unavailable');
        $details = [
            'delivery_no' => 'TEST-CHARTLESS', 'fuel_tank_id' => $tank->id, 'supplier' => 'Test supplier',
            'invoice_liters' => '50.00', 'delivered_at' => now(config('app.station_timezone'))->format('Y-m-d\TH:i'),
        ];
        $this->post(route('delivery.store'), $details)->assertSessionHasErrors('received_liters');
        $this->post(route('delivery.store'), $details + ['received_liters' => '0'])->assertSessionHasErrors('received_liters');
        $this->post(route('delivery.store'), $details + ['received_liters' => '47.25'])->assertSessionHasNoErrors();
        $delivery = Delivery::sole();
        $this->assertSame(['received_liters' => '47.25'], $delivery->measurement_details);
        $this->assertNull($delivery->pre_liters);
        $this->assertNull($delivery->post_liters);
        $this->assertSame('100.00', $tank->fresh()->current_liters);
        $review = route('delivery.post', $delivery);
        $this->post($review, ['basis' => 'declared', 'notes' => 'Use invoice'])->assertSessionHasErrors('basis');
        $this->post($review, ['basis' => 'received', 'notes' => 'Receipt verified'])->assertSessionHasNoErrors();
        $this->assertSame('147.25', $tank->fresh()->current_liters);
        $this->assertDatabaseHas('inventory_entries', [
            'kind' => 'delivery', 'reference' => 'TEST-CHARTLESS', 'change_qty' => 47.25,
        ]);

        $this->post(route('pos.cart'), ['type' => 'fuel', 'item_id' => $tank->id, 'basis' => 'liters', 'amount' => '9.50'])
            ->assertSessionHasNoErrors();
        $this->post(route('pos.checkout'), ['checkout_key' => session('checkout_key'), 'payment_method' => 'cash', 'amount_tendered' => '600'])
            ->assertSessionHasNoErrors();
        $this->post(route('inventory.adjust'), ['type' => 'fuel', 'item_id' => $tank->id, 'quantity' => '-2.25', 'reason' => 'Approved correction', 'kind' => 'adjustment'])
            ->assertSessionHasNoErrors();
        $this->assertSame('135.50', $tank->fresh()->current_liters);

        $this->post(route('delivery.store'), array_replace($details, [
            'delivery_no' => 'TEST-OPTIONAL-DIPS', 'received_liters' => '12.00',
            'pre' => [0, '', 110], 'post' => ['', '', ''],
        ]))->assertSessionHasNoErrors();
        $withDips = Delivery::where('delivery_no', 'TEST-OPTIONAL-DIPS')->firstOrFail();
        $this->assertSame(['received_liters' => '12.00', 'pre' => ['readings' => [0, null, 110]]], $withDips->measurement_details);
        $this->get(route('delivery.index'))->assertOk()->assertSee('0, 110 mm');
        $this->assertSame('135.50', $tank->fresh()->current_liters);
        $this->assertDatabaseCount('dip_readings', 0);
    }

    public function test_older_delivery_requires_actual_liters_to_approve_and_keeps_its_measurement_record(): void
    {
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $tank = FuelTank::create([
            'code' => 'OLDER', 'name' => 'Extreme91', 'product_type' => 'gasoline',
            'capacity_liters' => '200.00', 'current_liters' => '100.00',
        ]);
        $this->actingAs($manager)->post(route('shift.open'), ['slot' => 'morning', 'opening_cash' => '100.00'])->assertSessionHasNoErrors();
        $historical = ['pre' => ['readings' => [100, 100, 100], 'liters' => '100.00']];
        $delivery = new Delivery([
            'delivery_no' => 'TEST-OLDER', 'shift_id' => Shift::current()->id, 'fuel_tank_id' => $tank->id,
            'supplier' => 'Older supplier', 'invoice_liters' => '50.00', 'computed_liters' => '48.50', 'variance_liters' => '-1.50',
        ]);
        $delivery->measurement_details = $historical;
        $delivery->save();
        $review = route('delivery.post', $delivery);
        $this->get(route('delivery.index'))->assertOk()->assertSee('Actual received liters to approve');
        $this->post($review, ['basis' => 'received', 'notes' => 'Approval'])->assertSessionHasErrors('received_liters');
        $this->assertSame('pending', $delivery->fresh()->status);
        $this->assertSame('100.00', $tank->fresh()->current_liters);

        $this->post($review, ['basis' => 'received', 'received_liters' => '46.75', 'notes' => 'Verified actual liters'])->assertSessionHasNoErrors();
        $delivery->refresh();
        $this->assertSame('46.75', $delivery->receivedLiters());
        $this->assertSame('48.50', $delivery->computed_liters);
        $this->assertSame($historical['pre'], $delivery->measurement_details['pre']);
        $this->assertSame('146.75', $tank->fresh()->current_liters);
    }

    public function test_delivery_reviews_require_permission_and_store_the_decision_reviewer_and_audit(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 02:15:30', 'UTC'));
        $manager = User::factory()->create(['name' => 'Review Manager', 'is_active' => true])->assignRole('Immediate Manager');
        $stationHead = User::factory()->create(['name' => 'Review Station Head', 'is_active' => true])->assignRole('Station Head');
        $cashier = User::factory()->create(['is_active' => true])->assignRole('Cashier');
        $tank = FuelTank::create([
            'code' => 'REVIEW', 'name' => 'Extreme91', 'product_type' => 'gasoline',
            'capacity_liters' => '150', 'current_liters' => '100', 'price_per_liter' => '53',
        ]);
        $index = route('delivery.index');
        $this->actingAs($stationHead)->post(route('shift.open'), ['slot' => 'morning', 'opening_cash' => 0])->assertSessionHasNoErrors();
        $input = [
            'fuel_tank_id' => $tank->id, 'supplier' => 'Review supplier', 'invoice_liters' => '50',
            'received_liters' => '25', 'delivered_at' => now(config('app.station_timezone'))->format('Y-m-d\TH:i'),
        ];
        foreach (['TO-APPROVE', 'TO-REJECT'] as $reference) {
            $this->post(route('delivery.store'), $input + ['delivery_no' => $reference])->assertSessionHasNoErrors();
        }
        $approved = Delivery::where('delivery_no', 'TO-APPROVE')->sole();
        $rejected = Delivery::where('delivery_no', 'TO-REJECT')->sole();
        $approve = route('delivery.post', $approved);
        $reject = route('delivery.post', $rejected);
        $this->assertSame('100.00', $tank->fresh()->current_liters);
        $this->get($index)->assertOk()
            ->assertSeeInOrder(['Review Status', 'Reviewed By', 'Reviewed At', 'Remarks', 'Actions'])
            ->assertSee('Awaiting manager review.')->assertSee('text-bg-warning">Pending', false)
            ->assertSee('aria-controls="delivery-review-'.$approved->id.'"', false);

        $this->actingAs($cashier)->get($index)->assertOk()->assertDontSee('data-review-decision', false);
        $this->post($approve, ['basis' => 'received'])->assertForbidden();
        $this->post($reject, ['basis' => 'reject', 'notes' => 'Seal was broken.'])->assertForbidden();
        $this->actingAs($manager)->from($index)->post($reject, ['basis' => 'reject', 'notes' => '  '])->assertSessionHasErrors('notes');
        $rejection = ['basis' => 'reject', '_review_delivery' => (string) $rejected->id];
        foreach (['APPROVED!', 'This delivery was already approved by the manager.', 'Reject'] as $invalid) {
            $this->from($index)->post($reject, $rejection + ['notes' => $invalid])->assertSessionHasErrors('notes');
            $this->get($index)->assertOk()->assertSee('Enter a reason that explains why the delivery was rejected.');
        }
        $this->post($approve, ['basis' => 'received', 'notes' => 'Delivery rejected due to damaged seals.'])
            ->assertSessionHasErrors('notes');
        $this->post($approve, ['basis' => 'received', 'notes' => 'Approval denied.'])->assertSessionHasErrors('notes');
        $this->assertSame('pending', $rejected->fresh()->status);
        $this->assertDatabaseMissing('inventory_entries', ['kind' => 'delivery']);

        $reason = 'Seal was broken on arrival. The supplier had approved the invoice.';
        $this->post($reject, $rejection + ['notes' => $reason])->assertSessionHasNoErrors()->assertSessionHas('success', 'Delivery rejected.');
        $this->assertSame('100.00', $tank->fresh()->current_liters);
        $this->assertNull($rejected->fresh()->posted_liters);
        $this->actingAs($stationHead)->post($approve, ['basis' => 'received', 'received_liters' => '31', 'notes' => 'Delivery verified successfully.'])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Delivery approved. Actual received liters were added to inventory.');
        $this->post($approve, ['basis' => 'received'])->assertConflict();
        $this->post($reject, $rejection + ['notes' => $reason])->assertConflict();
        $this->assertSame('125.00', $tank->fresh()->current_liters);
        $this->assertSame(1, DB::table('inventory_entries')->where('kind', 'delivery')->count());
        $this->assertDatabaseHas('inventory_entries', ['kind' => 'delivery', 'reference' => 'TO-APPROVE', 'change_qty' => 25]);

        foreach ([[$rejected, $manager, 'rejected', $reason], [$approved, $stationHead, 'approved', 'Delivery verified successfully.']] as [$delivery, $reviewer, $status, $notes]) {
            $this->assertDatabaseHas('deliveries', [
                'id' => $delivery->id, 'status' => $status, 'notes' => $notes,
                'approved_by' => $reviewer->id, 'reviewed_by_name' => $reviewer->name, 'approved_at' => '2026-12-14 02:15:30',
            ]);
            $audit = AuditLog::forModel(Delivery::class, $delivery->id)->where('action', 'updated')->sole();
            $this->assertSame($reviewer->id, $audit->user_id);
            $this->assertSame('pending', $audit->old_values['status']);
            $this->assertSame($status, $audit->new_values['status']);
            $this->assertSame($notes, $audit->new_values['notes']);
        }

        $manager->update(['name' => 'Changed Account Name']);
        $this->get($index)->assertOk()->assertDontSee('data-review-decision', false)
            ->assertSee('station-status-good">Approved', false)->assertSee('station-status-warning">Rejected', false)
            ->assertSee('Review Manager')->assertSee('Review Station Head')->assertSee('2026-12-14 10:15:30')->assertSee($reason);
        $this->get(route('audit.index', ['action' => 'updated', 'record' => $rejected->id]))
            ->assertOk()->assertSee($reason);
    }

    public function test_delivery_capacity_and_legacy_records_are_handled_without_reposting_stock(): void
    {
        $manager = User::factory()->create(['name' => 'Historical Reviewer', 'is_active' => true])->assignRole('Immediate Manager');
        $tank = FuelTank::create([
            'code' => 'CAPACITY', 'name' => 'Extreme91', 'product_type' => 'gasoline',
            'capacity_liters' => '100', 'current_liters' => '90', 'price_per_liter' => '53',
        ]);
        $this->actingAs($manager)->post(route('shift.open'), ['slot' => 'morning', 'opening_cash' => 0])->assertSessionHasNoErrors();
        $input = [
            'fuel_tank_id' => $tank->id, 'supplier' => 'Legacy supplier', 'invoice_liters' => '20',
            'received_liters' => '10.01', 'delivered_at' => now(config('app.station_timezone'))->format('Y-m-d\TH:i'),
        ];
        $this->post(route('delivery.store'), $input + ['delivery_no' => 'OVER-CAPACITY'])->assertSessionHasNoErrors();
        $atCapacity = Delivery::where('delivery_no', 'OVER-CAPACITY')->sole();
        $legacy = Delivery::create([
            'delivery_no' => 'LEGACY-REVIEW', 'fuel_tank_id' => $tank->id, 'supplier' => 'Legacy supplier',
            'invoice_liters' => '20', 'status' => 'rejected', 'approved_by' => $manager->id,
            'approved_at' => '2026-12-13 03:00:00', 'notes' => 'Approved.',
        ]);
        $index = route('delivery.index');
        $this->get($index)->assertOk()->assertSee('Review reason requires verification')
            ->assertSee('Historical Reviewer')->assertSee('2026-12-13 11:00:00')->assertDontSee('Approved.');
        $this->assertSame('Approved.', $legacy->fresh()->notes);
        $this->post(route('delivery.post', $legacy), ['basis' => 'received'])->assertConflict();
        $this->from($index)->post(route('delivery.post', $atCapacity), [
            'basis' => 'received', '_review_delivery' => (string) $atCapacity->id,
        ])->assertSessionHasErrors('quantity');
        $this->get($index)->assertOk()->assertSee('Stock or tank capacity exceeded for Extreme91.');
        $this->assertSame('90.00', $tank->fresh()->current_liters);
        $this->assertDatabaseMissing('inventory_entries', ['kind' => 'delivery']);
        $this->assertSame('pending', $atCapacity->fresh()->status);
        $this->assertNull($atCapacity->fresh()->approved_at);
        $this->assertFalse(AuditLog::forModel(Delivery::class, $atCapacity->id)->where('action', 'updated')->exists());

        $this->post(route('delivery.store'), array_replace($input, [
            'delivery_no' => 'ALREADY-POSTED', 'received_liters' => '1',
        ]))->assertSessionHasNoErrors();
        $posted = Delivery::where('delivery_no', 'ALREADY-POSTED')->sole();
        DB::table('inventory_entries')->insert([
            'item_type' => 'fuel', 'item_id' => $tank->id, 'kind' => 'delivery', 'reference' => $posted->delivery_no,
            'before_qty' => '89', 'change_qty' => '1', 'after_qty' => '90',
        ]);
        $this->post(route('delivery.post', $posted), ['basis' => 'received'])->assertSessionHasErrors('delivery');
        $this->assertSame(1, DB::table('inventory_entries')->where('kind', 'delivery')->count());
        $this->assertSame('90.00', $tank->fresh()->current_liters);
        $this->assertSame('pending', $posted->fresh()->status);

        $this->post(route('delivery.store'), array_replace($input, [
            'delivery_no' => 'EXACT-CAPACITY', 'received_liters' => '10',
        ]))->assertSessionHasNoErrors();
        $exact = Delivery::where('delivery_no', 'EXACT-CAPACITY')->sole();
        $this->post(route('delivery.post', $exact), ['basis' => 'received'])->assertSessionHasNoErrors();
        $this->assertSame('100.00', $tank->fresh()->current_liters);
    }

    public function test_fuel_grade_navigation_and_updates_use_the_existing_tank_prices_and_sales_history(): void
    {
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $cashier = User::factory()->create(['is_active' => true])->assignRole('Cashier');
        $grade = FuelProduct::create(['name' => 'Original Test Grade', 'product_type' => 'Gasoline']);
        $tank = $grade->tanks()->create([
            'code' => 'GRADE-POS', 'name' => $grade->name, 'product_type' => $grade->product_type,
            'capacity_liters' => '80', 'current_liters' => '40', 'price_per_liter' => '53.1234',
        ]);
        $index = route('inventory.index');
        $edit = route('inventory.grade', $grade);
        $this->actingAs($cashier)->get($index)->assertOk()->assertDontSee('Edit Fuel Grades')->assertDontSee('id="inventory-grades"', false);
        $this->post($edit, ['name' => 'Forbidden', 'product_type' => 'Diesel'])->assertForbidden();
        $this->post(route('shift.open'), ['slot' => 'morning', 'opening_cash' => 0])->assertSessionHasNoErrors();
        $this->post(route('pos.cart'), ['type' => 'fuel', 'item_id' => $tank->id, 'basis' => 'liters', 'amount' => 2])->assertSessionHasNoErrors();
        $this->post(route('pos.checkout'), ['checkout_key' => session('checkout_key'), 'payment_method' => 'cash', 'amount_tendered' => 120])
            ->assertSessionHasNoErrors();
        $item = Sale::sole()->items()->sole();

        $this->actingAs($manager)->get($index)->assertOk()->assertSeeInOrder([
            'href="#inventory-fuel">Fuel Tanks', 'href="#inventory-lubricant">Lubricant Products',
            'href="#station-promotion">Station Promotion', 'href="#inventory-grades">Edit Fuel Grades',
            'id="inventory-fuel"', 'id="inventory-lubricant"', 'id="station-promotion"', 'id="inventory-grades"',
        ], false)->assertSee($edit);
        $this->from($index)->post($edit, [
            '_grade_id' => $grade->id, 'name' => 'Updated Test Grade', 'product_type' => '',
        ])->assertSessionHasErrors('product_type');
        $this->assertSame('Original Test Grade', $grade->fresh()->name);
        $this->post($edit, ['name' => 'Updated Test Grade', 'product_type' => 'Premium Gasoline'])->assertSessionHasNoErrors();
        $this->get($index)->assertOk()->assertSee('Updated Test Grade')->assertSee('Premium Gasoline')->assertSee('53.1234');
        $this->actingAs($cashier)->get(route('pos.index'))->assertOk()
            ->assertSee('Updated Test Grade')->assertSee('53.1234')
            ->assertViewHas('tanks', fn ($tanks) => $tanks->sole()->product_type === 'Premium Gasoline');
        $this->assertSame('53.1234', $tank->fresh()->price_per_liter);
        $this->assertSame('53.1234', $item->fresh()->unit_price);
        $this->assertSame('Original Test Grade', $item->fresh()->description);
        $this->assertSame('38.00', $tank->fresh()->current_liters);
    }

    public function test_master_data_promotions_voids_deposits_and_access_changes_are_audited(): void
    {
        $manager = User::factory()->create(['is_active' => true])->assignRole('Immediate Manager');
        $cashier = User::factory()->create(['is_active' => true])->assignRole('Cashier');
        $operator = User::factory()->create(['is_active' => true])->assignRole('Operator');
        $this->actingAs($manager)->post(route('inventory.tank'), [
            'code' => 'TEST-M', 'name' => 'Test Master Fuel', 'product_type' => 'gasoline',
            'capacity_liters' => '200', 'low_stock_threshold' => '10',
            'price_per_liter' => '50', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $tank = FuelTank::sole();
        $this->assertDatabaseHas('inventory_entries', ['kind' => 'baseline', 'item_id' => $tank->id]);
        $grade = $tank->fuelProduct;
        $this->post(route('inventory.grade', $grade), ['name' => 'Renamed Test Fuel', 'product_type' => 'gasoline'])->assertSessionHasNoErrors();
        $tank->refresh();
        $this->assertSame('Renamed Test Fuel', $tank->name);
        $this->assertSame($grade->id, $tank->fuel_product_id);
        $this->post(route('inventory.adjust'), [
            'type' => 'fuel', 'item_id' => $tank->id, 'quantity' => '30', 'kind' => 'adjustment', 'reason' => 'TEST opening stock',
        ])->assertSessionHasNoErrors();
        $this->post(route('inventory.promotion'), [
            'promotion' => 'TEST promotion', 'discount_percent' => '10', 'confirmed' => 1,
        ])->assertSessionHasNoErrors();

        $this->actingAs($cashier)->post(route('shift.open'), ['slot' => 'evening', 'opening_cash' => 0])->assertSessionHasNoErrors();
        $shift = Shift::current();
        $this->post(route('pos.cart'), ['type' => 'fuel', 'item_id' => $tank->id, 'basis' => 'liters', 'amount' => 2])->assertSessionHasNoErrors();
        $this->post(route('pos.checkout'), [
            'checkout_key' => session('checkout_key'), 'payment_method' => 'pricelocq', 'promotion' => 1,
        ])->assertRedirect();
        $sale = Sale::sole();
        $this->assertSame('90.00', $sale->total);
        $this->assertSame('10.00', $sale->discount_total);
        $this->post(route('pos.void', $sale), ['reason' => 'TEST'])->assertForbidden();

        $this->actingAs($manager)->post(route('inventory.tank', $tank), [
            'code' => $tank->code, 'name' => $tank->name, 'product_type' => $tank->product_type,
            'capacity_liters' => '200', 'low_stock_threshold' => '10',
            'price_per_liter' => '55', 'is_active' => 1,
        ])->assertSessionHasNoErrors();
        $this->assertSame('55.0000', $tank->fresh()->price_per_liter);
        $this->assertSame('50.0000', $sale->items()->sole()->unit_price);
        $this->post(route('pos.void', $sale), ['reason' => 'TEST reversal'])->assertSessionHasErrors('confirmed');
        $this->assertSame('completed', $sale->fresh()->status);
        $this->post(route('pos.void', $sale), ['reason' => 'TEST reversal', 'confirmed' => '1'])->assertSessionHasNoErrors();
        $this->assertSame('void', $sale->fresh()->status);
        $this->assertSame('30.00', $tank->fresh()->current_liters);
        $this->assertDatabaseHas('audit_logs', ['action' => 'void', 'user_id' => $manager->id]);
        \App\Models\AuditLog::create([
            'action' => 'test_redaction', 'model_type' => User::class,
            'new_values' => ['password' => 'sensitive-test-value', 'nested' => ['api_key' => 'sensitive-nested-value']],
        ]);
        $this->get(route('audit.index', ['action' => 'test_redaction']))
            ->assertOk()->assertSee('[redacted]')->assertDontSee('sensitive-test-value')->assertDontSee('sensitive-nested-value');

        $this->get(route('audit.index'))->assertOk()->assertSee('TEST reversal');
        $this->get(route('audit.index', ['action' => 'void', 'actor' => $manager->name, 'record' => $tank->id]))
            ->assertOk()->assertSee('View changes')->assertDontSee('TEST opening stock');
        $this->get(route('audit.index', ['actor' => 'MISSING-STAFF-TEST']))->assertOk()->assertSee('No audit events match');
        $this->get(route('reports.index'))->assertSee('0.00');

        $this->actingAs($cashier)->post(route('shift.close', $shift), ['physical_cash' => 3, 'notes' => 'TEST cash over'])->assertSessionHasNoErrors();
        $this->post(route('shift.deposit', $shift), [
            'bank_name' => 'Test Bank', 'reference_no' => 'TEST REF', 'amount' => '3',
            'deposited_at' => now('Asia/Manila')->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cash_deposits', ['shift_id' => $shift->id, 'reference_no' => 'TEST REF']);
        $this->actingAs($manager)->post(route('variance.review', Variance::sole()), [
            'status' => 'approved', 'reason' => 'TEST adjustment reviewed',
        ])->assertSessionHasNoErrors();
        $this->assertSame($manager->id, Variance::sole()->approved_by);
        $staff = [
            'name' => 'Staff Test Account',
            'email' => 'Staff-Controller@Example.Test',
            'employee_id' => 'STAFF-CONTROLLER-TEST',
            'password' => 'test-password-2026',
            'role' => 'Pump Attendant',
            'shift_slot' => 'morning',
        ];
        $this->post(route('users.store'), $staff)->assertSessionHasNoErrors();
        $created = User::where('email', 'staff-controller@example.test')->firstOrFail();
        $this->assertTrue($created->hasRole('Pump Attendant'));
        $this->assertSame('morning', $created->shift_slot);
        $this->get(route('users.index'))->assertOk()->assertSee($created->email)->assertSee($manager->email);

        $this->patch(route('users.update', $operator), ['role' => 'Operator', 'is_active' => 0, 'shift_slot' => 'evening'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['action' => 'permissions_updated', 'user_id' => $manager->id]);
        $this->assertSame('evening', $operator->fresh()->shift_slot);
        $this->actingAs($operator->fresh())->get(route('dashboard'))->assertForbidden();
        $this->get('/pos/sync-offline')->assertNotFound();
    }

    public function test_checkout_validates_the_client_cart_before_posting_the_sale(): void
    {
        $cashier = User::factory()->create(['is_active' => true])->assignRole('Cashier');
        $this->actingAs($cashier)->post(route('shift.open'), ['slot' => 'morning', 'opening_cash' => '0'])->assertSessionHasNoErrors();
        $tank = FuelTank::create([
            'code' => 'TEST', 'name' => 'Test Fuel', 'product_type' => 'gasoline', 'capacity_liters' => 1000,
            'current_liters' => 100, 'price_per_liter' => '53.1250',
        ]);
        $product = LubricantProduct::create([
            'sku' => 'TEST-4L', 'name' => 'Test Lubricant', 'category' => 'other', 'pack_size' => '4L',
            'unit_price' => '19.99', 'current_stock' => 5,
        ]);
        DB::table('station_settings')->where('id', 1)->update(['promotion' => 'Test discount', 'discount_percent' => '12.50']);

        $fuel = ['type' => 'fuel', 'item_id' => $tank->id, 'unit_price' => '53.1250', 'pack_size' => null];
        $lubricant = ['type' => 'lubricant', 'item_id' => $product->id, 'unit_price' => '19.99', 'pack_size' => '4L', 'basis' => 'packages'];
        $entries = [
            $fuel + ['basis' => 'pesos', 'amount' => '100.00'],
            $fuel + ['basis' => 'liters', 'amount' => '0.20'],
            $lubricant + ['amount' => '1'],
            $lubricant + ['amount' => '2'],
        ];
        $checkout = [
            'checkout_key' => (string) Str::uuid(), 'payment_method' => 'card', 'promotion' => 1,
            'quoted_total' => '149.27', 'cart' => json_encode($entries, JSON_THROW_ON_ERROR),
        ];
        $this->get(route('pos.index'))->assertOk()->assertSee('data-cart-config', false);

        $product->update(['unit_price' => '20.00']);
        $this->post(route('pos.checkout'), $checkout)->assertSessionHasErrors('cart');
        $this->get(route('pos.index'))->assertOk()->assertViewHas('restoredCart', $entries);
        $product->update(['unit_price' => '19.99', 'current_stock' => 2]);
        $this->post(route('pos.checkout'), $checkout)->assertSessionHasErrors('quantity');
        $product->update(['current_stock' => 5]);
        $this->post(route('pos.checkout'), array_replace($checkout, ['quoted_total' => '1.00']))->assertSessionHasErrors('cart');
        $this->assertDatabaseCount('sales', 0);
        $this->assertDatabaseCount('inventory_entries', 0);
        $this->assertSame('100.00', $tank->fresh()->current_liters);
        $this->assertSame(5, $product->fresh()->current_stock);

        $response = $this->post(route('pos.checkout'), $checkout)->assertSessionHasNoErrors();
        $sale = Sale::sole();
        $response->assertRedirect(route('pos.receipt', $sale));
        $this->assertSame('170.60', $sale->subtotal);
        $this->assertSame('21.33', $sale->discount_total);
        $this->assertSame('149.27', $sale->total);
        $this->assertCount(2, $sale->items);
        $this->assertSame('3.00', $sale->items->firstWhere('lubricant_product_id', $product->id)->qty);
        $this->assertSame('97.92', $tank->fresh()->current_liters);
        $this->assertSame(2, $product->fresh()->current_stock);

        $this->post(route('pos.checkout'), $checkout)->assertRedirect(route('pos.receipt', $sale));
        $this->assertDatabaseCount('sales', 1);
        $this->assertSame(2, $product->fresh()->current_stock);
        $this->get(route('pos.receipt', $sale))->assertOk()->assertSee('Print receipt');
    }

    public function test_stock_failure_rolls_back_a_partially_processed_sale(): void
    {
        $cashier = User::factory()->create(['is_active' => true])->assignRole('Cashier');
        $this->actingAs($cashier)->post(route('shift.open'), ['slot' => 'morning', 'opening_cash' => '0'])->assertSessionHasNoErrors();
        $tank = FuelTank::create([
            'code' => 'TEST', 'name' => 'Test Fuel', 'product_type' => 'gasoline', 'capacity_liters' => 1000,
            'current_liters' => 100, 'price_per_liter' => 50,
        ]);
        $product = LubricantProduct::create([
            'sku' => 'TEST', 'name' => 'Test Lubricant', 'category' => 'other', 'unit_price' => 20, 'current_stock' => 1,
        ]);
        $this->post(route('pos.cart'), ['type' => 'fuel', 'item_id' => $tank->id, 'basis' => 'liters', 'amount' => 1])->assertSessionHasNoErrors();
        $this->post(route('pos.cart'), ['type' => 'lubricant', 'item_id' => $product->id, 'amount' => 1])->assertSessionHasNoErrors();
        $product->update(['current_stock' => 0]);
        $this->post(route('pos.checkout'), ['checkout_key' => session('checkout_key'), 'payment_method' => 'card'])->assertSessionHasErrors('quantity');
        $this->assertSame('100.00', $tank->fresh()->current_liters);
        foreach (['sales', 'sale_items', 'payments', 'inventory_entries'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}
