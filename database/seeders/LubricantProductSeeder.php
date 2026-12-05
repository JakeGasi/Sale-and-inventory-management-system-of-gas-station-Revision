<?php

namespace Database\Seeders;

use App\Models\LubricantProduct;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class LubricantProductSeeder extends Seeder
{
    public function run(): void
    {
        $items = [
            ['sku' => 'FS-5W30-1L',  'name' => 'SeaOil Fully Synthetic 5W-30',  'brand' => 'SeaOil', 'category' => 'fully_synthetic', 'pack_size' => '1L', 'unit_price' => 450, 'cost_price' => 320, 'current_stock' => 24, 'low_stock_threshold' => 6],
            ['sku' => 'FS-5W30-4L',  'name' => 'SeaOil Fully Synthetic 5W-30',  'brand' => 'SeaOil', 'category' => 'fully_synthetic', 'pack_size' => '4L', 'unit_price' => 1700, 'cost_price' => 1250, 'current_stock' => 10, 'low_stock_threshold' => 4],
            ['sku' => 'MG-20W50-1L', 'name' => 'SeaOil Multigrade 20W-50',      'brand' => 'SeaOil', 'category' => 'multigrade', 'pack_size' => '1L', 'unit_price' => 320, 'cost_price' => 230, 'current_stock' => 36, 'low_stock_threshold' => 10],
            ['sku' => 'MG-20W50-4L', 'name' => 'SeaOil Multigrade 20W-50',      'brand' => 'SeaOil', 'category' => 'multigrade', 'pack_size' => '4L', 'unit_price' => 1200, 'cost_price' => 880, 'current_stock' => 12, 'low_stock_threshold' => 4],
            ['sku' => '4T-20W40-1L', 'name' => 'SeaOil 4T Motorcycle 20W-40',   'brand' => 'SeaOil', 'category' => '4t_motorcycle', 'pack_size' => '1L', 'unit_price' => 260, 'cost_price' => 180, 'current_stock' => 48, 'low_stock_threshold' => 12],
            ['sku' => '4T-20W40-4L', 'name' => 'SeaOil 4T Motorcycle 20W-40',   'brand' => 'SeaOil', 'category' => '4t_motorcycle', 'pack_size' => '4L', 'unit_price' => 980, 'cost_price' => 700, 'current_stock' => 8,  'low_stock_threshold' => 4],
            ['sku' => 'GO-80W90-1L', 'name' => 'SeaOil Gear Oil 80W-90',        'brand' => 'SeaOil', 'category' => 'gear_oil', 'pack_size' => '1L', 'unit_price' => 340, 'cost_price' => 240, 'current_stock' => 20, 'low_stock_threshold' => 6],
            ['sku' => 'GO-80W90-4L', 'name' => 'SeaOil Gear Oil 80W-90',        'brand' => 'SeaOil', 'category' => 'gear_oil', 'pack_size' => '4L', 'unit_price' => 1280, 'cost_price' => 920, 'current_stock' => 5, 'low_stock_threshold' => 4],
        ];
        foreach ($items as $row) LubricantProduct::updateOrCreate(['sku' => $row['sku']], $row);
    }
}
