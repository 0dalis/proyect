<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Hasta qué día se ve un aviso en "Noticias empresa" (kiosko y app). Antes eran
 * 30 días fijos desde que se creó: a los que ya están en el kiosko se les pone
 * ese mismo término, así nada cambia de golpe.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->date('kiosk_until')->nullable()->after('show_on_kiosk');
        });

        $db = Schema::getConnection();
        $db->table('announcements')->where('show_on_kiosk', true)->whereNotNull('created_at')->orderBy('id')
            ->each(fn (object $a) => $db->table('announcements')->where('id', $a->id)->update([
                'kiosk_until' => Carbon::parse($a->created_at)->addDays(30)->toDateString(),
            ]));
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropColumn('kiosk_until');
        });
    }
};
