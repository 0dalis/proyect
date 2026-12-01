<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Cada N retardos = 1 falta (solo bonos)" sale de Configuración: cada bono lo
 * expresa con sus condiciones (faltas sin justificar + retardos sin justificar).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('lates_per_absence');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedTinyInteger('lates_per_absence')->nullable()->after('bonuses_enabled');
        });
    }
};
