<?php

namespace Tests\Feature;

use App\Enums\WorkMode;
use App\Jobs\RegisterDeferredPunch;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Office;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * App del empleado: sesión por celular (máximo 2), oficina en /me, checada
 * en cola si el sistema está saturado y foto opcional después de checar.
 */
class MobileAppTest extends TestCase
{
    private const OFFICE_LAT = 19.4361;

    private const OFFICE_LNG = -99.1546;

    private Company $company;

    private Employee $employee;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany();
        Office::query()->update(['name' => 'Oficina CDMX', 'latitude' => self::OFFICE_LAT, 'longitude' => self::OFFICE_LNG, 'geofence_radius' => 30]);
        \App\Models\Shift::query()->update(['requires_geofence' => true]);
        $this->employee = $this->createEmployee($this->company, ['pin' => '246810']);
        $this->user = $this->createUserFor($this->company, $this->employee);

        // Lunes 28/09/2026 09:00 CDMX
        $this->travelTo(Carbon::parse('2026-09-28 09:00', 'America/Mexico_City'));
    }

    private function devices(): int
    {
        app(TenantManager::class)->connect($this->company);

        return Device::query()->where('user_id', $this->user->id)->count();
    }

    private function pinPunch(string $token, array $extra = [])
    {
        return $this->fromApp($token)->postJson('/api/attendance/punch', [
            'method' => 'pin', 'pin' => '246810', 'device_identifier' => 'pixel-8',
            'latitude' => self::OFFICE_LAT, 'longitude' => self::OFFICE_LNG, 'accuracy' => 10,
            ...$extra,
        ]);
    }

    public function test_a_user_can_keep_at_most_two_phones_signed_in(): void
    {
        $first = $this->appLogin($this->user, 'pixel-8');
        $this->travel(1)->minutes();
        $second = $this->appLogin($this->user, 'iphone-15');
        $this->travel(1)->minutes();

        $third = fn (array $extra = []) => $this->postJson('/api/app/login', [
            'email' => $this->user->email, 'password' => 'password', 
            'company_code' => $this->company->code, ...$this->appDevice('moto-g', 'device-b'), ...$extra,
        ]);

        $third()->assertStatus(409)
            ->assertJsonPath('code', 'device_limit')
            ->assertJsonCount(2, 'devices')
            ->assertJsonPath('devices.0.name', 'Celular pixel-8');
        $this->assertSame(2, $this->devices());

        // Continúa aquí: se cierra la sesión del más antiguo
        $third(['replace_oldest' => true])->assertOk()->assertJsonStructure(['token']);
        $this->assertSame(2, $this->devices());

        $this->fromApp($first, 'pixel-8')->getJson('/api/me')->assertUnauthorized();
        $this->fromApp($second, 'iphone-15')->getJson('/api/me')->assertOk();
    }

    public function test_signing_in_again_on_the_same_phone_does_not_take_another_slot(): void
    {
        $old = $this->appLogin($this->user);
        $new = $this->appLogin($this->user);

        $this->assertSame(1, $this->devices());
        $this->fromApp($old)->getJson('/api/me')->assertUnauthorized();
        $this->fromApp($new)->getJson('/api/me')->assertOk();
    }

    public function test_a_token_only_works_on_the_phone_that_opened_the_session(): void
    {
        $token = $this->appLogin($this->user, 'pixel-8');

        $this->fromApp($token, 'otro-celular')->getJson('/api/me')
            ->assertUnauthorized()
            ->assertJsonPath('code', 'device_session_ended');

        // El token quedó invalidado
        $this->fromApp($token, 'pixel-8')->getJson('/api/me')->assertUnauthorized();
    }

    public function test_logging_out_frees_the_phone_slot(): void
    {
        $token = $this->appLogin($this->user);

        $this->fromApp($token)->postJson('/api/app/logout')->assertOk();

        $this->assertSame(0, $this->devices());
    }

    public function test_revoking_a_phone_from_the_panel_ends_its_session(): void
    {
        $token = $this->appLogin($this->user);
        app(TenantManager::class)->connect($this->company);
        $device = Device::query()->where('user_id', $this->user->id)->firstOrFail();

        $this->as($this->ownerOf($this->company))->postJson("/api/devices/{$device->getRouteKey()}/revoke")->assertOk();

        $this->fromApp($token)->getJson('/api/me')->assertUnauthorized();
        $this->postJson('/api/app/login', [
            'email' => $this->user->email, 'password' => 'password', 
            'company_code' => $this->company->code, ...$this->appDevice(),
        ])->assertForbidden()->assertJsonPath('code', 'device_revoked');
    }

    public function test_the_push_token_is_saved_on_login_and_can_be_refreshed(): void
    {
        $token = $this->appLogin($this->user, extra: ['push_token' => 'fcm-1']);
        app(TenantManager::class)->connect($this->company);
        $this->assertSame('fcm-1', Device::query()->sole()->push_token);

        $this->fromApp($token)->putJson('/api/devices/current/push-token', ['push_token' => 'fcm-2'])->assertOk();

        app(TenantManager::class)->connect($this->company);
        $this->assertSame('fcm-2', Device::query()->sole()->push_token);
    }

    public function test_me_includes_the_employee_office(): void
    {
        $token = $this->appLogin($this->user);

        $this->fromApp($token)->getJson('/api/me')
            ->assertOk()
            ->assertJsonPath('employee.office.name', 'Oficina CDMX')
            ->assertJsonPath('employee.name', $this->employee->fullName());
    }

    public function test_a_punch_is_registered_right_away_and_returns_the_name(): void
    {
        $token = $this->appLogin($this->user);

        $this->pinPunch($token)
            ->assertCreated()
            ->assertJsonPath('type', 'check_in')
            ->assertJsonPath('local_time', '09:00')
            ->assertJsonPath('employee.name', $this->employee->fullName());
    }

    public function test_when_the_system_is_saturated_the_punch_is_queued_with_its_real_time(): void
    {
        config(['attendance.max_concurrent_punches' => 0]);
        $token = $this->appLogin($this->user);
        Queue::fake();

        $this->pinPunch($token)
            ->assertStatus(202)
            ->assertJsonPath('deferred', true)
            ->assertJsonPath('employee.name', $this->employee->fullName());

        Queue::assertPushedOn('deferred-punches', RegisterDeferredPunch::class);
        app(TenantManager::class)->connect($this->company);
        $this->assertSame(0, AttendanceRecord::query()->count());
    }

    public function test_a_queued_punch_outside_the_geofence_is_rejected_right_away(): void
    {
        config(['attendance.max_concurrent_punches' => 0]);
        $token = $this->appLogin($this->user);
        Queue::fake();

        $this->pinPunch($token, ['latitude' => 20.6597, 'longitude' => -103.3496]) // Guadalajara
            ->assertUnprocessable()
            ->assertJsonValidationErrors('attendance');
        Queue::assertNothingPushed();

        // En home office el mismo lugar sí se acepta
        app(TenantManager::class)->connect($this->company);
        $this->employee->update(['work_mode' => WorkMode::Remote]);
        $this->pinPunch($token, ['latitude' => 20.6597, 'longitude' => -103.3496])->assertStatus(202);
    }

    public function test_the_optional_photo_is_attached_to_the_punch(): void
    {
        Storage::fake('local');
        $token = $this->appLogin($this->user);
        $uuid = (string) Str::uuid();

        $this->pinPunch($token, ['client_uuid' => $uuid])->assertCreated();

        $this->fromApp($token)->post('/api/attendance/photo', [
            'client_uuid' => $uuid,
            'photo' => UploadedFile::fake()->image('selfie.jpg', 640, 640),
        ], ['Accept' => 'application/json'])->assertCreated();

        app(TenantManager::class)->connect($this->company);
        $record = AttendanceRecord::query()->sole();
        $this->assertNotNull($record->photo_path);
        Storage::disk('local')->assertExists($record->photo_path);

        // Otro empleado no puede tocar esa checada
        $other = $this->createUserFor($this->company, $this->createEmployee($this->company));
        $otherToken = $this->appLogin($other, 'otro-celular');
        $this->fromApp($otherToken, 'otro-celular')->post('/api/attendance/photo', [
            'client_uuid' => $uuid,
            'photo' => UploadedFile::fake()->image('otra.jpg'),
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        // El panel la ve con su photo_url; quien no ve a ese empleado, no
        $this->as($this->ownerOf($this->company))->getJson('/api/attendance')
            ->assertJsonPath('data.0.photo_url', "/api/attendance/{$record->id}/photo?v=".basename($record->photo_path));
        $this->as($this->ownerOf($this->company))->get("/api/attendance/{$record->id}/photo")->assertOk();
        $this->as($other, 'app')->get("/api/attendance/{$record->id}/photo")->assertNotFound();
    }

    public function test_free_plan_has_no_punch_photos_and_old_photos_are_pruned_by_plan(): void
    {
        Storage::fake('local');
        $token = $this->appLogin($this->user);
        $uuid = (string) Str::uuid();
        $this->pinPunch($token, ['client_uuid' => $uuid])->assertCreated();

        // Básico guarda 120 días: una foto de hace 130 se borra, la de hoy se queda
        app(TenantManager::class)->connect($this->company);
        $old = 'attendance/'.$this->company->id.'/'.now()->subDays(130)->format('Y/m/d').'/vieja.jpg';
        $today = 'attendance/'.$this->company->id.'/'.now()->format('Y/m/d').'/hoy.jpg';
        Storage::disk('local')->put($old, 'x');
        Storage::disk('local')->put($today, 'x');
        $record = AttendanceRecord::query()->sole();
        $record->forceFill(['photo_path' => $today])->save();
        $oldRecord = $record->replicate()->fill(['work_date' => now()->subDays(130)->toDateString(), 'client_uuid' => null]);
        $oldRecord->forceFill(['photo_path' => $old])->save();

        $this->artisan('attendance:prune-photos')->assertSuccessful();
        Storage::disk('local')->assertMissing($old);
        Storage::disk('local')->assertExists($today);
        app(TenantManager::class)->connect($this->company);
        $this->assertNull($oldRecord->fresh()->photo_path);
        $this->assertSame($today, $record->fresh()->photo_path);

        // En Free no se aceptan fotos y, al bajar de plan, se borran todas
        $this->company->update(['plan_id' => \App\Models\Plan::free()->id]);
        $this->fromApp($token)->post('/api/attendance/photo', [
            'client_uuid' => $uuid,
            'photo' => UploadedFile::fake()->image('lugar.jpg'),
        ], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('photo');

        $this->artisan('attendance:prune-photos')->assertSuccessful();
        Storage::disk('local')->assertMissing($today);
        app(TenantManager::class)->connect($this->company);
        $this->assertNull($record->fresh()->photo_path);
    }

    public function test_a_photo_sent_while_the_punch_is_queued_is_attached_when_it_is_registered(): void
    {
        Storage::fake('local');
        config(['attendance.max_concurrent_punches' => 0]);
        $token = $this->appLogin($this->user);
        $uuid = (string) Str::uuid();
        Queue::fake();

        $this->pinPunch($token, ['client_uuid' => $uuid])->assertStatus(202);
        $this->fromApp($token)->post('/api/attendance/photo', [
            'client_uuid' => $uuid,
            'photo' => UploadedFile::fake()->image('selfie.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $job = null;
        Queue::assertPushed(RegisterDeferredPunch::class, function (RegisterDeferredPunch $pushed) use (&$job) {
            $job = $pushed;

            return true;
        });
        $job->handle(app(TenantManager::class));

        app(TenantManager::class)->connect($this->company);
        $record = AttendanceRecord::query()->sole();
        $this->assertSame($uuid, $record->client_uuid);
        $this->assertNotNull($record->photo_path);
    }
}
