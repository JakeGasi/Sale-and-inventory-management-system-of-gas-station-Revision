<?php

namespace App\Services;

use App\Models\FuelTank;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class TankCalculator
{
    public function calculate(FuelTank $tank, array $readings): array
    {
        $result = $this->preview($tank, $readings);
        if (isset($result['error'])) {
            throw ValidationException::withMessages(['readings' => $result['error']]);
        }

        return $result;
    }

    public function preview(FuelTank $tank, array $readings): array
    {
        $config = $tank->chartConfiguration();
        if ($config === null) {
            return ['error' => "Conversion unavailable for {$tank->name}. A validated chart is required."];
        }

        $points = $tank->charts()->orderBy('mm')->get(['mm', 'liters'])->map->only(['mm', 'liters']);

        return $this->convert($readings, $config, $points);
    }

    public function demonstration(): array
    {
        $readings = [100, 200, 100];
        $points = collect([
            ['mm' => 0, 'liters' => '0.00'],
            ['mm' => 100, 'liters' => '50.00'],
            ['mm' => 200, 'liters' => '100.00'],
            ['mm' => 300, 'liters' => '150.00'],
        ]);
        $scenarios = [
            ['method' => 'mean', 'interpolate' => false],
            ['method' => 'median', 'interpolate' => false],
            ['method' => 'mean', 'interpolate' => true],
        ];

        return [
            'readings' => $readings,
            'points' => $points,
            'results' => array_map(fn (array $config) => $this->convert($readings, $config, $points), $scenarios),
        ];
    }

    public static function formatCombinedMm(string $combined): string
    {
        [$numerator, $divisor] = explode('/', $combined);

        return number_format($numerator / $divisor, 2);
    }

    private function convert(array $readings, array $config, Collection $points): array
    {
        sort($readings, SORT_NUMERIC);
        $divisor = $config['method'] === 'mean' ? 3 : 1;
        $numerator = $config['method'] === 'mean' ? array_sum($readings) : $readings[1];
        $result = $config + ['units' => 'mm', 'combined_mm' => $numerator.'/'.$divisor];
        $lower = $points->last(fn (array $point) => $point['mm'] * $divisor <= $numerator);
        $upper = $points->first(fn (array $point) => $point['mm'] * $divisor >= $numerator);

        if (! $lower || ! $upper || ($lower['mm'] !== $upper['mm'] && ! $config['interpolate'])) {
            return $result + ['error' => 'The combined reading is outside the chart or requires unapproved interpolation.'];
        }

        $liters = $lower['liters'];
        if ($lower['mm'] !== $upper['mm']) {
            $liters = (string) BigDecimal::of($upper['liters'])->minus($lower['liters'])
                ->multipliedBy($numerator - $lower['mm'] * $divisor)
                ->dividedBy(($upper['mm'] - $lower['mm']) * $divisor, 2, RoundingMode::HALF_UP)
                ->plus($lower['liters'])->toScale(2, RoundingMode::HALF_UP);
        }

        return $result + ['liters' => $liters, 'chart_points' => [$lower, $upper]];
    }
}
