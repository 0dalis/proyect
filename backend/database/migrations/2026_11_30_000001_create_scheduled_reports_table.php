<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reportes de asistencia que se envían solos por correo (Plus y Premium):
 * hasta 4 por empresa, semanales, quincenales o mensuales. Vive en la base
 * central para que un solo comando revise todas las empresas; las áreas y
 * empleados elegidos son ids de la base de la empresa.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('scheduled_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            // weekly: weekday (1-7) · biweekly: dos días del mes · monthly: un día (0 = último día)
            $table->string('frequency', 10);
            $table->unsignedTinyInteger('weekday')->nullable();
            $table->json('month_days')->nullable();
            $table->string('send_time', 5);
            // all | areas | employees
            $table->string('employees_scope', 10)->default('all');
            $table->json('area_ids')->nullable();
            $table->json('employee_ids')->nullable();
            $table->string('format', 4);
            $table->string('detail', 10)->default('summary');
            $table->json('recipients');
            $table->boolean('include_payroll')->default(false);
            $table->timestamp('payroll_acknowledged_at')->nullable();
            $table->boolean('include_bonuses')->default(false);
            $table->boolean('is_active')->default(true);
            // Lo mandaron a mano: el próximo envío automático se omite
            $table->boolean('skip_next_run')->default(false);
            $table->timestamp('next_run_at')->nullable()->index();
            $table->timestamp('last_sent_at')->nullable();
            $table->string('last_status', 10)->nullable();
            $table->string('last_error')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('scheduled_reports');
    }
};
