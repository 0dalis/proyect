<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajustes de bonos y pre-nómina por empresa:
 * - lates_per_absence: cada N retardos sin justificar cuentan como 1 falta,
 *   SOLO para evaluar bonos (métrica absences_for_bonus). Nunca descuenta
 *   salario: cobrar un día trabajado sería una multa (LFT art. 107).
 * - deduct_seventh_day: cada falta injustificada descuenta además 1/6 del
 *   sueldo diario (séptimo día proporcional, LFT art. 69).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedTinyInteger('lates_per_absence')->nullable()->after('bonuses_enabled');
            $table->boolean('deduct_seventh_day')->default(false)->after('lates_per_absence');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['lates_per_absence', 'deduct_seventh_day']);
        });
    }
};
