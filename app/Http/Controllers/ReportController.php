<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FuelTank;
use App\Models\LubricantProduct;
use App\Models\Variance;
use App\Services\SalesReport;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends Controller
{
    public function index(Request $request, SalesReport $salesReport)
    {
        $today = CarbonImmutable::today(config('app.station_timezone'));
        $data = $request->validate([
            'period' => 'nullable|in:daily,yearly', 'date' => 'nullable|date_format:Y-m-d',
            'year' => 'nullable|integer|between:2000,2100',
        ]);
        $period = $data['period'] ?? 'daily';
        abort_if($period === 'yearly' && ! $request->user()->can('report.yearly'), 403);
        $date = $data['date'] ?? $today->toDateString();
        $year = $data['year'] ?? $today->year;
        $localStart = $period === 'yearly'
            ? CarbonImmutable::create($year, 1, 1, 0, 0, 0, config('app.station_timezone'))
            : CarbonImmutable::parse($date, config('app.station_timezone'))->startOfDay();
        $start = $localStart->utc();
        $end = ($period === 'yearly' ? $localStart->addYear() : $localStart->addDay())->utc();

        $sales = $salesReport->completedSales($start, $end);
        ['total' => $total, 'count' => $count, 'payments' => $payments] = $salesReport->totals($sales);
        $fuelSales = DB::table('sale_items as line')->where('line.item_type', 'fuel')
            ->whereIn('line.sale_id', (clone $sales)->select('id'))
            ->leftJoin('fuel_tanks as tank', 'tank.id', '=', 'line.fuel_tank_id')
            ->leftJoin('fuel_products as fuel', 'fuel.id', '=', 'tank.fuel_product_id')
            ->selectRaw('COALESCE(fuel.name, tank.name, line.description) AS grade, SUM(line.qty) AS liters, SUM(line.line_total) AS amount')
            ->groupBy('grade')->orderByDesc('amount')->get();
        $buckets = [];
        $trend = [];
        for ($index = 0; $index < ($period === 'yearly' ? 12 : 6); $index++) {
            $bucket = $period === 'yearly' ? $localStart->addMonths($index) : $localStart->addHours(4 * $index);
            $bucketEnd = $period === 'yearly' ? $bucket->addMonth() : $bucket->addHours(4);
            $buckets[] = ['start' => $bucket, 'end' => $bucketEnd];
            $trend[] = $bucket->format($period === 'yearly' ? 'M' : 'H:i');
        }
        $trendTotals = $salesReport->bucketTotals($sales, $buckets);
        $printing = $request->boolean('print');
        $transactions = $sales->with('cashier')->latest('created_at')->latest('id');
        $recent = $printing ? $transactions->get() : $transactions->paginate(10)->withQueryString();

        $inventory = [];
        foreach (['fuel' => FuelTank::all(), 'lubricant' => LubricantProduct::all()] as $type => $items) {
            foreach ($items as $item) {
                $history = DB::table('inventory_entries')->where('item_type', $type)->where('item_id', $item->id);
                $events = (clone $history)->where('created_at', '>=', $start)->where('created_at', '<', $end);
                $first = (clone $events)->orderBy('id')->first();
                $previous = (clone $history)->where('created_at', '<', $start)->latest('id')->first();
                $next = (clone $history)->where('created_at', '>=', $end)->orderBy('id')->first();
                $trackedAt = (clone $history)->oldest('id')->value('created_at');
                $opening = $first->before_qty ?? $previous->after_qty ?? $next->before_qty ?? ($type === 'fuel' ? $item->current_liters : $item->current_stock);
                $changes = $events->selectRaw('kind, SUM(change_qty) AS qty')->groupBy('kind')->pluck('qty', 'kind');
                $closing = BigDecimal::of($opening)->plus($changes['sale'] ?? 0)->plus($changes['delivery'] ?? 0)
                    ->plus($changes['adjustment'] ?? 0)->plus($changes['void'] ?? 0);
                $inventory[] = compact('type', 'item', 'opening', 'changes', 'closing', 'trackedAt');
            }
        }

        return view('reports.index', compact('period', 'date', 'year', 'localStart', 'total', 'count', 'payments', 'recent', 'inventory', 'fuelSales', 'trend', 'trendTotals', 'printing'));
    }

    public function audit(Request $request)
    {
        $filters = $request->validate([
            'actor' => 'nullable|string|max:100',
            'action' => 'nullable|string|exists:audit_logs,action',
            'record' => 'nullable|integer|min:1',
        ]);
        $logs = AuditLog::with('user')->latest('id');
        if (! empty($filters['actor'])) {
            $logs->whereHas('user', fn ($query) => $query->where('name', 'like', '%'.$filters['actor'].'%'));
        }
        if (! empty($filters['action'])) {
            $logs->where('action', $filters['action']);
        }
        if (! empty($filters['record'])) {
            $logs->where('model_id', $filters['record']);
        }

        return view('station.audit', [
            'logs' => $logs->paginate(10)->withQueryString(),
            'actions' => AuditLog::distinct()->orderBy('action')->pluck('action'),
            'filters' => $filters,
        ]);
    }

    public function variances()
    {
        return view('station.variances', [
            'variances' => Variance::with('shift.opener', 'shift.closer', 'tank', 'product', 'approver', 'reversal.actor', 'precedingReversal')
                ->orderByRaw("status = 'open' DESC")->latest('id')->paginate(10)->withQueryString(),
        ]);
    }
}
