<?php

namespace Tests\Feature;

use App\Enums\AttendanceChannel;
use App\Models\BonusRule;
use App\Models\Company;
use App\Models\Employee;
use App\Tenancy\TenantManager;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Bonos y prestaciones v1: ventanas de calendario (un bono mensual se paga en
 * la quincena donde termina el mes), escalones, bonos ligados, "N retardos =
 * 1 falta" solo para bonos, prestaciones, séptimo día proporcional y el
 * avance que ve el empleado en "Mi mes".
 *
 * Octubre de 2026: del jueves 1 al sábado 31, 22 días laborables (lunes a
 * viernes), sin festivos. Sueldo 7500 quincenal = 500 diarios.
 */
class BonusRulesTest extends TestCase
{
    private Company $company;

    private Employee $perfect;

    private Employee $twoLates;

    private Employee $threeLates;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('plus', [
            'payroll_enabled' => true, 'bonuses_enabled' => true, 'employees_can_use_web' => true,
        ]);
        $salary = ['hired_on' => '2026-01-01', 'salary' => 7500, 'salary_period' => 'biweekly'];
        $this->perfect = $this->createEmployee($this->company, $salary);
        $this->twoLates = $this->createEmployee($this->company, $salary);
        $this->threeLates = $this->createEmployee($this->company, $salary);
    }

    /** Checa todo octubre hasta $untilDay; los días de $lateDays llega 09:20 (retardo). */
    private function october(Employee $employee, array $lateDays = [], array $missedDays = [], int $untilDay = 31): void
    {
        app(TenantManager::class)->connect($this->company);

        for ($day = 1; $day <= $untilDay; $day++) {
            $date = Carbon::create(2026, 10, $day, 0, 0, 0, 'America/Mexico_City');
            if ($date->isWeekend() || in_array($day, $missedDays, true)) {
                continue;
            }
            $time = in_array($day, $lateDays, true) ? '09:20' : '08:55';
            $this->registerAttendance($employee->refresh(), AttendanceChannel::KioskPin, [], Carbon::parse("{$date->toDateString()} {$time}", 'America/Mexico_City'));
        }
    }

    private function wholeOctober(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 12:00', 'America/Mexico_City'));
        $this->october($this->perfect);
        $this->october($this->twoLates, [5, 6]);
        $this->october($this->threeLates, [5, 6, 7]);
    }

    private function rule(array $attributes): BonusRule
    {
        app(TenantManager::class)->connect($this->company);

        return BonusRule::query()->create([
            'period' => 'monthly', 'amount_type' => 'fixed', 'amount' => 0, 'conditions' => [], 'is_active' => true,
            ...$attributes,
        ]);
    }

    /** Filas de la pre-nómina por id de empleado. */
    private function payroll(string $from, string $to)
    {
        return collect($this->as($this->ownerOf($this->company))
            ->getJson("/api/payroll?from={$from}&to={$to}")->assertOk()->json('rows'))->keyBy('employee.id');
    }

    private function punctualityTiers(array $extra = []): BonusRule
    {
        return $this->rule([
            'name' => 'Puntualidad', 'tier_metric' => 'unjustified_lates',
            'tiers' => [['max' => 0, 'amount' => 1000], ['max' => 2, 'amount' => 400]],
            ...$extra,
        ]);
    }

    public function test_tiers_pay_by_number_of_lates(): void
    {
        $this->wholeOctober();
        $this->punctualityTiers();

        $rows = $this->payroll('2026-10-16', '2026-10-31');

        $this->assertEquals(1000, $rows[$this->perfect->id]['bonus_total']);
        $this->assertEquals(400, $rows[$this->twoLates->id]['bonus_total']);
        $this->assertEquals(0, $rows[$this->threeLates->id]['bonus_total']);
    }

    public function test_monthly_bonus_is_paid_in_the_fortnight_where_the_month_ends(): void
    {
        $this->wholeOctober();
        $this->punctualityTiers();

        // 1.ª quincena: el mes no ha terminado, no se paga
        $this->assertEquals(0, $this->payroll('2026-10-01', '2026-10-15')[$this->perfect->id]['bonus_total']);
        // 2.ª quincena: se revisa TODO octubre (los retardos del día 5-7 cuentan)
        $this->assertEquals(400, $this->payroll('2026-10-16', '2026-10-31')[$this->twoLates->id]['bonus_total']);
    }

    public function test_a_bonus_can_treat_lates_as_absences_and_linked_bonuses_are_lost(): void
    {
        $this->wholeOctober();

        // "3 retardos cuentan como falta" se expresa en el propio bono (antes era un ajuste de la empresa)
        $attendance = $this->rule([
            'name' => 'Asistencia', 'amount' => 500,
            'conditions' => [
                ['metric' => 'unjustified_absences', 'operator' => '=', 'value' => 0],
                ['metric' => 'unjustified_lates', 'operator' => '<', 'value' => 3],
            ],
        ]);
        $this->punctualityTiers(['requires_rule_ids' => [$attendance->id]]);

        $rows = $this->payroll('2026-10-16', '2026-10-31');

        // 2 retardos: asistencia completa + puntualidad del 2.º escalón
        $this->assertEquals(900, $rows[$this->twoLates->id]['bonus_total']);

        // 3 retardos: pierde asistencia y, por estar ligado, puntualidad
        $this->assertEquals(0, $rows[$this->threeLates->id]['bonus_total']);

        // Los retardos NO descuentan salario: no faltó ningún día
        $firstHalf = $this->payroll('2026-10-01', '2026-10-15')[$this->threeLates->id];
        $this->assertSame(0, $firstHalf['metrics']['unjustified_absences']);
        $this->assertEquals(0, $firstHalf['deductions']);
    }

    public function test_benefits_are_paid_apart_from_bonuses_and_can_have_conditions(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 12:00', 'America/Mexico_City'));
        $this->october($this->perfect);
        $this->october($this->twoLates, missedDays: [8]);

        $this->rule(['name' => 'Vales de despensa', 'kind' => 'benefit', 'benefit_type' => 'food_vouchers', 'amount' => 600]);
        $this->rule([
            'name' => 'Ayuda de transporte', 'kind' => 'benefit', 'benefit_type' => 'transport', 'amount' => 300,
            'conditions' => [['metric' => 'unjustified_absences', 'operator' => '=', 'value' => 0]],
        ]);

        $rows = $this->payroll('2026-10-16', '2026-10-31');

        $this->assertEquals(900, $rows[$this->perfect->id]['benefit_total']);
        $this->assertEquals(0, $rows[$this->perfect->id]['bonus_total']);
        $this->assertCount(2, $rows[$this->perfect->id]['benefits']);
        // Faltó el día 8 (1.ª quincena): conserva los vales y pierde el transporte del mes
        $this->assertEquals(600, $rows[$this->twoLates->id]['benefit_total']);
        // El total incluye las prestaciones: 16 días × 500 + 900
        $this->assertEquals(8900, $rows[$this->perfect->id]['total']);
    }

    public function test_seventh_day_is_deducted_proportionally_when_enabled(): void
    {
        $this->travelTo(Carbon::parse('2026-11-02 12:00', 'America/Mexico_City'));
        $this->october($this->perfect, missedDays: [8]);

        $this->assertEquals(500, $this->payroll('2026-10-01', '2026-10-15')[$this->perfect->id]['deductions']);

        $this->company->update(['deduct_seventh_day' => true]);
        $row = $this->payroll('2026-10-01', '2026-10-15')[$this->perfect->id];

        // 1 día (500) + 1/6 de día (83.33)
        $this->assertEquals(83.33, $row['seventh_day']);
        $this->assertEquals(583.33, $row['deductions']);
    }

    public function test_employee_sees_progress_of_visible_bonuses(): void
    {
        // A mitad de octubre: la ventana mensual sigue abierta
        $this->travelTo(Carbon::parse('2026-10-14 12:00', 'America/Mexico_City'));
        $this->october($this->twoLates, [5, 6], untilDay: 14);
        $this->october($this->threeLates, [5, 6, 7], untilDay: 14);

        $this->punctualityTiers();
        $this->rule(['name' => 'Bono secreto', 'amount' => 100, 'visible_to_employees' => false,
            'conditions' => [['metric' => 'unjustified_lates', 'operator' => '<', 'value' => 5]]]);

        $two = $this->as($this->createUserFor($this->company, $this->twoLates))->getJson('/api/me/bonus-progress')->assertOk();
        $two->assertJsonCount(1, 'rules')
            ->assertJsonPath('rules.0.name', 'Puntualidad')
            ->assertJsonPath('rules.0.status', 'on_track')
            ->assertJsonPath('rules.0.value', 2)
            ->assertJsonPath('rules.0.window.to', '2026-10-31');
        $this->assertEquals(400, $two->json('rules.0.amount_now'));
        // Con un retardo más ya no gana nada
        $this->assertEquals(0, $two->json('rules.0.amount_next'));

        $this->as($this->createUserFor($this->company, $this->threeLates))->getJson('/api/me/bonus-progress')
            ->assertJsonPath('rules.0.status', 'lost');
    }

    public function test_me_tells_the_app_if_the_employee_has_visible_bonuses(): void
    {
        $user = $this->createUserFor($this->company, $this->twoLates);
        $this->rule(['name' => 'Bono secreto', 'amount' => 100, 'visible_to_employees' => false]);
        $this->as($user)->getJson('/api/me')->assertJsonPath('employee.has_visible_bonuses', false);

        $this->rule(['name' => 'De otro', 'amount' => 100, 'visible_to_employees' => true, 'employee_ids' => [$this->perfect->id]]);
        $this->as($user)->getJson('/api/me')->assertJsonPath('employee.has_visible_bonuses', false);

        $this->rule(['name' => 'Puntualidad', 'amount' => 100, 'visible_to_employees' => true]);
        $this->as($user)->getJson('/api/me')->assertJsonPath('employee.has_visible_bonuses', true);
    }

    public function test_linked_bonuses_cannot_require_each_other(): void
    {
        $owner = $this->ownerOf($this->company);
        $attendance = $this->rule(['name' => 'Asistencia', 'amount' => 500,
            'conditions' => [['metric' => 'unjustified_absences', 'operator' => '=', 'value' => 0]]]);
        $punctuality = $this->punctualityTiers(['requires_rule_ids' => [$attendance->id]]);

        $this->as($owner)->putJson("/api/bonus-rules/{$attendance->id}", [
            'name' => 'Asistencia', 'period' => 'monthly', 'amount_type' => 'fixed', 'amount' => 500,
            'conditions' => [['metric' => 'unjustified_absences', 'operator' => '=', 'value' => 0]],
            'requires_rule_ids' => [$punctuality->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('requires_rule_ids');

        // Al borrar el requisito, la otra regla deja de exigirlo
        $this->as($owner)->deleteJson("/api/bonus-rules/{$attendance->id}")->assertNoContent();
        $this->assertNull($punctuality->refresh()->requires_rule_ids);
    }

    public function test_bonus_settings_are_saved_by_the_owner(): void
    {
        $owner = $this->ownerOf($this->company);

        $this->as($owner)->patchJson('/api/company/settings', ['deduct_seventh_day' => true])->assertOk();

        $this->as($owner)->getJson('/api/bonus-rules')
            ->assertJsonPath('settings.deduct_seventh_day', true)
            // La conversión de retardos ya no existe: cada bono la pone en sus condiciones
            ->assertJsonMissingPath('settings.lates_per_absence')
            ->assertJsonMissingPath('metrics.absences_for_bonus');
    }
}
