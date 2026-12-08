<?php

namespace App\Models;

use App\Enums\CompanyStatus;
use App\Enums\PlanModule;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Billable;

class Company extends Model{
    use Billable, HasFactory;

    // Sin letras o números que se confundan (O/0, I/1/L)
    private const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    private const CODE_LENGTH = 8;

    protected $connection = 'central';
    protected $table = 'companies';
    protected $fillable = [
        'name',
        // Letras del código del empleado (JASY-0005); el número de cada empleado no cambia
        'employee_code_prefix',
        'logo_path',
        'brand_color',
        'slug',
        'plan_id',
        'status',
        // Plan a la medida: límites propios que fija el Super Admin (vacío = los del plan)
        'custom_employee_limit',
        'custom_office_limit',
        'employees_can_use_web',
        'payroll_enabled',
        'bonuses_enabled',
        // Pre-nómina: séptimo día proporcional
        'deduct_seventh_day',
        // Meta de asistencia diaria (%) del inicio
        'attendance_goal',
        'timezone',
        'trial_ends_at',
        'billing_interval',
    ];
    protected $casts = [
        'status' => CompanyStatus::class,
        'custom_employee_limit' => 'integer',
        'custom_office_limit' => 'integer',
        'employees_can_use_web' => 'boolean',
        'payroll_enabled' => 'boolean',
        'bonuses_enabled' => 'boolean',
        'deduct_seventh_day' => 'boolean',
        'attendance_goal' => 'integer',
        'trial_ends_at' => 'datetime',
        'renews_at' => 'datetime',
        'plan_ends_at' => 'datetime',
        'plan_end_reminder_sent_at' => 'datetime',
        'trial_reminder_sent_at' => 'datetime',
        'trial_charge_notice_sent_at' => 'datetime',
        'activated_at' => 'datetime',
        'suspended_at' => 'datetime',
        'onboarding_accepted_at' => 'datetime',
        'past_due_since' => 'datetime',
        'deletion_requested_at' => 'datetime',
        'deletion_scheduled_for' => 'datetime',
    ];

    public function plan(): BelongsTo{
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function users(): HasMany{
        return $this->hasMany(User::class, 'company_id');
    }

    public function owner(): HasOne{
        return $this->hasOne(User::class, 'company_id')->where('is_owner', true);
    }

    protected static function booted(): void{
        static::creating(function (Company $company) {
            $company->code ??= self::generateCode();
        });
    }

    // Código único de la empresa: los empleados lo usan para entrar a la app
    public static function generateCode(): string{
        do {
            $code = '';
            for ($i = 0; $i < self::CODE_LENGTH; $i++) {
                $code .= self::CODE_ALPHABET[random_int(0, strlen(self::CODE_ALPHABET) - 1)];
            }
        } while (self::query()->where('code', $code)->exists());

        return $code;
    }

    public static function normalizeCode(?string $code): string{
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));
    }

    // El plan decide: si lo incluye, el dueño lo ve; los demás según sus permisos
    public function moduleAvailable(PlanModule|string $module): bool{
        $module = $module instanceof PlanModule ? $module : PlanModule::tryFrom($module);

        return $module !== null && $this->plan->hasModule($module);
    }

    /** @return list<string> módulos que la empresa puede usar ahora (para el panel) */
    public function availableModules(): array{
        return array_values(array_filter(PlanModule::values(), fn (string $module) => $this->moduleAvailable($module)));
    }

    /**
     * Desde cuándo existe la empresa en el sistema (registro o activación, la
     * más antigua), en su zona horaria. Pre-nómina y reportes no van antes.
     */
    public function startedOn(): Carbon{
        $dates = array_filter([$this->created_at, $this->activated_at]);
        $start = $dates ? min($dates) : now();

        // Fecha local de la empresa (un registro a las 23:00 en México no es "mañana" en UTC)
        return Carbon::parse(Carbon::parse($start)->setTimezone($this->timezone ?: config('app.timezone'))->toDateString());
    }

    // El límite propio nunca baja lo que da el plan (si sube de plan, gana el mayor)
    public function employeeLimit(): int{
        return max($this->plan->included_employees, (int) $this->custom_employee_limit);
    }

    /** null = ilimitadas (planes de pago); Free tiene 1. */
    // Primer cobro de la prueba: Stripe cobra un día antes de que termine (planSelectionController)
    public function firstChargeOn(): ?Carbon{
        return $this->trial_ends_at?->copy()->subDay();
    }

    // Con el pago vencido, el día en que billing:downgrade-overdue la pasa a Free
    public function downgradeOn(): ?Carbon{
        return $this->past_due_since?->copy()->addDays(\App\Mail\billing\mailPagoFallido::GRACE_DAYS);
    }

    // Días que se guardan las fotos de checada; 0 = su plan no incluye fotos
    public function punchPhotoDays(): int{
        return (int) $this->plan->punch_photo_days;
    }

    public function officeLimit(): ?int{
        return $this->plan->included_offices === null ? null : max($this->plan->included_offices, (int) $this->custom_office_limit);
    }

    public function officeLimitReached(int $offices): bool{
        $limit = $this->officeLimit();

        return $limit !== null && $offices >= $limit;
    }

    // Lo que Stripe cobra al mes: el plan (no hay extras)
    public function estimatedMonthlyPrice(): float{
        return (float) $this->plan->monthly_price;
    }

    /**
     * Qué hacer al llegar al límite: el siguiente plan que da más, o un plan a la medida.
     *
     * @param  'employees'|'offices'  $resource
     */
    public function upgradeHint(string $resource): string{
        $column = $resource === 'offices' ? 'included_offices' : 'included_employees';
        $limit = $resource === 'offices' ? $this->officeLimit() : $this->employeeLimit();

        // Sin límite no hay nada que sugerir
        if ($limit === null) {
            return '';
        }

        // null en el plan = ilimitadas
        $next = Plan::query()->where('is_active', true)->where('is_public', true)
            ->where(fn ($q) => $q->where($column, '>', $limit)->orWhereNull($column))
            ->orderBy('monthly_price')->first();

        if (! $next) {
            return '¿Necesitas más? Contáctanos y armamos un plan a la medida.';
        }

        $what = match (true) {
            $resource !== 'offices' => "hasta {$next->$column} empleados",
            $next->$column === null => 'oficinas ilimitadas',
            default => "hasta {$next->$column} ".($next->$column === 1 ? 'oficina' : 'oficinas'),
        };

        return "Cambia al plan {$next->name} ({$what}) desde Suscripción.";
    }

    /** "Llegaste al límite de 20 empleados de tu plan Básico. Cambia al plan Plus (hasta 50 empleados) desde Suscripción." */
    public function limitReachedMessage(string $resource): string{
        $limit = $resource === 'offices' ? $this->officeLimit() : $this->employeeLimit();
        $what = $resource === 'offices' ? ($limit === 1 ? 'oficina' : 'oficinas') : 'empleados';

        return "Llegaste al límite de {$limit} {$what} de tu plan {$this->plan->name}. ".$this->upgradeHint($resource);
    }

    // Correo que Stripe usa para la factura: el correo maestro
    public function stripeEmail(): ?string{
        return $this->owner?->email;
    }
}
