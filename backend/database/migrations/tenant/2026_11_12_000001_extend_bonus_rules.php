<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bonos y prestaciones (v1):
 * - kind: 'bonus' (premios de puntualidad, asistencia...) o 'benefit'
 *   (prestaciones: vales de despensa, fondo de ahorro, transporte). Usan el
 *   mismo motor: condiciones, empleados, monto y periodo.
 * - tiers + tier_metric: escalones de monto según una métrica, p. ej.
 *   0 retardos → $1000, 1-2 → $400. Si tiers es null se usa amount.
 * - requires_rule_ids: bonos que hay que ganar en la misma ventana para que
 *   este cuente (p. ej. puntualidad exige asistencia).
 * - visible_to_employees: el empleado ve su avance en "Mi mes".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bonus_rules', function (Blueprint $table) {
            $table->string('kind', 10)->default('bonus')->after('name');
            // Solo prestaciones: food_vouchers (vales de despensa, aviso de tope IMSS), savings_fund, transport, other
            $table->string('benefit_type', 20)->nullable()->after('kind');
            $table->string('tier_metric', 40)->nullable()->after('amount');
            $table->json('tiers')->nullable()->after('tier_metric');
            $table->json('requires_rule_ids')->nullable()->after('employee_ids');
            $table->boolean('visible_to_employees')->default(true)->after('requires_rule_ids');
        });
    }

    public function down(): void
    {
        Schema::table('bonus_rules', function (Blueprint $table) {
            $table->dropColumn(['kind', 'benefit_type', 'tier_metric', 'tiers', 'requires_rule_ids', 'visible_to_employees']);
        });
    }
};
