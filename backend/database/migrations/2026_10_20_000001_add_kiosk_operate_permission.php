<?php

use App\Traits\functions;
use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Modo kiosko en la app: el permiso nuevo se da al Admin de las empresas que
 * ya existen (las nuevas lo reciben con Permission::defaultsFor).
 */
return new class extends Migration
{
    public function up(): void
    {
        (new class { use functions; })->ensurePermissionsExist();

        RoleModel::query()->where('name', Role::Admin->value)
            ->each(fn (RoleModel $role) => $role->givePermissionTo(Permission::KioskOperate->value));

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        PermissionModel::query()->where('name', Permission::KioskOperate->value)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
