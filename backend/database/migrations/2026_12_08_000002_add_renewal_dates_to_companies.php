<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fechas de la suscripción para el panel (sin consultar a Stripe en cada visita):
 * - renews_at: próximo cobro (fin del periodo de Stripe; en prueba, el primer cobro).
 * - plan_ends_at: el dueño canceló la renovación; ese día la empresa pasa a Free.
 * - cancel_reason / cancel_comment: motivo opcional, lo ve el Super Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->timestamp('renews_at')->nullable()->after('trial_ends_at');
            $table->timestamp('plan_ends_at')->nullable()->after('renews_at');
            $table->timestamp('plan_end_reminder_sent_at')->nullable()->after('plan_ends_at');
            $table->string('cancel_reason', 40)->nullable()->after('plan_end_reminder_sent_at');
            $table->string('cancel_comment', 1000)->nullable()->after('cancel_reason');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['renews_at', 'plan_ends_at', 'plan_end_reminder_sent_at', 'cancel_reason', 'cancel_comment']);
        });
    }
};
