<?php

use App\Models\User;
use App\Services\StationInventory;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Validator;
use Spatie\Permission\Models\Role;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('station:create-manager', function () {
    $role = Role::findByName('Immediate Manager', 'web');
    $data = [
        'name' => $this->ask('Manager name'),
        'email' => strtolower((string) $this->ask('Email')),
        'employee_id' => $this->ask('Employee ID'),
        'password' => $this->secret('Password'),
    ];
    $validator = Validator::make($data, [
        'name' => 'required|string|max:255', 'email' => 'required|email|max:255|unique:users,email',
        'employee_id' => 'required|string|max:30|unique:users,employee_id', 'password' => 'required|string|min:10|max:72',
    ]);
    if ($validator->fails()) {
        foreach ($validator->errors()->all() as $message) {
            $this->error($message);
        }

        return 1;
    }
    $inventory = app(StationInventory::class);
    $inventory->transaction(function () use ($data, $role, $inventory) {
        $user = User::create($data + ['is_active' => true]);
        $user->assignRole($role);
        $inventory->audit('created_by_console', 'station_user', $user->id, [], ['role' => $role->name, 'is_active' => true]);
    });
    $this->info('Manager account created.');
})->purpose('Create an Immediate Manager using a private password prompt');
