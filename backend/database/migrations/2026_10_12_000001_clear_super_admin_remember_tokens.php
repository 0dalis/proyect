<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Invalida las cookies "recuérdame" emitidas antes de quitar esa opción
 * del login del Super Admin: sin token en la BD no reviven la sesión.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('super_admins')->whereNotNull('remember_token')->update(['remember_token' => null]);
    }

    public function down(): void {}
};
