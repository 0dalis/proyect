<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Módulos de la app móvil:
 * - employee_requests.attachment_path: foto o PDF opcional (receta, comprobante).
 * - employees.home_office_days_per_month: cupo de días que el empleado puede pedir.
 * - company_days: días especiales que define RH. remote = toda la empresa (u
 *   oficinas) trabaja desde casa (p. ej. manifestación); office = los remotos
 *   deben ir a la oficina.
 * - events / event_responses: capacitaciones y eventos con confirmación.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employee_requests', function (Blueprint $table) {
            $table->string('attachment_path')->nullable()->after('reason');
        });

        Schema::table('employees', function (Blueprint $table) {
            $table->unsignedTinyInteger('home_office_days_per_month')->default(0)->after('work_mode');
        });

        Schema::create('company_days', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->date('date');
            $table->string('mode', 10);
            $table->string('reason', 200);
            // null = toda la empresa
            $table->json('office_ids')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();
            $table->index(['company_id', 'date']);
        });

        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('company_id')->index();
            $table->unsignedBigInteger('author_user_id');
            $table->string('title', 150);
            $table->text('description')->nullable();
            $table->string('image_path')->nullable();
            $table->string('location', 200)->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            // all | areas | offices | roles | employees (igual que Avisos)
            $table->string('audience_type')->default('all');
            $table->json('audience_ids')->nullable();
            $table->timestamps();
        });

        Schema::create('event_employee', function (Blueprint $table) {
            $table->foreignId('event_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            // null = sin responder; going | not_going
            $table->string('response', 10)->nullable();
            $table->string('reason', 300)->nullable();
            $table->timestamp('responded_at')->nullable();
            $table->primary(['event_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('event_employee');
        Schema::dropIfExists('events');
        Schema::dropIfExists('company_days');
        Schema::table('employees', fn (Blueprint $table) => $table->dropColumn('home_office_days_per_month'));
        Schema::table('employee_requests', fn (Blueprint $table) => $table->dropColumn('attachment_path'));
    }
};
