<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Office;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\PersonalAccessToken;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Modo kiosko de la app (kiosk.operate) y sesión que vence por inactividad.
 */
class MobileKioskTest extends TestCase
{
    private Company $company;

    private Employee $worker;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany();
        Office::query()->update(['latitude' => 19.4361, 'longitude' => -99.1546, 'geofence_radius' => 30]);
        \App\Models\Shift::query()->update(['requires_geofence' => true]);
        $this->worker = $this->createEmployee($this->company, ['pin' => '135790', 'employee_number' => '00042']);
        $this->admin = $this->createUserFor($this->company, $this->createEmployee($this->company), [Role::Admin]);

        $this->travelTo(Carbon::parse('2026-09-28 09:00', 'America/Mexico_City'));
    }

    private function kioskPunch(string $token, array $data, string $device = 'pixel-8')
    {
        return $this->fromApp($token, $device)->postJson('/api/app/kiosk/punch', $data);
    }

    public function test_an_admin_checks_in_another_employee_with_the_badge_qr_without_geofence(): void
    {
        $token = $this->appLogin($this->admin);

        // Guadalajara: el modo kiosko no valida ubicación, solo la guarda
        $this->kioskPunch($token, ['method' => 'qr', 'qr' => $this->worker->badge_token, 'latitude' => 20.6597, 'longitude' => -103.3496])
            ->assertCreated()
            ->assertJsonPath('employee.name', $this->worker->fullName());

        app(TenantManager::class)->connect($this->company);
        $record = AttendanceRecord::query()->sole();
        $this->assertSame($this->worker->id, $record->employee_id);
        $this->assertSame('app_kiosk_qr', $record->channel->value);
        $this->assertNotNull($record->device_id);
        $this->assertFalse($record->geofence_skipped);
    }

    public function test_an_admin_checks_in_with_employee_number_and_pin_and_attempts_are_limited(): void
    {
        $token = $this->appLogin($this->admin);

        for ($i = 0; $i < 5; $i++) {
            $this->kioskPunch($token, ['method' => 'pin', 'employee_number' => '00042', 'pin' => '000000'])
                ->assertUnprocessable()->assertJsonValidationErrors('pin');
        }
        $this->kioskPunch($token, ['method' => 'pin', 'employee_number' => '00042', 'pin' => '135790'])
            ->assertUnprocessable()->assertJsonPath('errors.pin.0', 'Demasiados intentos. Espera un minuto.');

        $this->travel(2)->minutes();
        $this->kioskPunch($token, ['method' => 'pin', 'employee_number' => '00042', 'pin' => '135790'])
            ->assertCreated()
            ->assertJsonPath('employee.name', $this->worker->fullName());
    }

    public function test_an_expired_badge_is_rejected(): void
    {
        $this->worker->forceFill(['badge_expires_on' => '2026-09-27'])->save();
        $token = $this->appLogin($this->admin);

        $this->kioskPunch($token, ['method' => 'qr', 'qr' => $this->worker->badge_token])
            ->assertUnprocessable()->assertJsonValidationErrors('qr');
    }

    public function test_only_users_with_the_permission_can_use_kiosk_mode(): void
    {
        $employeeUser = $this->createUserFor($this->company, $this->createEmployee($this->company));
        $manager = $this->createUserFor($this->company, $this->createEmployee($this->company), [Role::Manager]);
        $qr = ['method' => 'qr', 'qr' => $this->worker->badge_token];

        $this->kioskPunch($this->appLogin($employeeUser, 'emp-phone'), $qr, 'emp-phone')->assertForbidden();
        $managerToken = $this->appLogin($manager, 'manager-phone');
        $this->kioskPunch($managerToken, $qr, 'manager-phone')->assertForbidden();

        // El dueño se lo asigna al Gerente desde el panel
        RoleModel::query()->where('name', Role::Manager->value)->where('company_id', $this->company->id)->sole()
            ->givePermissionTo(Permission::KioskOperate->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->kioskPunch($managerToken, $qr, 'manager-phone')->assertCreated();
    }

    public function test_me_sends_the_permission_to_admin_and_owner(): void
    {
        $this->fromApp($this->appLogin($this->admin))->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('role', 'admin')
            ->assertJsonFragment(['kiosk.operate']);

        $this->as($this->ownerOf($this->company))->getJson('/api/me')->assertJsonFragment(['kiosk.operate']);
    }

    public function test_the_app_session_closes_after_15_days_without_use(): void
    {
        $token = $this->appLogin($this->admin);

        $this->travel(14)->days();
        $this->fromApp($token)->getJson('/api/me')->assertOk();

        // Cada uso renueva el plazo; 16 días sin usarla la cierra
        $this->travel(16)->days();
        $this->fromApp($token)->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'session_idle');

        // Ese celular ya no ocupa uno de los 2 lugares
        $this->appLogin($this->admin, 'second');
        $this->appLogin($this->admin, 'third');
        $this->assertSame(2, PersonalAccessToken::query()->where('tokenable_id', $this->admin->id)->count());
    }
}
