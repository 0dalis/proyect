<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Letras del código del empleado (JASY-0005) elegidas por la empresa. Vacío =
 * se toman de los códigos que ya existen o del nombre la primera vez que hacen
 * falta (employeeCodePrefixFor) y desde ahí quedan fijas: renombrar la empresa
 * ya no cambia el prefijo ni reinicia la numeración.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->string('employee_code_prefix', 6)->nullable()->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn('employee_code_prefix');
        });
    }
};
