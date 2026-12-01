<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Number;

// Cupón de descuento (copia local del cupón + código de promoción de Stripe)
class Coupon extends Model{
    public const PERCENT = 'percent';
    public const AMOUNT = 'amount';
    public const TYPES = [
        self::PERCENT => 'Porcentaje',
        self::AMOUNT => 'Monto fijo',
    ];

    public const ONCE = 'once';
    public const REPEATING = 'repeating';
    public const FOREVER = 'forever';
    public const DURATIONS = [
        self::ONCE => 'Solo el primer cobro',
        self::REPEATING => 'Varios meses',
        self::FOREVER => 'Siempre',
    ];

    protected $connection = 'central';
    protected $table = 'coupons';
    protected $fillable = [
        'code',
        'name',
        'discount_type',
        'value',
        'duration',
        'duration_in_months',
        'plan_ids',
        'max_redemptions',
        'expires_at',
        'is_active',
    ];
    protected $casts = [
        'value' => 'decimal:2',
        'duration_in_months' => 'integer',
        'plan_ids' => 'array',
        'max_redemptions' => 'integer',
        'times_redeemed' => 'integer',
        'expires_at' => 'datetime',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void{
        static::saving(fn (Coupon $coupon) => $coupon->code = self::normalize($coupon->code));
    }

    public static function normalize(?string $code): string{
        return mb_strtoupper(trim((string) $code));
    }

    public static function findByCode(?string $code): ?self{
        return self::query()->where('code', self::normalize($code))->first();
    }

    /** Por qué no se puede usar, o null si sí. */
    public function unavailableReason(?Plan $plan = null): ?string{
        return match (true) {
            ! $this->is_active => 'Este cupón ya no está activo.',
            $this->expires_at?->isPast() ?? false => 'Este cupón ya venció.',
            $this->max_redemptions !== null && $this->times_redeemed >= $this->max_redemptions => 'Este cupón ya se usó el máximo de veces.',
            $plan && $plan->isFree() => 'Los cupones solo aplican a planes de pago.',
            $plan && ! $this->appliesTo($plan) => "Este cupón no aplica al plan {$plan->name}.",
            default => null,
        };
    }

    public function appliesTo(Plan $plan): bool{
        return empty($this->plan_ids) || in_array($plan->id, $this->plan_ids);
    }

    /** "30% de descuento durante 3 meses" */
    public function describe(): string{
        $discount = $this->discount_type === self::PERCENT
            ? rtrim(rtrim(number_format((float) $this->value, 2), '0'), '.').'% de descuento'
            : Number::currency((float) $this->value, 'MXN', 'es_MX').' de descuento';

        return $discount.match ($this->duration) {
            self::ONCE => ' en tu primer cobro',
            self::REPEATING => " durante {$this->duration_in_months} ".($this->duration_in_months === 1 ? 'mes' : 'meses'),
            default => ' en todos tus cobros',
        };
    }

    // Lo que necesita el modal para mostrar el precio con descuento
    public function toPublicArray(): array{
        return [
            'code' => $this->code,
            'description' => $this->describe(),
            'discount_type' => $this->discount_type,
            'value' => (float) $this->value,
            'duration' => $this->duration,
            'duration_in_months' => $this->duration_in_months,
            'plans' => empty($this->plan_ids) ? null : Plan::query()->whereIn('id', $this->plan_ids)->pluck('slug')->all(),
        ];
    }
}
