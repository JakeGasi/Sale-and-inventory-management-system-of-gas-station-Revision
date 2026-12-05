<?php

namespace App\Http\Controllers;

use App\Models\Delivery;
use App\Models\FuelTank;
use App\Models\LubricantProduct;
use App\Models\Variance;
use App\Services\SalesReport;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class DashboardController extends Controller
{
    public function index(Request $request, SalesReport $report)
    {
        $salesPeriods = [
            'daily' => 'Today',
            'weekly' => 'Last 7 days',
            'monthly' => 'Last 30 days',
        ];
        $filter = $request->validate(['period' => ['nullable', Rule::in(array_keys($salesPeriods))]]);
        $day = CarbonImmutable::today(config('app.station_timezone'));
        $end = $day->addDay();
        $salesRanges = [
            'daily' => ['filter' => 'today', 'start' => $day],
            'weekly' => ['filter' => 'last7', 'start' => $day->subDays(6)],
            'monthly' => ['filter' => 'last30', 'start' => $day->subDays(29)],
        ];
        [$period, $salesPeriod, $salesSummary, $trend] = DB::transaction(function () use ($report, $filter, $salesRanges, $end) {
            $period = $filter['period'] ?? null;
            if ($period === null) {
                $latestSale = $report->completedSales($salesRanges['monthly']['start'], $end)
                    ->latest('created_at')->value('created_at');
                $period = match (true) {
                    $latestSale === null || $latestSale->gte($salesRanges['daily']['start']) => 'daily',
                    $latestSale->gte($salesRanges['weekly']['start']) => 'weekly',
                    default => 'monthly',
                };
            }

            ['filter' => $salesPeriod, 'start' => $salesStart] = $salesRanges[$period];
            $sales = $report->completedSales($salesStart, $end);
            $buckets = $report->chartBuckets($salesPeriod, $salesStart, $end);

            return [$period, $salesPeriod, $report->summary($sales), $report->trend($buckets, $report->bucketTotals($sales, $buckets))];
        });

        $endOfToday = $end->utc();
        $todayDeliveries = Delivery::where('delivered_at', '>=', $day->utc())->where('delivered_at', '<', $endOfToday)->count();
        $tanks = FuelTank::with('latestDip')->where('is_active', true)->orderBy('code')->get();
        $lowStockLubricants = LubricantProduct::where('is_active', true)
            ->whereColumn('current_stock', '<=', 'low_stock_threshold')->orderBy('name')->get();
        $pendingDeliveries = Delivery::where('status', 'pending')->where('variance_liters', '!=', 0);
        $flagged = Variance::where('status', 'open')->where('is_flagged', true);

        return view('dashboard.index', [
            'day' => $day,
            'salesPeriods' => $salesPeriods,
            'period' => $period,
            'salesPeriod' => $salesPeriod,
            'salesSummary' => $salesSummary,
            'trend' => $trend,
            'todayDeliveries' => $todayDeliveries,
            'recentDeliveries' => Delivery::with('tank.fuelProduct')->latest('delivered_at')->latest('id')->limit(5)->get(),
            'tanks' => $tanks,
            'lowStockCount' => $tanks->filter->isLowStock()->count() + $lowStockLubricants->count(),
            'lowStockLubricants' => $lowStockLubricants,
            'deliveries' => $pendingDeliveries->clone()->with('tank')->latest('id')->get(),
            'deliveryCount' => $pendingDeliveries->clone()->count(),
            'openVariances' => $flagged->clone()->count(),
            'tankAlerts' => $flagged->whereNotNull('fuel_tank_id')->distinct()->pluck('fuel_tank_id')->flip(),
            'deliveryAlerts' => $pendingDeliveries->distinct()->pluck('fuel_tank_id')->flip(),
        ]);
    }
}
