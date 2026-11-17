<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * App móvil:
 * - Cada sesión de la app es un celular ligado a su token de Sanctum
 *   (máximo 2 por usuario). Dueños y admins sin ficha de empleado también
 *   entran, así que employee_id deja de ser obligatorio.
 * - La foto opcional de la checada se liga por el client_uuid que manda la app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devices', function (Blueprint $table) {
            $table->unsignedBigInteger('employee_id')->nullable()->change();
            $table->unsignedBigInteger('user_id')->nullable()->after('employee_id')->index();
            $table->unsignedBigInteger('token_id')->nullable()->after('user_id')->index();
        });

        Schema::table('attendance_records', function (Blueprint $table) {
            $table->uuid('client_uuid')->nullable()->after('kiosk_id');
            $table->unique(['company_id', 'client_uuid']);
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropUnique(['company_id', 'client_uuid']);
            $table->dropColumn('client_uuid');
        });

        Schema::table('devices', function (Blueprint $table) {
            $table->dropColumn(['user_id', 'token_id']);
        });
    }
};
