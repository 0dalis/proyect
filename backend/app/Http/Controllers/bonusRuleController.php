<?php

namespace App\Http\Controllers;

use App\Models\BonusRule;
use App\Models\Holiday;
use App\Models\Employee;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Bonos (premios de puntualidad, asistencia...) y prestaciones (vales de
 * despensa, fondo de ahorro, transporte). Mismo motor y misma tabla; kind
 * los separa. El cálculo vive en functions::payrollCalculate.
 */
class bonusRuleController extends Controller{
    use functions;

    /** Métricas que solo pueden subir dentro de una ventana: si ya pasaron el límite, el bono se perdió. */
    private const GROWING_METRICS = [
        'lates', 'unjustified_lates', 'absences', 'unjustified_absences',
        'early_leaves', 'minutes_late',
    ];

    public function index(): JsonResponse{
        $company = app(TenantManager::class)->currentOrFail();

        return response()->json([
            'rules' => BonusRule::query()->latest()->get(),
            'metrics' => self::SUMMARY_METRICS,
            'operators' => self::PAYROLL_OPERATORS,
            'periods' => BonusRule::PERIODS,
            'benefit_types' => BonusRule::BENEFIT_TYPES,
            // Para el aviso de tope IMSS de los vales de despensa (40 % de la UMA diaria por día)
            'food_vouchers_monthly_cap' => round(config('payroll.uma_daily') * config('payroll.food_vouchers_uma_share') * 30.4, 2),
            'settings' => [
                'deduct_seventh_day' => $company->deduct_seventh_day,
            ],
        ]);
    }

    public function store(Request $request): JsonResponse{
        return response()->json(BonusRule::query()->create($this->validated($request)), 201);
    }

    public function update(Request $request, BonusRule $bonusRule): JsonResponse{
        $bonusRule->update($this->validated($request, $bonusRule));

        return response()->json($bonusRule);
    }

    public function destroy(BonusRule $bonusRule): JsonResponse{
        $bonusRule->delete();

        // Las demás reglas que lo exigían dejan de exigirlo
        BonusRule::query()->whereNotNull('requires_rule_ids')->get()
            ->filter(fn (BonusRule $rule) => in_array($bonusRule->id, array_map('intval', $rule->requires_rule_ids), true))
            ->each(fn (BonusRule $rule) => $rule->update([
                'requires_rule_ids' => array_values(array_diff(array_map('intval', $rule->requires_rule_ids), [$bonusRule->id])) ?: null,
            ]));

        return response()->json(status: 204);
    }

