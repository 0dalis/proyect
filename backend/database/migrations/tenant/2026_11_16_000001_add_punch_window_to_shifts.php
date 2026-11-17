<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ventana para checar por turno: la entrada se acepta desde N minutos antes
 * del inicio y la salida hasta N minutos después del fin. Fuera de ella (o en
 * descanso/festivo) solo RH puede registrar a mano.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->unsignedSmallInteger('early_checkin_minutes')->default(120)->after('absence_after_minutes');
            $table->unsignedSmallInteger('late_checkout_minutes')->default(240)->after('early_checkin_minutes');
        });
    }

    public function down(): void
    {
        Schema::table('shifts', function (Blueprint $table) {
            $table->dropColumn(['early_checkin_minutes', 'late_checkout_minutes']);
        });
    }
};
