<?php

namespace Tests\Feature;

use App\Enums\AttendanceChannel;
use App\Models\ActivityLog;
use App\Models\Area;
use App\Models\Company;
use App\Models\Employee;
use App\Models\Office;
use App\Models\Shift;
use App\Models\User;
use App\Mail\auth\mailAccesoApp;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Carga masiva: importar nombre, apellidos y sueldo, y luego organizarlos
 * (oficina, turno, área, tipo y app) desde una tabla.
 */
class EmployeeBulkTest extends TestCase
{
    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        $this->company = $this->createCompany('basico');
        $this->owner = $this->ownerOf($this->company);
    }

    private function import(array $rows): TestResponse
    {
        return $this->as($this->owner)->postJson('/api/employees/import', ['rows' => $rows]);
    }

    private function sampleRows(): array
    {
        return [
            ['first_name' => 'Ana', 'last_name' => 'López', 'salary' => 9500, 'salary_period' => 'monthly'],
            ['first_name' => 'Beto', 'last_name' => 'Ruiz', 'salary' => 450, 'salary_period' => 'daily'],
            ['first_name' => 'Caro', 'last_name' => 'Díaz'],
        ];
    }

    public function test_imported_employees_are_created_without_organization(): void
    {
        $this->import($this->sampleRows())->assertCreated()->assertJsonPath('created', 3)->assertJsonPath('pending', 3);

        app(TenantManager::class)->connect($this->company);
        $ana = Employee::query()->where('first_name', 'Ana')->firstOrFail();
        $this->assertNull($ana->office_id);
        $this->assertNull($ana->shift_id);
        $this->assertNull($ana->employment_type);
        $this->assertSame('inactive', $ana->status->value);
        $this->assertEquals(9500, $ana->salary);
        $this->assertSame('monthly', $ana->salary_period);
        $this->assertNotNull($ana->employee_number);
        $this->assertNull(Employee::query()->where('first_name', 'Caro')->value('salary'));

        $this->as($this->owner)->getJson('/api/employees/setup')->assertOk()->assertJsonPath('count', 3);
        $list = collect($this->as($this->owner)->getJson('/api/employees?per_page=50')->json('data'));
        $this->assertSame(3, $list->where('needs_setup', true)->count());
    }

    public function test_the_import_is_checked_row_by_row_and_against_the_plan(): void
    {
        $this->import([['first_name' => 'Sin apellido']])
            ->assertUnprocessable()->assertJsonValidationErrors('rows.0.last_name');
        $this->import([['first_name' => 'A', 'last_name' => 'B', 'salary' => 100]])
            ->assertUnprocessable()->assertJsonValidationErrors('rows.0.salary_period');

        // Básico permite 25
        $rows = array_fill(0, 26, ['first_name' => 'Uno', 'last_name' => 'Más']);
        $this->import($rows)->assertUnprocessable()->assertJsonValidationErrors('rows');

        app(TenantManager::class)->connect($this->company);
        $this->assertSame(0, Employee::query()->count());
    }

    /** Oficina, turno y área por defecto de la empresa de prueba. */
    private function catalog(): array
    {
        app(TenantManager::class)->connect($this->company);
        $office = Office::query()->where('is_default', true)->firstOrFail();

        return [
            'office_id' => $office->id,
            'shift_id' => Shift::query()->where('office_id', $office->id)->value('id'),
            'area_id' => Area::query()->value('id'),
        ];
    }

    public function test_complete_rows_come_in_active_with_hire_date_and_the_rest_stay_pending(): void
    {
        $catalog = $this->catalog();

        $this->as($this->owner)->postJson('/api/employees/import', [
            'app_access' => true,
            'rows' => [
                // Ya trabajaba antes del sistema: trae su antigüedad y todo lo de organizar
                ['first_name' => 'Ana', 'last_name' => 'López', 'salary' => 4750, 'salary_period' => 'biweekly',
                    'hired_on' => '2019-03-15', 'position' => 'Cajera', 'email' => 'ana@ejemplo.com',
                    ...$catalog, 'employment_type' => 'permanent'],
                ['first_name' => 'Beto', 'last_name' => 'Ruiz', 'salary' => 2200, 'salary_period' => 'weekly', 'position' => 'Almacén'],
            ],
        ])->assertCreated()
            ->assertJsonPath('created', 2)->assertJsonPath('activated', 1)
            ->assertJsonPath('with_app', 1)->assertJsonPath('pending', 1);

        app(TenantManager::class)->connect($this->company);
        $ana = Employee::query()->where('first_name', 'Ana')->firstOrFail();
        $this->assertSame('active', $ana->status->value);
        $this->assertSame('2019-03-15', $ana->hired_on->toDateString());
        $this->assertSame('biweekly', $ana->salary_period);
        $this->assertTrue(User::query()->where('email', 'ana@ejemplo.com')->exists());

        $beto = Employee::query()->where('first_name', 'Beto')->firstOrFail();
        $this->assertSame('inactive', $beto->status->value);
        $this->assertTrue($beto->needsSetup());

        // En Organizar se completa lo que falta, incluido su ingreso y puesto
        $this->as($this->owner)->postJson('/api/employees/organize', ['employees' => [
            ['id' => $beto->id, ...$catalog, 'employment_type' => 'permanent', 'hired_on' => '2021-06-01', 'position' => 'Almacenista'],
        ]])->assertOk();
        $beto->refresh();
        $this->assertSame('2021-06-01', $beto->hired_on->toDateString());
        $this->assertSame('Almacenista', $beto->position);
        $this->assertSame('active', $beto->status->value);
    }

    public function test_the_import_is_rate_limited(): void
    {
        for ($i = 0; $i < 10; $i++) {
            $this->import([['first_name' => 'Sin apellido']])->assertUnprocessable();
        }
        $this->import([['first_name' => 'Sin apellido']])->assertStatus(429);
    }

    public function test_the_import_rejects_formulas_scripts_and_malformed_values(): void
    {
        // Muchos casos seguidos: el límite de 10 por minuto se prueba aparte
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $catalog = $this->catalog();
        $bad = [
            // Inyección de fórmula al exportar a Excel
            [['first_name' => '=HYPERLINK("http://x","clic")', 'last_name' => 'Ruiz'], 'rows.0.first_name'],
            [['first_name' => 'Ana', 'last_name' => '@SUM(1+1)'], 'rows.0.last_name'],
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => '+cmd|/C calc'], 'rows.0.position'],
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => "-2+3"], 'rows.0.position'],
            // HTML / script y caracteres de control
            [['first_name' => '<script>alert(1)</script>', 'last_name' => 'Ruiz'], 'rows.0.first_name'],
            [['first_name' => 'Ana', 'last_name' => "Ru\u{0000}iz"], 'rows.0.last_name'],
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'position' => "Caja\u{0007}"], 'rows.0.position'],
            // Tipos y formatos
            [['first_name' => ['Ana'], 'last_name' => 'Ruiz'], 'rows.0.first_name'],
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'hired_on' => '15/03/2019'], 'rows.0.hired_on'],
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'hired_on' => '2999-01-01'], 'rows.0.hired_on'],
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'email' => 'no-es-correo'], 'rows.0.email'],
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'salary' => 100, 'salary_period' => 'yearly'], 'rows.0.salary_period'],
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'salary' => -5, 'salary_period' => 'daily'], 'rows.0.salary'],
            // Ids que no existen en esta empresa, y turno de otra oficina
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'office_id' => 999999], 'rows.0.office_id'],
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', ...$catalog, 'shift_id' => 999999], 'rows.0.shift_id'],
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', 'employment_type' => 'freelance'], 'rows.0.employment_type'],
            [['first_name' => 'Ana', 'last_name' => 'Ruiz', ...$catalog, 'employment_type' => 'temporary'], 'rows.0.contract_ends_on'],
        ];

        foreach ($bad as $i => [$row, $field]) {
            $response = $this->import([$row]);
            $this->assertSame(422, $response->status(), "Caso {$i} debió rechazarse: ".json_encode($row));
            $response->assertJsonValidationErrors($field);
        }

        // Más filas de las permitidas por carga, o algo que no es una lista
        $this->import(array_fill(0, 501, ['first_name' => 'Uno', 'last_name' => 'Más']))
            ->assertUnprocessable()->assertJsonValidationErrors('rows');
        $this->as($this->owner)->postJson('/api/employees/import', ['rows' => 'DROP TABLE employees'])
            ->assertUnprocessable()->assertJsonValidationErrors('rows');

        app(TenantManager::class)->connect($this->company);
        $this->assertSame(0, Employee::query()->count());
    }

    public function test_the_import_rejects_duplicates_in_the_file_and_against_existing_employees(): void
    {
        $this->import([['first_name' => 'Ana', 'last_name' => 'López', 'email' => 'ana@ejemplo.com']])->assertCreated();

        // Mismo nombre (sin importar acentos ni mayúsculas) y mismo correo que alguien que ya existe
        $this->import([['first_name' => 'ANA', 'last_name' => 'Lopez']])
            ->assertUnprocessable()->assertJsonValidationErrors('rows.0.first_name');
        $this->import([['first_name' => 'Otra', 'last_name' => 'Persona', 'email' => 'ANA@ejemplo.com']])
            ->assertUnprocessable()->assertJsonValidationErrors('rows.0.email');
        // Repetidos dentro del mismo archivo
        $this->import([['first_name' => 'Caro', 'last_name' => 'Díaz'], ['first_name' => 'Caro', 'last_name' => 'Díaz']])
            ->assertUnprocessable()->assertJsonValidationErrors('rows.1.first_name');

        app(TenantManager::class)->connect($this->company);
        $this->assertSame(1, Employee::query()->count());
    }

    public function test_exported_csv_neutralizes_values_that_look_like_formulas(): void
    {
        $exporter = new class { use \App\Traits\functions; };

        $this->assertSame(
            ["'=HYPERLINK(1)", "'+1", "'-1+2", "'@SUM(A1)", 'Ana', -250.5, 1200, null],
            $exporter->csvSafeRow(['=HYPERLINK(1)', '+1', '-1+2', '@SUM(A1)', 'Ana', -250.5, 1200, null]),
        );
    }

    public function test_employees_without_shift_cannot_check_in_and_reports_still_work(): void
    {
        $this->import($this->sampleRows())->assertCreated();
        app(TenantManager::class)->connect($this->company);
        $ana = Employee::query()->where('first_name', 'Ana')->firstOrFail();

        try {
            $this->registerAttendance($ana, AttendanceChannel::KioskPin);
            $this->fail('No debió checar sin organizar');
        } catch (ValidationException $e) {
            // Sin organizar queda inactivo: se rechaza antes de revisar el turno
            $this->assertStringContainsString('activo', $e->getMessage());
        }

        $this->as($this->owner)->getJson('/api/reports/attendance?from=2026-09-01&to=2026-09-15')->assertOk();
        $this->as($this->owner)->getJson("/api/employees/{$ana->getRouteKey()}")->assertOk()->assertJsonPath('needs_setup', true);
    }

    public function test_organizing_assigns_everything_and_gives_app_access(): void
    {
        $this->import($this->sampleRows())->assertCreated();
        app(TenantManager::class)->connect($this->company);
        $ids = Employee::query()->orderBy('id')->pluck('id')->all();
        $office = Office::query()->firstOrFail();
        $shift = Shift::query()->where('office_id', $office->id)->firstOrFail();
        $area = Area::query()->firstOrFail();
        $row = fn (int $id, array $extra = []) => [
            'id' => $id, 'office_id' => $office->id, 'shift_id' => $shift->id, 'area_id' => $area->id,
            'employment_type' => 'permanent', 'app_access' => false, ...$extra,
        ];

        // Turno de otra oficina
        $other = Office::query()->create(['name' => 'Norte', 'geofence_radius' => 50, 'timezone' => 'America/Monterrey']);
        $this->as($this->owner)->postJson('/api/employees/organize', ['employees' => [$row($ids[0], ['office_id' => $other->id])]])
            ->assertUnprocessable()->assertJsonValidationErrors('employees.0.shift_id');
        // Temporal sin fin de contrato y app sin correo
        $this->as($this->owner)->postJson('/api/employees/organize', ['employees' => [
            $row($ids[0], ['employment_type' => 'temporary']),
            $row($ids[1], ['app_access' => true]),
        ]])->assertUnprocessable()->assertJsonValidationErrors(['employees.0.contract_ends_on', 'employees.1.email']);

        $this->as($this->owner)->postJson('/api/employees/organize', ['employees' => [
            $row($ids[0], ['app_access' => true, 'email' => 'ana@empresa.test']),
            $row($ids[1], ['employment_type' => 'temporary', 'contract_ends_on' => '2026-12-31']),
            $row($ids[2]),
        ]])->assertOk()->assertJsonPath('organized', 3)->assertJsonPath('with_app', 1)->assertJsonPath('pending', 0);

        app(TenantManager::class)->connect($this->company);
        $this->assertSame(0, Employee::query()->needsSetup()->count());
        $this->assertSame(3, Employee::query()->where('status', 'active')->whereIn('id', $ids)->count());
        $this->assertSame('temporary', Employee::query()->find($ids[1])->employment_type->value);
        Mail::assertSent(mailAccesoApp::class, fn ($mail) => $mail->hasTo(User::query()->where('email', 'ana@empresa.test')->firstOrFail()->email));
    }

    public function test_an_unorganized_employee_cannot_be_activated_and_completing_it_activates_it(): void
    {
        $this->import([['first_name' => 'Ana', 'last_name' => 'López']])->assertCreated();
        app(TenantManager::class)->connect($this->company);
        $ana = Employee::query()->firstOrFail();
        $office = Office::query()->firstOrFail();
        $shiftId = Shift::query()->where('office_id', $office->id)->value('id');
        $areaId = Area::query()->value('id');
        $url = "/api/employees/{$ana->getRouteKey()}";

        $this->as($this->owner)->putJson($url, ['status' => 'active'])
            ->assertUnprocessable()->assertJsonValidationErrors('status');

        $this->as($this->owner)->putJson($url, [
            'office_id' => $office->id,
            'shift_id' => $shiftId,
            'area_id' => $areaId,
            'employment_type' => 'permanent',
        ])->assertOk()->assertJsonPath('status', 'active');
    }

    public function test_organizing_checks_the_plan_before_activating(): void
    {
        $this->import([
            ['first_name' => 'Uno', 'last_name' => 'Más'],
            ['first_name' => 'Dos', 'last_name' => 'Más'],
            ['first_name' => 'Tres', 'last_name' => 'Más'],
        ])->assertCreated();
        app(TenantManager::class)->connect($this->company);
        // Llenan el plan (Básico: 25) mientras los importados esperan
        for ($i = 0; $i < 24; $i++) {
            $this->createEmployee($this->company);
        }
        app(TenantManager::class)->connect($this->company);
        $office = Office::query()->firstOrFail();
        $rows = Employee::query()->needsSetup()->pluck('id')->map(fn (int $id) => [
            'id' => $id, 'office_id' => $office->id, 'shift_id' => Shift::query()->where('office_id', $office->id)->value('id'),
            'area_id' => Area::query()->value('id'), 'employment_type' => 'permanent', 'app_access' => false,
        ])->all();

        $this->as($this->owner)->postJson('/api/employees/organize', ['employees' => $rows])
            ->assertUnprocessable()->assertJsonValidationErrors('employees');
    }

    public function test_the_activity_log_no_longer_stores_the_ip(): void
    {
        $this->import($this->sampleRows());

        app(TenantManager::class)->connect($this->company);
        $log = ActivityLog::query()->latest('id')->firstOrFail();
        $this->assertArrayNotHasKey('ip_address', $log->getAttributes());

        $csv = $this->as($this->owner)->get('/api/activity?format=csv')->streamedContent();
        $this->assertStringNotContainsString('IP', strtok($csv, "\n"));
    }
}
