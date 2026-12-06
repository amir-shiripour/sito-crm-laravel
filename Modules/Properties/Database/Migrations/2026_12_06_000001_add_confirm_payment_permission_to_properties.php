<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $guard = 'web';

        $permission = Permission::firstOrCreate(
            ['name' => 'properties.bookings.confirm_payment', 'guard_name' => $guard],
            ['display_name' => 'تأیید پرداخت و قطعی‌سازی رزروها']
        );

        foreach (['super-admin', 'admin'] as $sysRole) {
            $role = Role::where('name', $sysRole)->where('guard_name', $guard)->first();
            if ($role && !$role->hasPermissionTo($permission)) {
                $role->givePermissionTo($permission);
            }
        }

        // اطمینان از عدم تخصیص این مجوز به نقش میزبان
        $hostRole = Role::where('name', 'property_host')->where('guard_name', $guard)->first();
        if ($hostRole && $hostRole->hasPermissionTo($permission)) {
            $hostRole->revokePermissionTo($permission);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $permission = Permission::where('name', 'properties.bookings.confirm_payment')->where('guard_name', 'web')->first();
        if ($permission) {
            $permission->roles()->detach();
            $permission->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
