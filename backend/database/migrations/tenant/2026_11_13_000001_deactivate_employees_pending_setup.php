<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Los empleados sin organizar (sin oficina, turno, área o tipo) quedan
 * inactivos hasta completarlos; los que ya estaban activos se igualan.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('employees')
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('office_id')->orWhereNull('shift_id')
                ->orWhereNull('area_id')->orWhereNull('employment_type'))
            ->update(['status' => 'inactive']);
    }

    // No se sabe cuáles eran activos antes: no se revierte
    public function down(): void {}
};
