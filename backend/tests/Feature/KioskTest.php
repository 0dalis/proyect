<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Kiosk;
use App\Models\Office;
use App\Tenancy\TenantManager;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class KioskTest extends TestCase
{
    private Company $company;

    private Employee $employee;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany();
        $this->employee = $this->createEmployee($this->company, ['employee_number' => '00042', 'pin' => '432100']);

        app(TenantManager::class)->connect($this->company);
        $officeId = Office::query()->value('id');

        $this->token = $this->as($this->ownerOf($this->company))->postJson('/api/kiosks', [
            'name' => 'Entrada almacén',
            'office_id' => $officeId,
        ])->assertCreated()->json('token');

        $this->travelTo(Carbon::parse('2026-09-28 09:05', 'America/Mexico_City'));
    }

    private function kiosk(?string $token = null)
    {
        app(TenantManager::class)->forget();

        return $this->withHeader('X-Kiosk-Token', $token ?? $this->token);
    }

    public function test_kiosk_needs_a_valid_token(): void
    {
        $this->kiosk('1|1|incorrecto')->getJson('/api/kiosk/me')->assertUnauthorized();
        $this->kiosk()->getJson('/api/kiosk/me')->assertOk()->assertJsonPath('kiosk.name', 'Entrada almacén')
            ->assertJsonStructure(['office' => ['latitude', 'longitude', 'timezone']]);
    }

    public function test_employee_checks_in_with_badge_qr_without_geofence(): void
    {
        $this->kiosk()->postJson('/api/kiosk/punch', ['method' => 'qr', 'qr' => $this->employee->badge_token])
            ->assertCreated()
            ->assertJsonPath('type', 'check_in')
            ->assertJsonPath('status', 'on_time')
            ->assertJsonPath('employee.employee_code', $this->employee->employee_code)
            ->assertJsonPath('employee.photo', null); // sin foto subida: la pantalla muestra iniciales
    }

    public function test_reissued_badge_invalidates_the_old_qr(): void
    {
        $oldToken = $this->employee->badge_token;

        $this->as($this->ownerOf($this->company))->postJson("/api/employees/{$this->employee->getRouteKey()}/badge")->assertOk();

        $this->kiosk()->postJson('/api/kiosk/punch', ['method' => 'qr', 'qr' => $oldToken])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('qr');
    }

    public function test_expired_temporary_badge_is_rejected(): void
    {
        $this->employee->forceFill(['badge_expires_on' => '2026-09-27'])->save();

        $this->kiosk()->postJson('/api/kiosk/punch', ['method' => 'qr', 'qr' => $this->employee->badge_token])
            ->assertUnprocessable();
    }

    public function test_the_kiosk_only_accepts_six_digit_pins(): void
    {
        foreach (['4321', '43210', '4321000'] as $pin) {
            $this->kiosk()->postJson('/api/kiosk/punch', ['method' => 'pin', 'employee_number' => '00042', 'pin' => $pin])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('pin');
            $this->kiosk()->postJson('/api/kiosk/my-attendance', ['method' => 'pin', 'employee_number' => '00042', 'pin' => $pin])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('pin');
        }

        $this->assertSame(0, $this->employee->attendanceRecords()->count());
    }

    public function test_employee_checks_in_with_number_and_pin_and_no_photo_is_kept(): void
    {
        $this->kiosk()->postJson('/api/kiosk/punch', ['method' => 'pin', 'employee_number' => '00042', 'pin' => '000000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pin');

        $photo = 'data:image/png;base64,'.base64_encode(base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));

        $this->kiosk()->postJson('/api/kiosk/punch', ['method' => 'pin', 'employee_number' => '00042', 'pin' => '432100', 'photo' => $photo])
            ->assertCreated();

        // El kiosko ya no guarda fotos aunque una versión vieja la mande
        $this->assertNull($this->employee->attendanceRecords()->first()->photo_path);
    }

    public function test_kiosk_of_one_company_cannot_find_employees_of_another(): void
    {
        $other = $this->createCompany();
        $stranger = $this->createEmployee($other, ['employee_number' => '00042', 'pin' => '432100']);

        $this->kiosk()->postJson('/api/kiosk/punch', ['method' => 'qr', 'qr' => $stranger->badge_token])
            ->assertUnprocessable();
    }

    public function test_badge_pdf_is_generated(): void
    {
        $this->as($this->ownerOf($this->company))
            ->get("/api/employees/{$this->employee->getRouteKey()}/badge.pdf")
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_news_board_shows_only_kiosk_announcements(): void
    {
        $owner = $this->ownerOf($this->company);

        // Básico tiene kiosko pero no puede enviar avisos: eso es de Plus y Premium
        $this->as($owner)->postJson('/api/announcements', ['title' => 'Posada', 'body' => 'x', 'audience_type' => 'all'])
            ->assertForbidden()->assertJsonPath('code', 'module_not_in_plan');
        $this->company->update(['plan_id' => \App\Models\Plan::query()->where('slug', 'plus')->value('id')]);
        $owner = $owner->fresh();

        $today = now($this->company->timezone ?: config('app.timezone'));
        $posada = ['title' => 'Posada el viernes', 'body' => 'Todos invitados', 'audience_type' => 'all', 'show_on_kiosk' => true];

        // En el kiosko es obligatorio decir hasta cuándo: desde hoy y máximo 6 meses
        $this->as($owner)->postJson('/api/announcements', $posada)->assertJsonValidationErrors('kiosk_until');
        $this->as($owner)->postJson('/api/announcements', [...$posada, 'kiosk_until' => $today->copy()->subDay()->toDateString()])->assertJsonValidationErrors('kiosk_until');
        $this->as($owner)->postJson('/api/announcements', [...$posada, 'kiosk_until' => $today->copy()->addMonths(7)->toDateString()])->assertJsonValidationErrors('kiosk_until');
        $this->as($owner)->postJson('/api/announcements', [...$posada, 'kiosk_until' => '<script>'])->assertJsonValidationErrors('kiosk_until');

        $this->as($owner)->postJson('/api/announcements', [...$posada, 'kiosk_until' => $today->copy()->addDays(3)->toDateString()])->assertCreated()
            ->assertJsonPath('kiosk_until', $today->copy()->addDays(3)->toDateString());
        // Sin kiosko la fecha se ignora
        $this->as($owner)->postJson('/api/announcements', ['title' => 'Solo gerentes', 'body' => 'Junta', 'audience_type' => 'roles', 'audience_ids' => ['manager'], 'kiosk_until' => 'x'])
            ->assertCreated()->assertJsonMissingPath('kiosk_until');

        $this->kiosk()->getJson('/api/kiosk/news')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.title', 'Posada el viernes');

        // Se sigue viendo su último día y desaparece al siguiente
        $this->travelTo($today->copy()->addDays(3)->setTime(23, 0));
        $this->kiosk()->getJson('/api/kiosk/news')->assertJsonCount(1);
        $this->travelTo($today->copy()->addDays(4)->setTime(0, 30));
        $this->kiosk()->getJson('/api/kiosk/news')->assertJsonCount(0);
    }

    public function test_panel_sets_the_web_kiosk_theme(): void
    {
        $this->kiosk()->getJson('/api/kiosk/me')->assertJsonPath('kiosk.theme', 'light');

        app(TenantManager::class)->connect($this->company);
        $kioskId = Kiosk::query()->value('id');
        $owner = $this->ownerOf($this->company);

        $this->as($owner)->putJson("/api/kiosks/{$kioskId}", ['theme' => 'neon'])->assertUnprocessable();
        $this->as($owner)->putJson("/api/kiosks/{$kioskId}", ['theme' => 'dark'])->assertOk();

        $this->kiosk()->getJson('/api/kiosk/me')->assertJsonPath('kiosk.theme', 'dark');
    }

    public function test_deleting_a_kiosk_keeps_its_punches_and_disconnects_the_tablet(): void
    {
        $this->kiosk()->postJson('/api/kiosk/punch', ['method' => 'qr', 'qr' => $this->employee->badge_token])->assertCreated();

        app(TenantManager::class)->connect($this->company);
        $kioskId = Kiosk::query()->value('id');
        $this->as($this->ownerOf($this->company))->deleteJson("/api/kiosks/{$kioskId}")->assertNoContent();

        $this->kiosk()->getJson('/api/kiosk/me')->assertUnauthorized();
        app(TenantManager::class)->connect($this->company);
        $this->assertSame(1, AttendanceRecord::query()->where('employee_id', $this->employee->id)->whereNull('kiosk_id')->count());
    }

    public function test_leaving_within_the_shift_tolerance_counts_as_on_time(): void
    {
        $qr = ['method' => 'qr', 'qr' => $this->employee->badge_token];
        $this->kiosk()->postJson('/api/kiosk/punch', $qr)->assertCreated();

        $this->travelTo(Carbon::parse('2026-09-28 17:52', 'America/Mexico_City'));
        $this->kiosk()->postJson('/api/kiosk/punch', $qr)->assertCreated()
            ->assertJsonPath('status', 'on_time')
            ->assertJsonPath('minutes_early', 8); // se guarda lo que pasó
    }

    public function test_kiosk_asks_before_registering_an_early_leave(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $qr = ['method' => 'qr', 'qr' => $this->employee->badge_token];
        $this->kiosk()->postJson('/api/kiosk/punch', $qr)->assertCreated();

        $this->travelTo(Carbon::parse('2026-09-28 11:00', 'America/Mexico_City'));
        $photo = 'data:image/png;base64,'.base64_encode('x');
        $this->kiosk()->postJson('/api/kiosk/punch', [...$qr, 'photo' => $photo])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('early_leave');
        $this->assertSame(1, $this->employee->attendanceRecords()->count());
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('local')->allFiles('attendance/'.$this->company->id));

        $this->kiosk()->postJson('/api/kiosk/punch', [...$qr, 'confirm_early_leave' => true])->assertCreated()
            ->assertJsonPath('status', 'early_leave');
    }
}
