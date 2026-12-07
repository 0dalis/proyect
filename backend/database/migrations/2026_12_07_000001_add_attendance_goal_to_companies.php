<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meta de asistencia diaria (%) que el dueño fija en Configuración: el inicio
 * marca los días de la tendencia que quedaron debajo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedTinyInteger('attendance_goal')->default(90)->after('deduct_seventh_day');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('attendance_goal');
        });
    }
};
