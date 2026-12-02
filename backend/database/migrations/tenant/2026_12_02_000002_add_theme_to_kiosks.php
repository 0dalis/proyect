<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tema de la pantalla del kiosko web (light, dark o system), elegido desde el panel.
 * Solo el kiosko web: el modo kiosko de la app móvil sigue el tema del celular.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('kiosks', function (Blueprint $table) {
            $table->string('theme', 10)->default('light')->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('kiosks', function (Blueprint $table) {
            $table->dropColumn('theme');
        });
    }
};
