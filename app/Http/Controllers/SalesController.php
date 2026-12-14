<?php

namespace App\Http\Controllers;

use App\Services\SalesReport;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SalesController extends Controller
{
    public function index(Request $request, SalesReport $report)
    {
        $periods = [
            'today' => 'Today',
            'week' => 'This week',
            'month' => 'This month',
            'last7' => 'Last 7 days',
            'last30' => 'Last 30 days',
            'date' => 'Specific date',
            'year' => 'Year to date',
        ];
        $filter = $request->validate([
            'period' => ['nullable', Rule::in(array_keys($periods))],
            'date' => 'nullable|date_format:Y-m-d',
        ]);
        $period = $filter['period'] ?? 'today';
        $user = $request->user();
        if (! $user->can('report.yearly')) {
            abort_if($period === 'year', 403);
            unset($periods['year']);
        }

        $timezone = config('app.station_timezone');
        $today = CarbonImmutable::today($timezone);
        $date = $filter['date'] ?? $today->toDateString();
        $start = match ($period) {
            'week' => $today->startOfWeek(CarbonImmutable::MONDAY),
            'month' => $today->startOfMonth(),
            'last7' => $today->subDays(6),
            'last30' => $today->subDays(29),
            'date' => CarbonImmutable::parse($date, $timezone)->startOfDay(),
            'year' => $today->startOfYear(),
            default => $today,
        };
        $end = ($period === 'date' ? $start : $today)->addDay();
        $buckets = $report->chartBuckets($period, $start, $end);
        $ownSales = ! $user->can('report.daily');
        $sales = $report->completedSales($start, $end);
        if ($ownSales) {
            $sales->where('cashier_id', $user->id);
        }

        $summary = DB::transaction(fn () => [
            ...$report->totals($sales),
            'trendTotals' => $report->bucketTotals($sales, $buckets),
            'transactions' => $sales->with('cashier')->latest('created_at')->latest('id')->paginate(10)->withQueryString(),
        ]);
        $summary['average'] = $summary['count'] ? (string) BigDecimal::of($summary['total'])
            ->dividedBy($summary['count'], 2, RoundingMode::HalfUp) : '0.00';
        $trend = $report->trend($buckets, $summary['trendTotals']);

        $lastDay = $end->subDay();
        $reportFilters = $period === 'year'
            ? ['period' => 'yearly', 'year' => $start->year]
            : ['date' => $lastDay->toDateString()];

        return view('sales.index', $summary + compact('periods', 'period', 'date', 'start', 'lastDay', 'trend', 'ownSales', 'reportFilters'));
    }
}
