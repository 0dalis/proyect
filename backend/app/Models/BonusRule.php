<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/**
 * Regla de bono (kind = bonus) o prestación (kind = benefit). Las dos se
 * evalúan igual en la pre-nómina (functions::payrollRuleAmount):
 * empleados → condiciones (AND) → bonos requeridos → escalón o monto.
 *
 * - period: ventana de calendario que se revisa (weekly lunes-domingo,
 *   biweekly 1-15 / 16-fin, monthly mes completo). Se paga en la pre-nómina
 *   donde termina esa ventana.
 * - tiers: [{max, amount}] ordenados por max; gana el primero con
 *   tier_metric <= max. Null = monto único (amount).
 */
class BonusRule extends Model{
    use Auditable, BelongsToCompany;

    public const KIND_BONUS = 'bonus';
    public const KIND_BENEFIT = 'benefit';

    /** Tipos de prestación (solo kind = benefit). */
    public const BENEFIT_TYPES = [
        'food_vouchers' => 'Vales de despensa',
        'savings_fund' => 'Fondo de ahorro',
        'transport' => 'Ayuda de transporte',
        'other' => 'Otra prestación',
    ];

    /** Ventanas de calendario en las que se revisa cada regla. */
    public const PERIODS = [
        'weekly' => 'Semanal (lunes a domingo)',
        'biweekly' => 'Quincenal (1-15 y 16-fin de mes)',
        'monthly' => 'Mensual (mes calendario)',
    ];

    /**
     * Si el empleado trabajó solo parte de la ventana (entró o se dio de baja a la mitad):
     * prorate = se le exige y paga en proporción a los días; none = no se paga esa ventana.
     */
    public const PARTIAL_PRORATE = 'prorate';
    public const PARTIAL_NONE = 'none';

    protected $connection = 'tenant';
    protected $table = 'bonus_rules';
    protected $fillable = [
        'name',
        'kind',
        'benefit_type',
        'period',
        'amount_type',
        'amount',
        'tier_metric',
        'tiers',
        'conditions',
        'employee_ids',
        'requires_rule_ids',
        'visible_to_employees',
        'is_active',
        'partial_period',
    ];
    protected $casts = [
        'amount' => 'decimal:2',
        'tiers' => 'array',
        'conditions' => 'array',
        'employee_ids' => 'array',
        'requires_rule_ids' => 'array',
        'visible_to_employees' => 'boolean',
        'is_active' => 'boolean',
    ];
    protected $attributes = [
        'kind' => self::KIND_BONUS,
        'visible_to_employees' => true,
        'partial_period' => self::PARTIAL_PRORATE,
    ];

    /** ¿Aplica a este empleado? (employee_ids vacío = todos) */
    public function appliesTo(int $employeeId): bool{
        return empty($this->employee_ids) || in_array($employeeId, array_map('intval', $this->employee_ids), true);
    }
}
