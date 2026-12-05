<?php

namespace Database\Seeders;

use App\Models\FuelTank;
use App\Models\TankChart;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class TankChartSeeder extends Seeder
{
   public function run(): void
    {
        if (! app()->environment('demo', 'testing')) {
            throw new \RuntimeException('Sample charts require a separate demo or test database.');
        }

        // Demo calibration: 100mm steps up to 3000mm.
        // Replace with the real tank chart PDF numbers from SeaOil.
        foreach (FuelTank::all() as $tank) {
            $capacity = (float) $tank->capacity_liters;
            $maxMm    = 3000;
            $rows = [];
            for ($mm = 0; $mm <= $maxMm; $mm += 100) {
                // Slightly non-linear (cylinder with domed ends)
                $pct = $mm / $maxMm;
                $liters = round($capacity * ($pct - 0.05 * sin(pi() * $pct)), 2);
                $rows[] = ['fuel_tank_id' => $tank->id, 'mm' => $mm, 'liters' => max(0, $liters),
                           'created_at' => now(), 'updated_at' => now()];
            }
            TankChart::upsert($rows, ['fuel_tank_id', 'mm'], ['liters']);
        }
    }
}
