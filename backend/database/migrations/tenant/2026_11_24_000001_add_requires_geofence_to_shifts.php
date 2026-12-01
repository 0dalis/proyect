<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La geocerca se pide por turno: sin marcar, la checada por app solo valida
 * la hora contra el turno (para empresas que no quieren atar a sus empleados
 * a una oficina, o turnos de campo). Los turnos de oficinas que ya tienen
 * ubicación la siguen pidiendo, para no cambiarles nada.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->boolean('requires_geofence')->default(false)->after('late_checkout_minutes');
        });

        DB::table('shifts')
            ->whereIn('office_id', DB::table('offices')->whereNotNull('latitude')->whereNotNull('longitude')->select('id'))
            ->update(['requires_geofence' => true]);
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('requires_geofence');
        });
    }
};