    /**
     * "Mi mes" del empleado: cómo va en cada bono de la ventana actual
     * (p. ej. "llevas 2 retardos: con 1 más bajas de $400 a $200").
     * Solo bonos activos, visibles para empleados y que le aplican.
     */
    public function progress(Request $request): JsonResponse{
        $employee = Employee::query()->with('shift', 'office')->find($request->user()->employee_id);

        if (! $employee) {
            return response()->json(['rules' => []]);
        }

        $today = now($employee->office?->timezone ?? config('app.timezone'))->startOfDay();
        $rules = BonusRule::query()
            ->where('kind', BonusRule::KIND_BONUS)
            ->where('is_active', true)
            ->where('visible_to_employees', true)
            ->get()
            ->filter(fn (BonusRule $rule) => $rule->appliesTo($employee->id));
        $allRules = BonusRule::query()->get()->keyBy('id');

        $items = $rules->map(function (BonusRule $rule) use ($employee, $today, $allRules) {
            [$start, $end] = $this->bonusWindowContaining($rule->period, $today);
            // Días laborables con datos (desde su inicio de registro): sin ninguno no hay avance que mostrar
            ['covered' => $covered, 'total' => $total] = $this->windowCoverage($employee, $start, $end, Holiday::between($start, $end));
            $partial = $covered > 0 && $covered < $total;
            if ($covered === 0 || ($partial && $rule->partial_period === BonusRule::PARTIAL_NONE)) {
                return [
                    'rule_id' => $rule->id,
                    'name' => $rule->name,
                    'period' => $rule->period,
                    'window' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
                    'status' => $covered === 0 ? 'no_data' : 'not_eligible',
                    'coverage' => ['covered' => $covered, 'total' => $total],
                ];
            }
            $metrics = $this->summaryForEmployees(collect([$employee]), $start, $today->copy()->endOfDay())[$employee->id];
            // Base 100 solo para saber SI lo va ganando (un % sobre base 0 daría 0)
            $prorated = $this->payrollProratedMetrics($metrics, $covered, $total);
            $ratio = $total > 0 ? $covered / $total : 1;
            $earned = $this->payrollRuleAmount($rule, $allRules, $prorated, 100.0, $employee->id);
            $limit = $this->progressLimit($rule);
            $value = $limit ? ($metrics[$limit['metric']] ?? 0) : null;
            // Parcial: el límite que se le exige es proporcional (2 faltas en 21 días = 0 en 7)
            if ($limit && $partial) {
                $limit['max'] = (int) floor($limit['max'] * $ratio);
            }

            // on_track: hoy lo gana (la ventana sigue abierta, puede cambiar).
            // lost: la métrica que manda solo puede subir y ya pasó el límite.
            // pending: hoy no lo gana pero aún puede (p. ej. "mínimo 10 días trabajados").
            $lost = $earned <= 0 && $limit && in_array($limit['metric'], self::GROWING_METRICS, true) && $value > $limit['max'];

            return [
                'rule_id' => $rule->id,
                'name' => $rule->name,
                'period' => $rule->period,
                'window' => ['from' => $start->toDateString(), 'to' => $end->toDateString()],
                'metric' => $limit['metric'] ?? null,
                'metric_label' => $limit ? self::SUMMARY_METRICS[$limit['metric']] : null,
                'value' => $value,
                // Máximo permitido para conservar el bono (o el escalón actual)
                'limit' => $limit['max'] ?? null,
                'amount_type' => $rule->amount_type,
                // Monto (o %) que lleva ganado ahora y el que tendría con una más
                'amount_now' => $earned > 0 ? round(($this->payrollTierAmount($rule, $prorated) ?? 0) * $ratio, 2) : 0,
                'amount_next' => $value === null ? null : round(($this->payrollTierAmount($rule, $this->payrollProratedMetrics([...$metrics, $limit['metric'] => $value + 1], $covered, $total)) ?? 0) * $ratio, 2),
                'requires' => collect($rule->requires_rule_ids ?? [])->map(fn ($id) => $allRules[(int) $id]?->name)->filter()->values(),
                'status' => $earned > 0 ? 'on_track' : ($lost ? 'lost' : 'pending'),
                // Entró a media ventana: se le exige y paga en proporción ("7 de 21 días")
                'coverage' => $partial ? ['covered' => $covered, 'total' => $total] : null,
            ];
        })->values();

        return response()->json(['rules' => $items]);
    }

    /**
     * Métrica que "manda" en el bono y su máximo permitido: la de los escalones
     * (hasta el último escalón) o la primera condición de tipo "menos de".
     *
     * @return array{metric: string, max: float}|null
     */
    private function progressLimit(BonusRule $rule): ?array{
        if (! empty($rule->tiers)) {
            return ['metric' => $rule->tier_metric, 'max' => (float) collect($rule->tiers)->max('max')];
        }

        foreach ($rule->conditions ?? [] as $condition) {
            $max = match ($condition['operator']) {
                '<' => (float) $condition['value'] - 1,
                '<=', '=' => (float) $condition['value'],
                default => null,
            };
            if ($max !== null) {
                return ['metric' => $condition['metric'], 'max' => $max];
            }
        }

        return null;
    }

