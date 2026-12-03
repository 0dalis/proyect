<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tolerancia de salida: salir hasta N minutos antes del fin del turno cuenta
 * como a tiempo (alcanzar el camión...). minutes_early y recorded_at guardan
 * lo que pasó de verdad.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->unsignedSmallInteger('early_leave_tolerance_minutes')->default(9)->after('absence_after_minutes');
        });

        // Las salidas ya registradas dentro de la tolerancia nueva dejan de contar como anticipadas
        DB::table('attendance_records')
            ->where('type', 'check_out')
            ->where('status', 'early_leave')
            ->where('minutes_early', '<=', 9)
            ->update(['status' => 'on_time', 'is_justified' => false]);
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn('early_leave_tolerance_minutes');
        });
    }
};
