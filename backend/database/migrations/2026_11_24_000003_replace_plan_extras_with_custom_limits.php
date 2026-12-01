<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Se quitan los bloques de empleados y las oficinas extra (Stripe nunca los
 * cobró): quien necesite más sube de plan o pide un plan a la medida. Para
 * eso, el Super Admin puede fijar límites propios por empresa. Las empresas
 * que ya tenían extras conservan su capacidad como límite propio.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedInteger('custom_employee_limit')->nullable()->after('plan_id');
            $table->unsignedInteger('custom_office_limit')->nullable()->after('custom_employee_limit');
        });

        DB::table('companies')
            ->join('plans', 'plans.id', '=', 'companies.plan_id')
            ->where('companies.extra_employee_blocks', '>', 0)
            ->update(['companies.custom_employee_limit' => DB::raw('plans.included_employees + companies.extra_employee_blocks * plans.employee_block_size')]);

        DB::table('companies')
            ->join('plans', 'plans.id', '=', 'companies.plan_id')
            ->where('companies.extra_offices', '>', 0)
            ->update(['companies.custom_office_limit' => DB::raw('plans.included_offices + companies.extra_offices')]);

        Schema::table('companies', function (Blueprint $table) {
            $table->dropColumn(['extra_employee_blocks', 'extra_offices']);
        });

        Schema::table('plans', function (Blueprint $table) {
            $table->dropColumn([
                'employee_block_size',
                'employee_block_price',
                'extra_office_price',
                'stripe_employee_block_price_id',
                'stripe_extra_office_price_id',
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('plans', function (Blueprint $table) {
            $table->unsignedInteger('employee_block_size')->default(10);
            $table->decimal('employee_block_price', 10, 2)->default(0);
            $table->decimal('extra_office_price', 10, 2)->default(0);
            $table->string('stripe_employee_block_price_id')->nullable();
            $table->string('stripe_extra_office_price_id')->nullable();
        });

        Schema::table('companies', function (Blueprint $table) {
            $table->unsignedInteger('extra_employee_blocks')->default(0);
            $table->unsignedInteger('extra_offices')->default(0);
            $table->dropColumn(['custom_employee_limit', 'custom_office_limit']);
        });
    }
};
