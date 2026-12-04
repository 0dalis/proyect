<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Qué pasa con un bono o prestación cuando el empleado trabajó solo parte de la
 * ventana (entró o se dio de baja a la mitad): prorate = se exige y paga en
 * proporción a los días laborables que cubrió; none = esa ventana no se paga.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bonus_rules', function (Blueprint $table) {
            $table->string('partial_period', 10)->default('prorate')->after('requires_rule_ids');
        });
    }

    public function down(): void
    {
        Schema::table('bonus_rules', function (Blueprint $table) {
            $table->dropColumn('partial_period');
        });
    }
};
