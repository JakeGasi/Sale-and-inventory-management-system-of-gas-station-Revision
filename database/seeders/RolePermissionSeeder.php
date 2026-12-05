<?php

namespace Database\Seeders;

use App\Models\AuditLog;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public static function defaultRolePermissions(): array
    {
        $permissions = [
            'pos.use', 'pos.void',
            'sales.view', 'sales.export',
            'inventory.view', 'inventory.adjust',
            'dip.record', 'dip.view',
            'delivery.record', 'delivery.approve',
            'shift.open', 'shift.close', 'shift.view',
            'cash.reconcile', 'cash.deposit',
            'variance.approve', 'variance.view',
            'price.adjust',
            'report.daily', 'report.yearly',
            'audit.view',
            'user.manage',
        ];

        return [
            'Immediate Manager' => $permissions,
            'Operator'          => [
                'sales.view','sales.export','inventory.view','dip.view','audit.view',
                'report.daily','report.yearly','shift.view','variance.view',
            ],
            'Station Head'      => [
                'inventory.view','inventory.adjust','dip.record','dip.view',
                'delivery.record','delivery.approve','shift.open','shift.close',
                'shift.view','cash.reconcile','cash.deposit','variance.approve','pos.void','audit.view',
                'variance.view','report.daily','report.yearly','sales.view',
            ],
            'Cashier'           => [
                'pos.use','shift.open','shift.close','sales.view','inventory.view',
                'cash.reconcile','cash.deposit','shift.view',
            ],
            'Pump Attendant'    => [
                'inventory.view','dip.record','dip.view',
            ],
        ];
    }

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $matrix = self::defaultRolePermissions();
        $permissions = $matrix['Immediate Manager'];
        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, 'web');
        }

        foreach ($matrix as $role => $perms) {
            $stationRole = Role::findOrCreate($role, 'web');
            $before = $stationRole->permissions()->pluck('name')->sort()->values()->all();
            $after = collect($before)->diff($permissions)->merge($perms)->unique()->sort()->values()->all();
            if ($before !== $after) {
                $stationRole->syncPermissions($after);
                AuditLog::create([
                    'action' => 'permissions_seeded', 'model_type' => Role::class, 'model_id' => $stationRole->id,
                    'old_values' => ['role' => $role, 'permissions' => $before],
                    'new_values' => ['role' => $role, 'permissions' => $after],
                ]);
            }
        }
    }
}
