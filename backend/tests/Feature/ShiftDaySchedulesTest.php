<?php

namespace Tests\Feature;

use App\Enums\AttendanceChannel;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Office;
use App\Models\Shift;
use App\Tenancy\TenantManager;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Horario especial por día: lunes a jueves de 9 a 18 y el viernes de 9 a 17.
 */
class ShiftDaySchedulesTest extends TestCase
{
    private Company $company;

    private Shift $shift;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('plus', ['payroll_enabled' => true]);
        app(TenantManager::class)->connect($this->company);

        $this->shift = Shift::query()->create([
            'office_id' => Office::query()->value('id'), 'name' => 'Oficina', 'starts_at' => '09:00', 'ends_at' => '18:00',
            'break_minutes' => 60, 'weekdays' => [1, 2, 3, 4, 5], 'tolerance_minutes' => 10, 'absence_after_minutes' => 30,
            'day_schedules' => ['5' => ['starts_at' => '09:00', 'ends_at' => '17:00', 'break_minutes' => 60]],
        ]);
        $this->employee = $this->createEmployee($this->company, ['shift_id' => $this->shift->id, 'hired_on' => '2024-01-01']);
    }

    private function punch(string $time): AttendanceRecord
    {
        app(TenantManager::class)->connect($this->company);

        return $this->registerAttendance($this->employee->refresh(), AttendanceChannel::KioskPin, [], Carbon::parse($time, 'America/Mexico_City'));
    }

    public function test_the_list_counts_employees_and_a_shift_with_employees_cannot_be_deleted(): void
    {
        $owner = $this->ownerOf($this->company);

        $shifts = collect($this->as($owner)->getJson('/api/shifts')->assertOk()->json())->keyBy('id');
        $this->assertSame(1, $shifts[$this->shift->id]['employees_count']);

        $this->as($owner)->deleteJson("/api/shifts/{$this->shift->id}")->assertUnprocessable();
    }

    public function test_the_shift_knows_each_day_schedule(): void
    {
        $this->assertSame('18:00', $this->shift->scheduleFor(4)['ends_at']);
        $this->assertSame('17:00', $this->shift->scheduleFor(5)['ends_at']);
        $this->assertTrue($this->shift->scheduleFor(5)['special']);
        $this->assertSame(480, $this->shift->scheduledMinutes(4));
        $this->assertSame(420, $this->shift->scheduledMinutes(5));
        $this->assertSame(4 * 480 + 420, $this->shift->weeklyMinutes());
    }

    public function test_leaving_at_five_on_friday_is_on_time(): void
    {
        // Viernes 2 de octubre de 2026
        $this->punch('2026-10-02 09:00');
        $out = $this->punch('2026-10-02 17:00');

        $this->assertSame('on_time', $out->status->value);
        $this->assertSame(0, $out->minutes_early);
        $this->assertSame(0, $out->overtime_minutes);
    }

    public function test_overtime_on_friday_starts_at_five(): void
    {
        $this->punch('2026-10-02 09:00');
        $out = $this->punch('2026-10-02 18:00');

        $this->assertSame(60, $out->overtime_minutes);
    }

    public function test_leaving_at_five_on_thursday_is_an_early_leave(): void
    {
        $this->punch('2026-10-01 09:00');
        $out = $this->punch('2026-10-01 17:00');

        $this->assertSame('early_leave', $out->status->value);
        $this->assertSame(60, $out->minutes_early);
    }

    public function test_special_days_are_saved_from_the_panel_only_for_active_days(): void
    {
        $owner = $this->ownerOf($this->company);
        $officeId = Office::query()->value('id');
        $payload = [
            'office_id' => $officeId, 'name' => 'Tienda', 'starts_at' => '09:00', 'ends_at' => '18:00', 'break_minutes' => 60,
            'weekdays' => [1, 2, 3, 4, 5], 'tolerance_minutes' => 10, 'absence_after_minutes' => 30,
        ];

        $this->as($owner)->postJson('/api/shifts', [...$payload, 'day_schedules' => ['6' => ['starts_at' => '09:00', 'ends_at' => '14:00']]])
            ->assertUnprocessable()->assertJsonValidationErrors('day_schedules');

        $this->as($owner)->postJson('/api/shifts', [...$payload, 'day_schedules' => ['5' => ['starts_at' => '09:00', 'ends_at' => '09:00']]])
            ->assertUnprocessable();

        $shift = $this->as($owner)->postJson('/api/shifts', [...$payload, 'day_schedules' => ['5' => ['starts_at' => '09:00', 'ends_at' => '17:00']]])
            ->assertCreated()
            ->assertJsonPath('day_schedules.5.ends_at', '17:00')
            ->json();

        // Quitar el horario especial
        $this->as($owner)->putJson("/api/shifts/{$shift['id']}", ['day_schedules' => []])
            ->assertOk()
            ->assertJsonPath('day_schedules', null);
    }

    public function test_tolerance_and_absence_limit_go_from_1_to_60_minutes(): void
    {
        $owner = $this->ownerOf($this->company);
        $payload = [
            'office_id' => Office::query()->value('id'), 'name' => 'Tienda', 'starts_at' => '09:00', 'ends_at' => '18:00',
            'weekdays' => [1, 2, 3, 4, 5],
        ];

        // Fuera del rango de los deslizadores
        $this->as($owner)->postJson('/api/shifts', [...$payload, 'tolerance_minutes' => 0, 'absence_after_minutes' => 61])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['tolerance_minutes', 'absence_after_minutes']);

        // La falta no puede llegar antes que la tolerancia, ni al mismo minuto (siempre hay retardo)
        foreach ([[20, 10], [15, 15]] as [$tolerance, $absence]) {
            $this->as($owner)->postJson('/api/shifts', [...$payload, 'tolerance_minutes' => $tolerance, 'absence_after_minutes' => $absence])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('absence_after_minutes');
        }

        // Lo más cerrado posible: 1 min de retardo
        $this->as($owner)->postJson('/api/shifts', [...$payload, 'name' => 'Estricto', 'tolerance_minutes' => 59, 'absence_after_minutes' => 60])
            ->assertCreated();

        // Los valores por defecto del panel: 15 y 60
        $this->as($owner)->postJson('/api/shifts', [...$payload, 'tolerance_minutes' => 15, 'absence_after_minutes' => 60])
            ->assertCreated()
            ->assertJsonPath('absence_after_minutes', 60);
    }
}
