<?php

namespace Tests\Feature;

use App\Jobs\RegisterDeferredPunch;
use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\Area;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Office;
use App\Models\Plan;
use App\Tenancy\TenantManager;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Subir a Premium desde un pool: la empresa pasa a su base dedicada en la
 * ventana programada (sábados 2:00 a. m., CDMX), con los mismos IDs, y las
 * checadas que llegan durante la copia se registran al terminar.
 */
class PlanDatabaseMoveTest extends TestCase
{
    private const POOL = 'asist_test_pool_basic';

    private TenantManager $tenants;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenants = app(TenantManager::class);
        // Miércoles 30/09/2026, mediodía en CDMX
        $this->travelTo(Carbon::parse('2026-09-30 12:00', 'America/Mexico_City'));
    }

    private function dedicated(Company $company): string
    {
        return 'asist_test_tenant_'.$company->id;
    }

    private function rows(string $database, string $table, ?int $companyId = null): int
    {
        return DB::connection('central')->table("{$database}.{$table}")
            ->when($companyId, fn ($query) => $query->where('company_id', $companyId))
            ->count();
    }

    private function databaseExists(string $name): bool
    {
        return DB::connection('central')->table('information_schema.SCHEMATA')->where('SCHEMA_NAME', $name)->exists();
    }

    private function upgradeToPremium(Company $company)
    {
        return $this->as($this->ownerOf($company))
            ->postJson('/api/company/billing/subscribe', ['plan' => 'premium', 'interval' => 'month'])
            ->assertOk();
    }

    public function test_upgrading_to_premium_waits_for_the_window_and_then_moves_everything(): void
    {
        $company = $this->createCompany('basico');
        $other = $this->createCompany('basico');
        $neighbor = $this->createEmployee($other);

        $ana = $this->createEmployee($company);
        $beto = $this->createEmployee($company);

        $this->tenants->connect($company);
        AttendanceRecord::query()->create([
            'employee_id' => $ana->id, 'office_id' => $ana->office_id, 'shift_id' => $ana->shift_id,
            'work_date' => '2026-09-30', 'type' => 'check_in', 'recorded_at' => now()->subHours(3),
            'channel' => 'app_pin', 'status' => 'on_time',
        ]);
        DB::connection('tenant')->table('area_manager')->insert(['area_id' => Area::query()->value('id'), 'employee_id' => $ana->id]);
        $announcement = Announcement::query()->create([
            'author_user_id' => $this->ownerOf($company)->id, 'title' => 'Aviso', 'body' => 'Hola',
        ]);
        DB::connection('tenant')->table('announcement_employee')->insert(['announcement_id' => $announcement->id, 'employee_id' => $beto->id]);

        // Al cambiar de plan, la base no se mueve: se avisa la próxima ventana (sábado 2:00 CDMX)
        $response = $this->upgradeToPremium($company);
        $this->assertTrue(
            Carbon::parse($response->json('dedicated_database_on'))->eq(Carbon::parse('2026-10-03 02:00', 'America/Mexico_City'))
        );
        $this->assertSame(self::POOL, $company->refresh()->database);

        $this->artisan('companies:move-to-dedicated')->assertSuccessful();

        $target = $this->dedicated($company);
        $this->assertSame($target, $company->refresh()->database);

        // Todo en la base nueva, con los mismos IDs
        $this->assertEqualsCanonicalizing(
            [$ana->id, $beto->id],
            DB::connection('central')->table("{$target}.employees")->pluck('id')->all(),
        );
        $this->assertSame(1, $this->rows($target, 'attendance_records'));
        $this->assertSame(1, $this->rows($target, 'area_manager'));
        $this->assertSame(1, $this->rows($target, 'announcement_employee'));
        $this->assertSame(1, $this->rows($target, 'areas'));

        // El pool ya no tiene nada de la empresa, y la vecina sigue intacta
        foreach (['employees', 'attendance_records', 'announcements', 'areas', 'offices', 'shifts'] as $table) {
            $this->assertSame(0, $this->rows(self::POOL, $table, $company->id), $table);
        }
        $this->assertSame(0, DB::connection('central')->table(self::POOL.'.area_manager')->where('employee_id', $ana->id)->count());
        $this->assertSame(1, $this->rows(self::POOL, 'employees', $other->id));
        $this->tenants->connect($other);
        $this->assertNotNull(Employee::query()->find($neighbor->id));

        $this->tenants->connect($company);
        $this->assertTrue(ActivityLog::query()->where('action', 'database_moved')->exists());

        // La empresa sigue operando desde su base nueva
        $this->as($this->ownerOf($company))->getJson('/api/areas')->assertOk()->assertJsonCount(1);
    }

    public function test_only_moving_up_to_premium_changes_the_database(): void
    {
        // Bajar de Premium: conserva su base dedicada
        $premium = $this->createCompany('premium');
        $this->as($this->ownerOf($premium))
            ->postJson('/api/company/billing/subscribe', ['plan' => 'free', 'interval' => 'month'])
            ->assertOk()
            ->assertJsonPath('dedicated_database_on', null);

        // Básico → Plus: se queda en el pool donde empezó
        $basico = $this->createCompany('basico');
        $this->as($this->ownerOf($basico))
            ->postJson('/api/company/billing/subscribe', ['plan' => 'plus', 'interval' => 'month'])
            ->assertOk()
            ->assertJsonPath('dedicated_database_on', null);

        $this->artisan('companies:move-to-dedicated')->assertSuccessful();

        $this->assertSame($this->dedicated($premium), $premium->refresh()->database);
        $this->assertSame(self::POOL, $basico->refresh()->database);
    }

    public function test_tenants_migrate_never_moves_a_company_away_from_its_data(): void
    {
        // Subió de Básico a Plus: su plan dice pool Plus, pero sus datos siguen en el básico
        $company = $this->createCompany('basico');
        $employee = $this->createEmployee($company);
        $company->update(['plan_id' => Plan::query()->where('slug', 'plus')->value('id')]);

        $this->artisan('tenants:migrate')->assertSuccessful();

        $this->assertSame(self::POOL, $company->refresh()->database);
        app(TenantManager::class)->connect($company);
        $this->assertTrue(Employee::query()->whereKey($employee->id)->exists());
    }

    public function test_a_failed_copy_leaves_the_company_in_the_pool(): void
    {
        $company = $this->createCompany('basico');
        $this->createEmployee($company);
        $company->forceFill(['plan_id' => Plan::query()->where('slug', 'premium')->value('id')])->save();

        // Una base a medio crear con el mismo nombre hace fallar las migraciones
        $target = $this->dedicated($company);
        DB::connection('central')->statement("CREATE DATABASE `{$target}`");
        DB::connection('central')->statement("CREATE TABLE `{$target}`.`employees` (id BIGINT PRIMARY KEY)");

        $this->artisan('companies:move-to-dedicated')->assertSuccessful();

        $this->assertSame(self::POOL, $company->refresh()->database);
        $this->assertFalse($this->databaseExists($target));
        $this->assertSame(1, $this->rows(self::POOL, 'employees', $company->id));
        $this->assertFalse($this->tenants->isMoving($company));
    }

    public function test_punches_during_the_copy_are_queued_and_registered_afterwards_with_their_real_time(): void
    {
        $company = $this->createCompany('basico');
        $employee = $this->createEmployee($company);
        $officeId = Office::query()->value('id');
        $token = $this->as($this->ownerOf($company))
            ->postJson('/api/kiosks', ['name' => 'Entrada', 'office_id' => $officeId])
            ->assertCreated()
            ->json('token');
        $company->forceFill(['plan_id' => Plan::query()->where('slug', 'premium')->value('id')])->save();

        // Lunes 05/10/2026 09:05 CDMX; la copia está en curso
        $punchedAt = Carbon::parse('2026-10-05 09:05', 'America/Mexico_City');
        $this->travelTo($punchedAt);
        Queue::fake();
        $this->tenants->markMoving($company);

        $this->tenants->forget();
        $this->withHeader('X-Kiosk-Token', $token)
            ->postJson('/api/kiosk/punch', ['method' => 'qr', 'qr' => $employee->badge_token])
            ->assertStatus(202)
            ->assertJsonPath('deferred', true)
            ->assertJsonPath('employee.name', $employee->fullName());

        $this->assertSame(0, $this->rows(self::POOL, 'attendance_records', $company->id));

        $job = null;
        Queue::assertPushedOn('deferred-punches', RegisterDeferredPunch::class, function (RegisterDeferredPunch $pushed) use (&$job) {
            $job = $pushed;

            return true;
        });

        // Mientras siga la marca, el job no registra nada
        $job->handle($this->tenants);
        $this->assertSame(0, $this->rows(self::POOL, 'attendance_records', $company->id));

        $this->tenants->moveToDedicated($company->refresh()->load('plan'));
        $this->tenants->clearMoving($company);
        $this->travel(10)->minutes();

        $job->handle($this->tenants);

        $this->tenants->connect($company->refresh());
        $record = AttendanceRecord::query()->sole();
        $this->assertSame($employee->id, $record->employee_id);
        $this->assertTrue($record->recorded_at->eq($punchedAt));
        $this->assertSame(0, $this->rows(self::POOL, 'attendance_records', $company->id));
    }

    public function test_panel_writes_pause_while_the_copy_runs_but_reads_keep_working(): void
    {
        $company = $this->createCompany('basico');
        $owner = $this->ownerOf($company);
        $this->tenants->markMoving($company);

        $this->as($owner)->postJson('/api/areas', ['name' => 'Almacén'])
            ->assertStatus(503)
            ->assertJsonPath('code', 'maintenance');
        $this->as($owner)->getJson('/api/areas')->assertOk();

        $this->tenants->clearMoving($company);
        $this->as($owner)->postJson('/api/areas', ['name' => 'Almacén'])->assertCreated();
    }

    public function test_the_move_runs_on_saturdays_at_two_am_central_mexico_time(): void
    {
        Artisan::call('schedule:list');

        $event = collect(app(Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'companies:move-to-dedicated'));

        $this->assertNotNull($event);
        $this->assertSame('0 2 * * 6', $event->expression);
        $this->assertSame('America/Mexico_City', $event->timezone);
    }
}
