<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cupones de descuento que crea el Super Admin. Cada uno es un cupón y un
 * código de promoción en Stripe; aquí queda la copia para validarlo en el
 * modal de planes y contar cuántas empresas lo usaron.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name', 120);
            // percent = porcentaje; amount = monto fijo en pesos
            $table->string('discount_type', 10);
            $table->decimal('value', 10, 2);
            // once = primer cobro; repeating = durante duration_in_months; forever = siempre
            $table->string('duration', 10);
            $table->unsignedSmallInteger('duration_in_months')->nullable();
            // Planes donde aplica (ids); vacío = todos los de pago
            $table->json('plan_ids')->nullable();
            $table->unsignedInteger('max_redemptions')->nullable();
            $table->unsignedInteger('times_redeemed')->default(0);
            $table->timestamp('expires_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->string('stripe_coupon_id')->nullable();
            $table->string('stripe_promotion_code_id')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
    }
};
