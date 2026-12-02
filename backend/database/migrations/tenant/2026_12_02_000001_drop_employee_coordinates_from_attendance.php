<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Privacidad: las coordenadas del celular solo validan la zona de la oficina al checar
 * y nunca se guardan. Borra las que quedaron de antes junto con sus columnas; como
 * prueba de la validación queda distance_meters (la distancia a la oficina).
 * Irreversible: down() recrea las columnas vacías, los datos no vuelven.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'accuracy_meters']);
        });
    }

    public function down(): void
    {
        Schema::table('attendance_records', function (Blueprint $table) {
            $table->decimal('latitude', 10, 7)->nullable()->after('overtime_minutes');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            $table->decimal('accuracy_meters', 8, 2)->nullable()->after('longitude');
        });
    }
};