    private function validated(Request $request, ?BonusRule $current = null): array{
        $isBenefit = $request->input('kind') === BonusRule::KIND_BENEFIT;
        $isPercent = $request->input('amount_type') === 'percent';
        $hasTiers = ! empty($request->input('tiers'));

        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['sometimes', Rule::in([BonusRule::KIND_BONUS, BonusRule::KIND_BENEFIT])],
            'benefit_type' => ['nullable', Rule::requiredIf($isBenefit), Rule::in(array_keys(BonusRule::BENEFIT_TYPES))],
            'period' => ['required', Rule::in(array_keys(BonusRule::PERIODS))],
            'amount_type' => ['required', 'in:fixed,percent'],
            // Con escalones el monto sale de cada escalón
            'amount' => [Rule::requiredIf(! $hasTiers), 'nullable', 'numeric', 'min:0', Rule::when($isPercent, ['max:100'])],
            'tier_metric' => ['nullable', Rule::requiredIf($hasTiers), Rule::in(array_keys(self::SUMMARY_METRICS))],
            'tiers' => ['nullable', 'array', 'max:10'],
            'tiers.*.max' => ['required', 'numeric', 'min:0', 'distinct'],
            'tiers.*.amount' => ['required', 'numeric', 'min:0', Rule::when($isPercent, ['max:100'])],
            // Los bonos necesitan al menos una condición; las prestaciones pueden no tener
            'conditions' => [Rule::requiredIf(! $isBenefit && ! $hasTiers), 'array', Rule::when(! $isBenefit && ! $hasTiers, ['min:1']), 'max:10'],
            'conditions.*.metric' => ['required', Rule::in(array_keys(self::SUMMARY_METRICS))],
            'conditions.*.operator' => ['required', Rule::in(self::PAYROLL_OPERATORS)],
            'conditions.*.value' => ['required', 'numeric', 'min:0'],
            'employee_ids' => ['nullable', 'array'],
            'employee_ids.*' => [$this->tenantExists('employees')],
            'requires_rule_ids' => ['nullable', 'array', 'max:10'],
            'requires_rule_ids.*' => ['integer', $this->tenantExists('bonus_rules')],
            'visible_to_employees' => ['boolean'],
            // Entró o se dio de baja a media ventana: proporcional o no se paga
            'partial_period' => ['sometimes', 'in:'.BonusRule::PARTIAL_PRORATE.','.BonusRule::PARTIAL_NONE],
            'is_active' => ['boolean'],
        ], [
            'conditions.required' => 'Agrega al menos una condición o escalones.',
            'tiers.*.max.distinct' => 'Cada escalón necesita un límite distinto.',
            'benefit_type.required' => 'Elige el tipo de prestación.',
        ]);

        $data['kind'] ??= $current->kind ?? BonusRule::KIND_BONUS;
        $data['conditions'] ??= [];
        $data['amount'] ??= 0;
        if (! $isBenefit) {
            $data['benefit_type'] = null;
        }
        // Escalones ordenados de menor a mayor límite; sin escalones no hay métrica de escalón
        $data['tiers'] = $hasTiers ? collect($data['tiers'])->sortBy('max')->values()->all() : null;
        if (! $hasTiers) {
            $data['tier_metric'] = null;
        }
        $data['requires_rule_ids'] = $this->validRequirements($data['requires_rule_ids'] ?? [], $current);

        return $data;
    }

    /**
     * Requisitos sin repetir, sin la propia regla y sin ciclos
     * (A exige B y B exige A haría imposible ganar cualquiera).
     *
     * @param  list<int>  $ids
     * @return list<int>|null
     */
    private function validRequirements(array $ids, ?BonusRule $current): ?array{
        $ids = array_values(array_unique(array_map('intval', $ids)));

        if ($current && in_array($current->id, $ids, true)) {
            throw ValidationException::withMessages(['requires_rule_ids' => 'Un bono no puede requerirse a sí mismo.']);
        }

        if ($current && $ids) {
            $graph = BonusRule::query()->get()->mapWithKeys(fn (BonusRule $rule) => [
                $rule->id => array_map('intval', $rule->requires_rule_ids ?? []),
            ])->all();
            $graph[$current->id] = $ids;

            // ¿Desde los requisitos se llega de vuelta a esta regla?
            $pending = $ids;
            $seen = [];
            while ($pending) {
                $id = array_pop($pending);
                if ($id === $current->id) {
                    throw ValidationException::withMessages([
                        'requires_rule_ids' => 'Esos bonos se requieren entre sí en círculo: ninguno se podría ganar.',
                    ]);
                }
                if (isset($seen[$id])) {
                    continue;
                }
                $seen[$id] = true;
                array_push($pending, ...($graph[$id] ?? []));
            }
        }

        return $ids ?: null;
    }
}
