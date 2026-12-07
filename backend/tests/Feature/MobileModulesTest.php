<?php

namespace Tests\Feature;

use App\Enums\AttendanceChannel;
use App\Enums\RequestType;
use App\Enums\Role;
use App\Enums\WorkMode;
use App\Models\Company;
use App\Models\CompanyDay;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Event;
use App\Models\Office;
use App\Models\User;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Módulos nuevos de la app móvil: marca, permisos sin goce, adjuntos, home
 * office (cupo, días especiales), eventos, autoservicio y gráficas por oficina.
 */
class MobileModulesTest extends TestCase
{
    use functions;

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
        Storage::fake('local');

        $this->company = $this->createCompany();
        Office::query()->update(['latitude' => self::OFFICE_LAT, 'longitude' => self::OFFICE_LNG, 'geofence_radius' => 30]);
        \App\Models\Shift::query()->update(['requires_geofence' => true]);
        $this->employee = $this->createEmployee($this->company, ['hired_on' => '2024-01-01']);
        $this->user = $this->createUserFor($this->company, $this->employee);

        $this->privateKey = openssl_pkey_get_private(file_get_contents(base_path('tests/Fixtures/device-a.pem')));
        $this->registerDevice($this->user, $this->privateKey);
    }

    /** Lunes 28/09/2026 a la hora indicada, hora de CDMX. */
    private function at(string $time, string $date = '2026-09-28'): void
    {
        $this->travelTo(Carbon::parse("{$date} {$time}", 'America/Mexico_City'));
    }

    /** Checada biométrica desde Guadalajara (fuera de la geocerca). */
    private function punchFromHome()
    {
        $signedAt = now()->timestamp;
        openssl_sign("{$this->employee->id}|pixel-8|{$signedAt}", $signature, $this->privateKey, OPENSSL_ALGO_SHA256);

        return $this->as($this->user, 'app')->postJson('/api/attendance/punch', [
            'method' => 'biometric',
            'device_identifier' => 'pixel-8',
            'signed_at' => $signedAt,
            'signature' => base64_encode($signature),
            'latitude' => 20.6597,
            'longitude' => -103.3496,
            'accuracy' => 8,
        ]);
    }

    public function test_brand_color_is_set_by_the_owner_and_sent_to_the_app(): void
    {
        $this->as($this->ownerOf($this->company))->patchJson('/api/company/settings', ['brand_color' => '#0EA5E9'])->assertOk();
        $this->as($this->user->refresh(), 'app')->getJson('/api/me')->assertJsonPath('company.brand_color', '#0EA5E9');

        $this->as($this->ownerOf($this->company))->patchJson('/api/company/settings', ['brand_color' => 'azul'])
            ->assertUnprocessable()->assertJsonValidationErrors('brand_color');
    }

    public function test_unpaid_leave_is_not_an_absence_but_is_counted_for_payroll(): void
    {
        $this->at('12:00', '2026-09-30');
        app(TenantManager::class)->connect($this->company);
        $leave = new EmployeeRequest(['employee_id' => $this->employee->id, 'type' => RequestType::LeaveUnpaid, 'starts_on' => '2026-09-28', 'ends_on' => '2026-09-28', 'reason' => 'Trámite']);
        $leave->forceFill(['status' => 'approved'])->save();

        $metrics = $this->summaryForEmployees(collect([$this->employee->refresh()]), Carbon::parse('2026-09-28'), Carbon::parse('2026-09-28'))[$this->employee->id];

        $this->assertSame(0, $metrics['unjustified_absences']);
        $this->assertSame(1, $metrics['excused_days']);
        $this->assertSame(1, $metrics['unpaid_leave_days']);
    }

    public function test_request_with_attachment_can_be_downloaded_by_its_author_and_reviewer(): void
    {
        $this->at('10:00');
        $id = $this->as($this->user, 'app')->post('/api/requests', [
            'type' => 'leave', 'starts_on' => '2026-09-29', 'reason' => 'Cita médica',
            'attachment' => UploadedFile::fake()->create('receta.pdf', 300, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated()->json('id');

        $url = $this->as($this->user, 'app')->getJson('/api/requests')->json('data.0.attachment_url');
        $this->assertNotNull($url);

        $this->as($this->user, 'app')->get("/api/requests/{$id}/attachment")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->as($this->ownerOf($this->company))->get("/api/requests/{$id}/attachment")->assertOk();

        // Otro empleado, desde su propia app: no puede ver el adjunto ajeno
        $other = $this->createUserFor($this->company, $this->createEmployee($this->company));
        $this->fromApp($this->appLogin($other, 'galaxy-a07'), 'galaxy-a07')->get("/api/requests/{$id}/attachment")->assertNotFound();

        $this->as($this->user, 'app')->post('/api/requests', [
            'type' => 'leave', 'starts_on' => '2026-09-29', 'reason' => 'x',
            'attachment' => UploadedFile::fake()->create('virus.exe', 10),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('attachment');
    }

    public function test_home_office_requests_respect_the_monthly_quota_and_skip_the_geofence_once_approved(): void
    {
        $this->at('10:00', '2026-09-21');
        $this->as($this->user, 'app')->postJson('/api/requests', ['type' => 'home_office', 'starts_on' => '2026-09-28', 'reason' => 'Plomero'])
            ->assertUnprocessable()->assertJsonValidationErrors('type'); // sin cupo

        app(TenantManager::class)->connect($this->company);
        $this->employee->update(['home_office_days_per_month' => 2]);

        $id = $this->as($this->user, 'app')->postJson('/api/requests', ['type' => 'home_office', 'starts_on' => '2026-09-28', 'ends_on' => '2026-09-29', 'reason' => 'Plomero'])
            ->assertCreated()->json('id');
        $this->as($this->user, 'app')->postJson('/api/requests', ['type' => 'home_office', 'starts_on' => '2026-09-30', 'reason' => 'Más'])
            ->assertUnprocessable()->assertJsonValidationErrors('ends_on'); // ya usó 2 de 2

        $this->as($this->user, 'app')->getJson('/api/me/home-office?month=2026-09-01')
            ->assertOk()->assertJsonPath('mode', 'onsite')->assertJsonPath('quota', 2)->assertJsonPath('available', 0);

        $this->as($this->ownerOf($this->company))->postJson("/api/requests/{$id}/review", ['decision' => 'approved'])->assertOk();

        $this->at('09:00');
        $this->punchFromHome()->assertCreated();
    }

    public function test_company_remote_day_lets_everyone_punch_from_home_and_office_day_calls_remote_workers_in(): void
    {
        $owner = $this->ownerOf($this->company);
        $this->at('08:00', '2026-09-27');
        $this->as($owner)->postJson('/api/company-days', ['date' => '2026-09-28', 'mode' => 'remote', 'reason' => 'Manifestación'])->assertCreated();

        $this->at('09:00');
        $this->punchFromHome()->assertCreated();

        // Remoto citado en oficina: la geocerca vuelve a aplicar
        app(TenantManager::class)->connect($this->company);
        $this->employee->update(['work_mode' => WorkMode::Remote]);
        $this->as($owner)->postJson('/api/company-days', ['date' => '2026-09-29', 'mode' => 'office', 'reason' => 'Junta anual'])->assertCreated();
        $this->at('09:00', '2026-09-29');
        $this->punchFromHome()->assertUnprocessable();

        $this->as($this->user, 'app')->getJson('/api/me/home-office?month=2026-09-01')
            ->assertJsonPath('mode', 'remote')
            ->assertJsonPath('specials.1.mode', 'office');
    }

    public function test_events_reach_their_audience_and_invitees_respond(): void
    {
        $owner = $this->ownerOf($this->company);
        $this->at('10:00');

        $eventId = $this->as($owner)->postJson('/api/events', [
            'title' => 'Capacitación: trabajo en equipo',
            'location' => 'Auditorio',
            'starts_at' => '2026-10-02 09:00',
            'ends_at' => '2026-10-02 12:00',
            'audience_type' => 'all',
        ])->assertCreated()->assertJsonPath('invitees_count', 1)->json('id');

        $this->as($this->user, 'app')->getJson('/api/my-events')->assertOk()->assertJsonPath('data.0.title', 'Capacitación: trabajo en equipo');
        $this->as($this->user, 'app')->postJson("/api/events/{$eventId}/respond", ['response' => 'not_going'])
            ->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->as($this->user, 'app')->postJson("/api/events/{$eventId}/respond", ['response' => 'going'])
            ->assertOk()->assertJsonPath('response', 'going');

        $this->as($owner)->getJson("/api/events/{$eventId}")->assertJsonPath('invitees.0.response', 'going');
        $this->as($this->user, 'app')->getJson('/api/events')->assertForbidden();

        app(TenantManager::class)->connect($this->company);
        $this->assertSame(1, Event::query()->count());
    }

    public function test_employee_sees_own_stats_but_cannot_download_a_report(): void
    {
        $this->at('12:00');

        $this->as($this->user, 'app')->getJson('/api/me/stats?period=month&date=2026-09-28')
            ->assertOk()->assertJsonStructure(['metrics', 'days']);
        // El PDF personal se quitó de la app; el reporte lo saca RH desde el panel
        $this->as($this->user, 'app')->postJson('/api/me/report.pdf?period=month&date=2026-09-28')->assertNotFound();
    }

    public function test_today_becomes_an_absence_after_the_limit_and_a_missing_check_out_is_flagged(): void
    {
        // Viernes 25: entró y no checó salida (turno 09:00–18:00, salida hasta las 22:00)
        $this->at('09:00', '2026-09-25');
        app(TenantManager::class)->connect($this->company);
        $this->registerAttendance($this->employee->refresh(), AttendanceChannel::KioskPin, [], now());

        $stats = fn () => $this->as($this->user, 'app')->getJson('/api/me/stats?period=month&date=2026-09-28')->assertOk();

        // Lunes 28, 09:20: todavía puede checar (falta desde las 09:30)
        $this->at('09:20');
        $before = $stats();
        $days = collect($before->json('days'))->keyBy('date');
        $this->assertSame('pending', $days['2026-09-28']['status']);
        $this->assertTrue($days['2026-09-25']['missing_check_out']);
        $this->assertSame('on_time', $days['2026-09-25']['status']);

        // 09:31 sin entrada: ya es falta, igual que si checara a esa hora
        $this->at('09:31');
        $after = $stats();
        $this->assertSame('absent', collect($after->json('days'))->keyBy('date')['2026-09-28']['status']);
        $this->assertSame($before->json('metrics.unjustified_absences') + 1, $after->json('metrics.unjustified_absences'));
    }

    public function test_check_out_inside_the_window_is_not_flagged(): void
    {
        $this->at('09:00', '2026-09-25');
        app(TenantManager::class)->connect($this->company);
        $this->registerAttendance($this->employee->refresh(), AttendanceChannel::KioskPin, [], now());

        // 21:00 aún está dentro de la ventana de salida (hasta las 22:00)
        $this->at('21:00', '2026-09-25');
        $days = collect($this->as($this->user, 'app')->getJson('/api/me/stats?period=month&date=2026-09-25')->json('days'))->keyBy('date');
        $this->assertFalse($days['2026-09-25']['missing_check_out']);
    }

    public function test_tracking_starts_with_the_first_punch_and_nothing_before_counts(): void
    {
        // Nuevo, sin inicio de registro: aunque su ingreso sea de hace años, no hay faltas ni historial
        $this->at('12:00', '2026-09-23');
        $newcomer = $this->createEmployee($this->company, ['hired_on' => '2020-01-01', 'tracking_starts_on' => null]);
        $newcomerUser = $this->createUserFor($this->company, $newcomer);
        $stats = fn () => $this->as($newcomerUser, 'app')->getJson('/api/me/stats?period=month&date=2026-09-28')->assertOk();

        $this->assertSame(0, $stats()->json('metrics.unjustified_absences'));
        $this->assertNull($stats()->json('tracked_since'));
        $this->as($newcomerUser, 'app')->postJson('/api/requests', ['type' => 'justification', 'starts_on' => '2026-09-21', 'reason' => 'Cita médica'])
            ->assertUnprocessable()->assertJsonValidationErrors('starts_on');

        // Su primera checada (jueves 24) fija el inicio; desde ahí sí cuentan las faltas
        $this->at('09:00', '2026-09-24');
        app(TenantManager::class)->connect($this->company);
        $this->registerAttendance($newcomer->refresh(), AttendanceChannel::KioskPin, [], now());
        $this->assertSame('2026-09-24', $newcomer->refresh()->tracking_starts_on->toDateString());

        $this->at('12:00', '2026-09-28');
        $after = $stats();
        $this->assertSame('2026-09-24', $after->json('tracked_since'));
        // Viernes 25 no vino; lunes 28 ya pasó su límite: 2 faltas, nada antes del 24
        $this->assertSame(2, $after->json('metrics.unjustified_absences'));
        $this->assertSame('not_employed', collect($after->json('days'))->keyBy('date')['2026-09-23']['status']);

        // Antes del inicio no puede pedir nada; desde el inicio sí
        $this->as($newcomerUser, 'app')->postJson('/api/requests', ['type' => 'justification', 'starts_on' => '2026-09-23', 'reason' => 'Cita médica'])
            ->assertUnprocessable()->assertJsonValidationErrors('starts_on');
        $this->as($newcomerUser, 'app')->postJson('/api/requests', ['type' => 'justification', 'starts_on' => '2026-09-25', 'reason' => 'Cita médica'])
            ->assertCreated();

        // RH puede adelantarlo, pero no ponerlo después de su primera checada
        $owner = $this->ownerOf($this->company);
        $this->as($owner)->putJson("/api/employees/{$newcomer->getRouteKey()}", ['tracking_starts_on' => '2026-09-25'])
            ->assertUnprocessable()->assertJsonValidationErrors('tracking_starts_on');
        $this->as($owner)->putJson("/api/employees/{$newcomer->getRouteKey()}", ['tracking_starts_on' => '2026-09-21'])
            ->assertOk();
    }

    public function test_office_charts_cover_the_whole_company_for_admins_and_only_their_areas_for_managers(): void
    {
        $this->at('12:00');
        app(TenantManager::class)->connect($this->company);
        $sales = \App\Models\Area::query()->create(['name' => 'Ventas']);
        $north = Office::query()->create(['name' => 'Sucursal Norte', 'timezone' => 'America/Mexico_City']);
        $this->createEmployee($this->company, ['area_id' => $sales->id, 'office_id' => $north->id]);
        $managerEmployee = $this->createEmployee($this->company, ['area_id' => $sales->id, 'office_id' => $north->id]);
        $sales->managers()->attach($managerEmployee->id);
        $names = fn (User $user) => collect($this->as($user)->getJson('/api/dashboard/offices')->assertOk()->json('offices'))->pluck('name')->sort()->values()->all();

        $this->as($this->ownerOf($this->company))->getJson('/api/dashboard/offices')->assertOk()->assertJsonStructure(['offices' => [['name', 'punctuality']]]);
        $this->assertCount(2, $names($this->ownerOf($this->company)));
        $admin = $this->createUserFor($this->company, $this->createEmployee($this->company), [Role::Admin]);
        $this->assertCount(2, $names($admin));

        // El gerente solo ve la oficina de su área, no la del resto de la empresa
        $manager = $this->createUserFor($this->company, $managerEmployee, [Role::Manager, Role::Employee]);
        $this->assertSame(['Sucursal Norte'], $names($manager));

        $this->as($this->user, 'app')->getJson('/api/dashboard/offices')->assertForbidden();
    }

    public function test_company_days_are_managed_only_with_organization_permission(): void
    {
        $this->at('08:00');
        $this->as($this->user, 'app')->postJson('/api/company-days', ['date' => '2026-09-29', 'mode' => 'remote', 'reason' => 'x'])->assertForbidden();

        $id = $this->as($this->ownerOf($this->company))->postJson('/api/company-days', ['date' => '2026-09-29', 'mode' => 'remote', 'reason' => 'Lluvias'])
            ->assertCreated()->json('id');
        $this->as($this->ownerOf($this->company))->deleteJson("/api/company-days/{$id}")->assertNoContent();

        app(TenantManager::class)->connect($this->company);
        $this->assertSame(0, CompanyDay::query()->count());
    }

    public function test_only_employees_of_free_companies_see_ads_and_can_earn_ad_free_days(): void
    {
        $free = $this->createCompany('free');
        $employee = $this->createUserFor($free, $this->createEmployee($free));
        $admin = $this->createUserFor($free, $this->createEmployee($free), [Role::Admin]);

        $this->as($employee, 'app')->getJson('/api/me')->assertJsonPath('show_ads', true);
        $this->as($admin)->getJson('/api/me')->assertJsonPath('show_ads', false);
        $this->as($this->ownerOf($free))->getJson('/api/me')->assertJsonPath('show_ads', false);
        // Plan de pago: sin anuncios
        $this->as($this->user, 'app')->getJson('/api/me')->assertJsonPath('show_ads', false);

        // Vio el anuncio recompensado completo: 2 días sin anuncios, un canje a la vez
        $this->as($employee, 'app')->postJson('/api/me/ad-free')
            ->assertOk()->assertJsonPath('show_ads', false)->assertJsonPath('ad_free_until', fn ($v) => $v !== null);
        $this->as($employee->refresh(), 'app')->postJson('/api/me/ad-free')->assertUnprocessable()->assertJsonValidationErrors('ad_free');

        $this->travel(3)->days();
        $this->as($employee->refresh(), 'app')->getJson('/api/me')->assertJsonPath('show_ads', true);

        // Quien no ve anuncios no puede canjear
        $this->as($admin)->postJson('/api/me/ad-free')->assertUnprocessable();
    }
}
