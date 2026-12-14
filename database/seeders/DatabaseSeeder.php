<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('demo', 'testing')) {
            throw new RuntimeException('For station setup, run php artisan db:seed --class=RolePermissionSeeder explicitly.');
        }

        $this->call(RolePermissionSeeder::class);
    }
}
