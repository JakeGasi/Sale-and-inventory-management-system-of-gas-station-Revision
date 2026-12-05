<?php

namespace App\Services;

use App\Models\FuelTank;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

class TankCalculator
{
    public function calculate(FuelTank $tank, array $readings): array
    {
        $config = json_decode($tank->calibration ?? 'null', true);
        if (! $config) {
            throw ValidationException::withMessages(['readings' => "Conversion unavailable for {$tank->name}. A validated chart is required."]);
        }

        sort($readings, SORT_NUMERIC);
        $divisor = $config['method'] === 'mean' ? 3 : 1;
        $numerator = $config['method'] === 'mean' ? array_sum($readings) : $readings[1];
        $points = $tank->charts()->orderBy('mm')->get();
        $lower = $points->last(fn ($point) => $point->mm * $divisor <= $numerator);
        $upper = $points->first(fn ($point) => $point->mm * $divisor >= $numerator);

        if (! $lower || ! $upper || ($lower->id !== $upper->id && ! $config['interpolate'])) {
            throw ValidationException::withMessages(['readings' => 'The combined reading is outside the chart or requires unapproved interpolation.']);
        }

        $liters = $lower->liters;
        if ($lower->id !== $upper->id) {
            $liters = (string) BigDecimal::of($upper->liters)->minus($lower->liters)
                ->multipliedBy($numerator - $lower->mm * $divisor)
                ->dividedBy(($upper->mm - $lower->mm) * $divisor, 2, RoundingMode::HALF_UP)
                ->plus($lower->liters)->toScale(2, RoundingMode::HALF_UP);
        }

        return $config + [
            'units' => 'mm', 'combined_mm' => $numerator.'/'.$divisor, 'liters' => $liters,
            'chart_points' => [$lower->only(['mm', 'liters']), $upper->only(['mm', 'liters'])],
        ];
    }
}
