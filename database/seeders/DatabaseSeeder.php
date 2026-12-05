<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('demo', 'testing')) {
            throw new RuntimeException('Sample data requires a separate database and APP_ENV=demo or testing. For the station, run RolePermissionSeeder only.');
        }

        $this->call([
            RolePermissionSeeder::class,
            FuelTankerSeeder::class,
            LubricantProductSeeder::class,
            DemoUserSeeder::class,
        ]);
    }
}
