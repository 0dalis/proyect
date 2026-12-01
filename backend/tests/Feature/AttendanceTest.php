<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\WorkMode;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\Office;
use App\Models\PayrollPeriod;
use App\Models\Shift;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    private const OFFICE_LAT = 19.4361;

    private const OFFICE_LNG = -99.1546;

    private Company $company;

    private Employee $employee;

    private User $user;

    /** @var \OpenSSLAsymmetricKey */
    private $privateKey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany();
        Office::query()->update(['latitude' => self::OFFICE_LAT, 'longitude' => self::OFFICE_LNG, 'geofence_radius' => 30]);
        Shift::query()->update(['requires_geofence' => true]);

        $this->employee = $this->createEmployee($this->company);
        $this->user = $this->createUserFor($this->company, $this->employee);

        // Llave que en el celular vive en Keystore / Secure Enclave
        $this->privateKey = openssl_pkey_get_private(file_get_contents(base_path('tests/Fixtures/device-a.pem')));
        $this->as($this->user, 'app')->postJson('/api/devices', [
            'device_identifier' => 'pixel-8',
            'platform' => 'android',
            'public_key' => openssl_pkey_get_details($this->privateKey)['key'],
        ])->assertCreated()->assertJsonPath('approved', true);
    }

    /**
     * Lunes 28/09/2026 a la hora indicada, hora de CDMX.
     */
    private function at(string $time, string $date = '2026-09-28'): void
    {
        $this->travelTo(Carbon::parse("{$date} {$time}", 'America/Mexico_City'));
    }

    private function punch(array $overrides = [], ?float $latitude = self::OFFICE_LAT, ?float $longitude = self::OFFICE_LNG)
    {
        $signedAt = now()->timestamp;
        openssl_sign("{$this->employee->id}|pixel-8|{$signedAt}", $signature, $this->privateKey, OPENSSL_ALGO_SHA256);

        return $this->as($this->user, 'app')->postJson('/api/attendance/punch', [
            'method' => 'biometric',
            'device_identifier' => 'pixel-8',
            'signed_at' => $signedAt,
            'signature' => base64_encode($signature),
            'latitude' => $latitude,
            'longitude' => $longitude,
            'accuracy' => 8,
            ...$overrides,
        ]);
    }

    public function test_check_in_within_tolerance_is_on_time(): void
    {
        $this->at('09:14');

        $this->punch()->assertCreated()
            ->assertJsonPath('type', 'check_in')
            ->assertJsonPath('status', 'on_time')
            ->assertJsonPath('minutes_late', 0);
    }

    public function test_check_in_after_tolerance_is_late(): void
    {
        $this->at('09:20');

        $this->punch()->assertCreated()
            ->assertJsonPath('status', 'late')
            ->assertJsonPath('minutes_late', 20);
    }

    public function test_check_in_after_absence_limit_counts_as_absence(): void
    {
        $this->at('09:45');

        $this->punch()->assertCreated()->assertJsonPath('status', 'absent');
    }

    public function test_second_punch_is_check_out_and_detects_early_leave(): void
    {
        $this->at('09:00');
        $this->punch()->assertCreated();

        $this->at('17:30');
        $this->punch()->assertCreated()
            ->assertJsonPath('type', 'check_out')
            ->assertJsonPath('status', 'early_leave')
            ->assertJsonPath('minutes_early', 30);

        $this->at('18:30');
        $this->punch()->assertUnprocessable()->assertJsonValidationErrors('attendance');
    }

    public function test_repeated_punch_within_minutes_is_ignored(): void
    {
        $this->at('09:00');
        $this->punch()->assertCreated();

        $this->at('09:02');
        $this->punch()->assertOk()->assertJsonPath('duplicate', true)->assertJsonPath('type', 'check_in');
    }

    public function test_punch_outside_the_geofence_is_rejected(): void
    {
        $this->at('09:00');

        // ~110 m al norte de la oficina; el radio es 30 m
        $this->punch(latitude: self::OFFICE_LAT + 0.001)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attendance');
    }

    public function test_an_employee_not_yet_organized_cannot_check_in_and_is_told_why(): void
    {
        $this->at('09:00');
        $owner = $this->ownerOf($this->company);
        $message = 'Este empleado aún no está organizado: le falta oficina o turno. Organízalo en Empleados → Organizar para que pueda checar.';

        // Cargado en masa sin organizar: se explica qué falta en lugar de tronar
        foreach ([['office_id' => null, 'shift_id' => null], ['office_id' => null], ['shift_id' => null]] as $missing) {
            $pending = $this->createEmployee($this->company, $missing);
            $this->as($owner)->postJson('/api/attendance/manual', [
                'employee_id' => $pending->id, 'recorded_at' => '2026-09-28 08:55', 'reason' => 'Olvidó checar',
            ])->assertUnprocessable()->assertJsonPath('errors.attendance.0', $message);
        }
    }

    public function test_shift_without_geofence_only_checks_the_time(): void
    {
        Shift::query()->update(['requires_geofence' => false]);

        // Lejos de la oficina y sin ubicación: se acepta, y los minutos de retardo siguen contando
        $this->at('09:20');
        $this->punch(latitude: 20.6597, longitude: -103.3496)->assertCreated()->assertJsonPath('status', 'late');
        $this->at('18:00');
        $this->punch(latitude: null, longitude: null)->assertCreated();
    }

    public function test_geofence_can_only_be_required_when_the_office_has_a_location(): void
    {
        $owner = $this->ownerOf($this->company);
        $shift = Shift::query()->firstOrFail();

        $this->as($owner)->patchJson("/api/shifts/{$shift->id}", ['requires_geofence' => false])->assertOk()
            ->assertJsonPath('requires_geofence', false);

        Office::query()->update(['latitude' => null, 'longitude' => null]);
        $this->as($owner)->patchJson("/api/shifts/{$shift->id}", ['requires_geofence' => true])
            ->assertUnprocessable()
            ->assertJsonPath('errors.requires_geofence.0', 'Primero registra la ubicación de la oficina para validar la geocerca en este turno.');
    }

    public function test_punch_without_location_is_rejected(): void
    {
        $this->at('09:00');

        $this->punch(latitude: null, longitude: null)->assertUnprocessable();
    }

    public function test_permanent_home_office_skips_geofence_but_keeps_lateness_rules(): void
    {
        $this->employee->update(['work_mode' => WorkMode::Remote]);
        $this->at('09:25');

        $this->punch(latitude: 20.6597, longitude: -103.3496) // Guadalajara
            ->assertCreated()
            ->assertJsonPath('status', 'late');

        $record = $this->employee->attendanceRecords()->first();
        $this->assertTrue($record->geofence_skipped);
        $this->assertEqualsWithDelta(20.6597, $record->latitude, 0.0001);
    }

    public function test_home_office_days_skip_geofence_only_on_those_days(): void
    {
        // Home office solo los lunes
        $this->employee->remoteWorkPeriods()->create(['starts_on' => '2026-09-01', 'weekdays' => [1]]);

        $this->at('09:00', '2026-09-28'); // lunes
        $this->punch(latitude: 20.6597, longitude: -103.3496)->assertCreated();

        $this->at('09:00', '2026-09-29'); // martes
        $this->punch(latitude: 20.6597, longitude: -103.3496)->assertUnprocessable();
    }

    public function test_night_shift_check_out_after_midnight_belongs_to_previous_day(): void
    {
        app(TenantManager::class)->connect($this->company);
        $night = Shift::query()->create([
            'office_id' => $this->employee->office_id, 'name' => 'Nocturno', 'starts_at' => '22:00', 'ends_at' => '06:00',
            'weekdays' => [1, 2, 3, 4, 5, 6, 7], 'tolerance_minutes' => 10, 'absence_after_minutes' => 30,
        ]);
        $this->employee->update(['shift_id' => $night->id]);

        $this->at('22:05', '2026-09-28');
        $this->punch()->assertCreated()->assertJsonPath('status', 'on_time')->assertJsonPath('work_date', '2026-09-28');

        $this->at('06:02', '2026-09-29');
        $this->punch()->assertCreated()
            ->assertJsonPath('type', 'check_out')
            ->assertJsonPath('status', 'on_time')
            ->assertJsonPath('work_date', '2026-09-28');
    }

    public function test_invalid_biometric_signature_is_rejected(): void
    {
        $this->at('09:00');

        $this->punch(['signature' => base64_encode('firma-falsa')])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attendance');
    }

    public function test_pin_punch_from_app(): void
    {
        $this->at('09:00');

        $this->as($this->user, 'app')->postJson('/api/attendance/punch', [
            'method' => 'pin', 'device_identifier' => 'pixel-8', 'pin' => '000000',
            'latitude' => self::OFFICE_LAT, 'longitude' => self::OFFICE_LNG,
        ])->assertUnprocessable()->assertJsonValidationErrors('pin');

        $this->as($this->user, 'app')->postJson('/api/attendance/punch', [
            'method' => 'pin', 'device_identifier' => 'pixel-8', 'pin' => '123456',
            'latitude' => self::OFFICE_LAT, 'longitude' => self::OFFICE_LNG,
        ])->assertCreated()->assertJsonPath('status', 'on_time');
    }

    public function test_second_phone_needs_admin_approval(): void
    {
        $key = openssl_pkey_get_private(file_get_contents(base_path('tests/Fixtures/device-b.pem')));

        $this->as($this->user, 'app')->postJson('/api/devices', [
            'device_identifier' => 'iphone-15',
            'platform' => 'ios',
            'public_key' => openssl_pkey_get_details($key)['key'],
        ])->assertCreated()->assertJsonPath('approved', false);
    }

    public function test_approved_late_arrival_notice_marks_late_punch_as_justified(): void
    {
        $manager = $this->createUserFor($this->company, $this->createEmployee($this->company), [Role::Admin]);

        $this->at('08:00');
        $requestId = $this->as($this->user, 'app')->postJson('/api/requests', [
            'type' => 'late_arrival', 'starts_on' => '2026-09-28', 'expected_time' => '10:00', 'reason' => 'Cita médica',
        ])->assertCreated()->json('id');

        $this->as($manager)->postJson("/api/requests/{$requestId}/review", ['decision' => 'approved'])->assertOk();

        $this->at('09:25');
        $this->punch()->assertCreated()->assertJsonPath('status', 'late');

        $this->assertTrue($this->employee->attendanceRecords()->first()->is_justified);
    }

    public function test_cannot_punch_on_a_rest_day(): void
    {
        $this->at('09:00', '2026-09-27'); // domingo, turno de lunes a viernes

        $this->punch()->assertUnprocessable()
            ->assertJsonPath('errors.attendance.0', 'Hoy no tienes turno asignado. Si vas a trabajar, pide a RH que registre tu asistencia.');
    }

    public function test_cannot_punch_on_a_holiday(): void
    {
        app(TenantManager::class)->connect($this->company);
        Holiday::query()->create(['date' => '2026-09-28', 'name' => 'Festivo', 'is_official' => true]);
        $this->at('09:00');

        $this->punch()->assertUnprocessable()->assertJsonValidationErrors('attendance');
    }

    public function test_check_in_opens_two_hours_before_the_shift(): void
    {
        $this->at('06:59');
        $this->punch()->assertUnprocessable()
            ->assertJsonPath('errors.attendance.0', 'Aún no es tu horario. Puedes checar desde las 07:00.');

        $this->at('07:00');
        // Llegar antes no suma tiempo extra
        $this->punch()->assertCreated()->assertJsonPath('type', 'check_in')->assertJsonPath('status', 'on_time');
    }

    public function test_check_out_allowed_until_four_hours_after_the_shift_with_overtime(): void
    {
        $this->at('09:00');
        $this->punch()->assertCreated();

        $this->at('21:59');
        $this->punch()->assertCreated()->assertJsonPath('type', 'check_out');
        $this->assertGreaterThan(0, $this->employee->attendanceRecords()->latest('recorded_at')->first()->overtime_minutes);
    }

    public function test_check_out_after_the_window_is_rejected(): void
    {
        $this->at('09:00');
        $this->punch()->assertCreated();

        $this->at('22:01');
        $this->punch()->assertUnprocessable()
            ->assertJsonPath('errors.attendance.0', 'Ya pasó el horario para checar (hasta las 22:00). Pide a RH que registre tu salida.');
    }

    public function test_the_window_is_configurable_per_shift(): void
    {
        app(TenantManager::class)->connect($this->company);
        $this->employee->shift->update(['early_checkin_minutes' => 30]);

        $this->at('08:29');
        $this->punch()->assertUnprocessable();

        $this->at('08:30');
        $this->punch()->assertCreated();
    }

    public function test_hr_can_register_a_rest_day_manually(): void
    {
        $this->at('12:00', '2026-09-27');

        $this->as($this->ownerOf($this->company))->postJson('/api/attendance/manual', [
            'employee_id' => $this->employee->id,
            'recorded_at' => '2026-09-27 09:00',
        ])->assertCreated();
    }

    /** Entrada 9:00 y salida 18:00 del lunes 28/09, checadas desde la app. */
    private function fullDay(): array
    {
        $this->at('09:00');
        $in = $this->punch()->assertCreated()->json('id');
        $this->at('18:00');
        $out = $this->punch()->assertCreated()->json('id');
        $this->at('23:00');

        return [$in, $out];
    }

    public function test_hr_correcting_the_check_out_recalculates_overtime(): void
    {
        [, $out] = $this->fullDay();

        $this->as($this->ownerOf($this->company))->patchJson("/api/attendance/{$out}", ['time' => '22:00'])
            ->assertOk()
            ->assertJsonPath('local_time', '22:00')
            ->assertJsonPath('overtime_minutes', 240)
            ->assertJsonPath('status', 'on_time');
    }

    public function test_correcting_the_check_in_turns_it_late(): void
    {
        [$in] = $this->fullDay();

        $this->as($this->ownerOf($this->company))->patchJson("/api/attendance/{$in}", ['time' => '09:30'])
            ->assertOk()
            ->assertJsonPath('status', 'late')
            ->assertJsonPath('minutes_late', 30);
    }

    public function test_reason_is_required_for_admins_but_optional_for_the_owner(): void
    {
        [$in] = $this->fullDay();
        $admin = $this->createUserFor($this->company, $this->createEmployee($this->company), [Role::Admin, Role::Employee]);

        $this->as($admin)->patchJson("/api/attendance/{$in}", ['time' => '09:05'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->as($admin)->patchJson("/api/attendance/{$in}", ['time' => '09:05', 'reason' => 'Falla del kiosko'])
            ->assertOk();
        $this->as($this->ownerOf($this->company))->patchJson("/api/attendance/{$in}", ['time' => '09:00'])
            ->assertOk();
    }

    public function test_hr_can_delete_a_punch(): void
    {
        [, $out] = $this->fullDay();

        $this->as($this->ownerOf($this->company))->deleteJson("/api/attendance/{$out}", ['reason' => 'Checada duplicada'])
            ->assertNoContent();

        $this->assertSame(1, $this->employee->attendanceRecords()->count());
    }

    public function test_hr_can_justify_and_unjustify_a_day_without_punches(): void
    {
        $owner = $this->ownerOf($this->company);
        $this->at('12:00', '2026-09-29');

        $id = $this->as($owner)->postJson('/api/attendance/justify-day', ['employee_id' => $this->employee->id, 'date' => '2026-09-28'])
            ->assertCreated()->json('id');

        app(TenantManager::class)->connect($this->company);
        $this->assertSame('approved', EmployeeRequest::query()->findOrFail($id)->status->value);

        $this->as($owner)->deleteJson("/api/attendance/justify-day/{$id}")->assertNoContent();
        app(TenantManager::class)->connect($this->company);
        $this->assertNull(EmployeeRequest::query()->find($id));
    }

    public function test_corrections_are_blocked_in_a_closed_payroll_period(): void
    {
        [$in] = $this->fullDay();
        $owner = $this->ownerOf($this->company);
        app(TenantManager::class)->connect($this->company);
        PayrollPeriod::query()->create(['name' => 'Semana 40', 'starts_on' => '2026-09-28', 'ends_on' => '2026-09-28', 'closed_at' => now(), 'totals' => []]);

        $this->as($owner)->patchJson("/api/attendance/{$in}", ['time' => '09:30'])->assertUnprocessable();
        $this->as($owner)->deleteJson("/api/attendance/{$in}")->assertUnprocessable();
    }
}
