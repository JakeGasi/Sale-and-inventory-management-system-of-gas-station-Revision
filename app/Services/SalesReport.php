<?php

namespace App\Services;

use App\Models\Sale;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class SalesReport
{
    public function completedSales(CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return Sale::completed()
            ->where('created_at', '>=', $start->utc())
            ->where('created_at', '<', $end->utc());
    }

    public function summary(Builder $sales): array
    {
        $totals = $sales->clone()->toBase()
            ->selectRaw('COALESCE(SUM(total), 0) AS total, COUNT(*) AS transactions')
            ->first();

        return ['total' => $totals->total, 'count' => (int) $totals->transactions];
    }

    public function totals(Builder $sales): array
    {
        $summary = $this->summary($sales);
        $payments = DB::table('payments')->whereIn('sale_id', $sales->clone()->select('id'))
            ->selectRaw('method, SUM(amount) AS total')->groupBy('method')->pluck('total', 'method');

        return $summary + ['payments' => $payments];
    }

    public function bucketTotals(Builder $sales, array $buckets): array
    {
        $query = $sales->clone()->toBase();
        foreach ($buckets as $index => $bucket) {
            $query->selectRaw(
                "COALESCE(SUM(CASE WHEN created_at >= ? AND created_at < ? THEN total ELSE 0 END), 0) AS bucket_$index",
                [$bucket['start']->utc(), $bucket['end']->utc()],
            );
        }

        return array_values((array) $query->first());
    }

    public function chartBuckets(string $period, CarbonImmutable $start, CarbonImmutable $end): array
    {
        $buckets = [];
        for ($from = $start; $from->lt($end); $from = $until) {
            $until = min($end, match ($period) {
                'today', 'date' => $from->addHours(4),
                'month', 'last30' => $from->addDays(5),
                'year' => $from->addMonth(),
                default => $from->addDay(),
            });
            $lastDate = $until->subDay();
            $label = match ($period) {
                'today', 'date' => $from->format('H:i').'–'.($from->isSameDay($until) ? $until->format('H:i') : '24:00'),
                'year' => $from->format('M'),
                default => $from->isSameDay($lastDate) ? $from->format('M j')
                    : $from->format('M j').'–'.$lastDate->format($from->isSameMonth($lastDate) ? 'j' : 'M j'),
            };
            $range = match ($period) {
                'today', 'date' => $from->format('M j, Y').' · '.$label,
                'year' => $from->format('F Y'),
                default => $from->isSameDay($lastDate)
                    ? $from->format('M j, Y')
                    : $from->format('M j, Y').' to '.$lastDate->format('M j, Y'),
            };
            $buckets[] = ['start' => $from, 'end' => $until, 'label' => $label, 'range' => $range];
        }

        return $buckets;
    }

    public function trend(array $buckets, array $totals): array
    {
        return array_map(
            fn ($bucket, $total) => ['label' => $bucket['label'], 'range' => $bucket['range'], 'total' => $total],
            $buckets,
            $totals,
        );
    }
}
