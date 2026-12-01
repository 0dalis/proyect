<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Oficinas ilimitadas: included_offices null = sin límite. Los planes de pago
 * cobran por empleados, no por sucursal (Free conserva 1 oficina). Los valores
 * de cada plan los pone el seeder o el Super Admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('included_offices')->nullable()->default(null)->change();
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('included_offices')->nullable(false)->default(1)->change();
        });
    }
};
