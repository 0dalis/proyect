<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Días que se guardan las fotos del lugar de trabajo al checar (app, cámara trasera).
 * 0 = el plan no incluye fotos. Los adjuntos de solicitudes no dependen de esto.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedSmallInteger('punch_photo_days')->default(0)->after('included_offices');
        });

        DB::table('plans')->whereIn('slug', ['basico', 'plus'])->update(['punch_photo_days' => 120]);
        DB::table('plans')->where('slug', 'premium')->update(['punch_photo_days' => 365]);
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('punch_photo_days');
        });
    }
};
