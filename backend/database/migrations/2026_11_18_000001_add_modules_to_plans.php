<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Módulos por plan (lista JSON de App\Enums\PlanModule) en lugar del flag
 * includes_payroll. Los planes existentes conservan lo que ya tenían: todo,
 * menos pre-nómina y bonos si no los incluían.
 */
return new class extends Migration
{
    // Copia fija: la migración no debe cambiar si el enum crece
    private const ALL = ['payroll', 'bonuses', 'announcements', 'events', 'kiosks', 'reports', 'audit'];

    public function up(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->json('modules')->nullable()->after('features');
        });

        $withoutPayroll = array_values(array_diff(self::ALL, ['payroll', 'bonuses']));
        DB::table('plans')->where('includes_payroll', true)->update(['modules' => json_encode(self::ALL)]);
        DB::table('plans')->where('includes_payroll', false)->update(['modules' => json_encode($withoutPayroll)]);

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('includes_payroll');
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->boolean('includes_payroll')->default(false)->after('features');
        });

        DB::table('plans')->where('modules', 'like', '%"payroll"%')->update(['includes_payroll' => true]);

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn('modules');
        });
    }
};
