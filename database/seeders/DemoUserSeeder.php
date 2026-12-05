<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use App\Models\User;

class DemoUserSeeder extends Seeder
{
   public function run(): void
    {
        $users = [
            ['employee_id' => 'EMP-001', 'name' => 'Maria Manager',   'email' => 'manager@seaoil.test',  'role' => 'Immediate Manager', 'shift_slot' => 'morning'],
            ['employee_id' => 'EMP-002', 'name' => 'Rico Operator',   'email' => 'operator@seaoil.test', 'role' => 'Operator',          'shift_slot' => 'morning'],
            ['employee_id' => 'EMP-003', 'name' => 'Ana StationHead', 'email' => 'head@seaoil.test',     'role' => 'Station Head',      'shift_slot' => 'morning'],
            ['employee_id' => 'EMP-004', 'name' => 'Ben Cashier',     'email' => 'cashier@seaoil.test',  'role' => 'Cashier',           'shift_slot' => 'morning'],
            ['employee_id' => 'EMP-005', 'name' => 'Carlo Crew',      'email' => 'crew@seaoil.test',     'role' => 'Pump Attendant',    'shift_slot' => 'morning'],
        ];
        foreach ($users as $u) {
            $user = User::updateOrCreate(
                ['email' => $u['email']],
                [
                    'employee_id' => $u['employee_id'],
                    'name'        => $u['name'],
                    'password'    => Hash::make('password'),
                    'shift_slot'  => $u['shift_slot'],
                    'is_active'   => true,
                ]
            );
            $user->syncRoles([$u['role']]);
        }
    }
}
