<?php

namespace Database\Seeders;

use App\Models\FuelProduct;
use App\Models\FuelTank;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class FuelTankerSeeder extends Seeder
{
    public function run(): void
    {
        $tanks = [
            ['code' => 'T1', 'name' => 'Extreme 91',    'product_type' => 'gasoline', 'capacity_liters' => 20000, 'current_liters' => 12000, 'low_stock_threshold' => 4000, 'price_per_liter' => 57.90],
            ['code' => 'T2', 'name' => 'Extreme 95',    'product_type' => 'gasoline', 'capacity_liters' => 20000, 'current_liters' => 15000, 'low_stock_threshold' => 4000, 'price_per_liter' => 58.40],
            ['code' => 'T3', 'name' => 'Extreme 97',    'product_type' => 'gasoline', 'capacity_liters' => 15000, 'current_liters' => 8000,  'low_stock_threshold' => 3000, 'price_per_liter' => 59.20],
            ['code' => 'T4', 'name' => 'Exceed Diesel', 'product_type' => 'diesel',   'capacity_liters' => 20000, 'current_liters' => 10000, 'low_stock_threshold' => 4000, 'price_per_liter' => 52.10],
        ];
        foreach ($tanks as $row) {
            $grade = FuelProduct::firstOrCreate(['name' => $row['name'], 'product_type' => $row['product_type']]);
            $tank = FuelTank::firstOrNew(['code' => $row['code']]);
            $tank->fuelProduct()->associate($grade);
            $tank->fill($row)->save();
        }
    }
}
