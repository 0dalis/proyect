<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Correos masivos del Super Admin (diseñados con el editor visual) a los
 * dueños de empresa, filtrados por plan y estado. Los dueños pueden darse de
 * baja de estos correos desde el enlace del pie.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('email_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('subject', 160);
            // HTML final con estilos en línea (lo que se envía) y el proyecto del editor (para seguir editando)
            $table->longText('html')->nullable();
            $table->longText('design')->nullable();
            // Filtros: ids de planes y estados de empresa; vacío = todos
            $table->json('plan_ids')->nullable();
            $table->json('statuses')->nullable();
            $table->string('status', 20)->default('draft')->index();
            $table->unsignedInteger('recipients_count')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('super_admins')->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('marketing_unsubscribed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('marketing_unsubscribed_at'));
        Schema::dropIfExists('email_campaigns');
    }
};
