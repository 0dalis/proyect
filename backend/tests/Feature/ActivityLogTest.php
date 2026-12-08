<?php

namespace Tests\Feature;

use App\Enums\AttendanceChannel;
use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Employee;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ActivityLogTest extends TestCase
{
    private Company $company;

    private User $owner;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany();
        $this->owner = $this->ownerOf($this->company);
        $this->employee = $this->createEmployee($this->company, ['first_name' => 'Lucía', 'last_name' => 'Pérez', 'hired_on' => '2026-01-01']);
    }

    private function logs()
    {
        app(TenantManager::class)->connect($this->company);

        return ActivityLog::query()->latest('id');
    }

    public function test_changes_to_an_employee_are_logged_with_before_and_after_and_hidden_pin(): void
    {
        $this->as($this->owner)->putJson("/api/employees/{$this->employee->getRouteKey()}", [
            'position' => 'Supervisora', 'pin' => '987654',
        ])->assertOk();

        $log = $this->logs()->where('action', 'updated')->firstOrFail();

        $this->assertSame($this->owner->id, $log->user_id);
        $this->assertSame($this->employee->id, $log->employee_id);
        $this->assertSame('Supervisora', $log->changes['position']['new']);
        $this->assertSame('cambiado', $log->changes['pin_hash']['new']);
        $this->assertStringNotContainsString('987654', json_encode($log->changes));
    }

    public function test_justifying_a_late_arrival_is_linked_to_the_employee_and_the_approver(): void
    {
        $this->travelTo(Carbon::parse('2026-09-28 09:25', 'America/Mexico_City'));
        app(TenantManager::class)->connect($this->company);
        $record = $this->registerAttendance($this->employee->refresh(), AttendanceChannel::KioskPin);

        $admin = $this->createUserFor($this->company, $this->createEmployee($this->company), [Role::Admin]);
        $this->as($admin)->patchJson("/api/attendance/{$record->id}/justify", ['is_justified' => true, 'reason' => 'Cita médica'])->assertOk();

        $log = $this->logs()->where('action', 'justified')->firstOrFail();
        $this->assertSame($admin->id, $log->user_id);
        $this->assertSame($this->employee->id, $log->employee_id);
        $this->assertStringContainsString('Lucía Pérez', $log->description);
    }

    public function test_general_actions_like_settings_are_not_linked_to_an_employee(): void
    {
        $this->as($this->owner)->patchJson('/api/company/settings', ['deduct_seventh_day' => true])->assertOk();

        $log = $this->logs()->where('action', 'settings_changed')->firstOrFail();
        $this->assertNull($log->employee_id);
        $this->assertSame($this->owner->name, $log->user_name);
    }

    public function test_reads_like_exports_downloads_and_sessions_are_not_logged(): void
    {
        $user = $this->createUserFor($this->company, $this->employee);

        $this->postJson('/api/app/login', ['email' => $user->email, 'password' => 'password', 'company_code' => $user->company->code, ...$this->appDevice()])->assertOk();
        $this->as($this->owner)->get('/api/reports/attendance?format=csv&from=2026-09-01&to=2026-09-15')->assertOk();
        $this->as($this->owner)->get('/api/activity?format=csv')->assertOk();

        $this->assertSame(0, $this->logs()->whereIn('action', ['login', 'logout', 'device_login', 'exported', 'downloaded'])->count());
        $this->assertFalse($this->logs()->where('subject_type', 'device')->exists());
    }

    public function test_activity_search_is_not_done_in_the_database(): void
    {
        $this->as($this->owner)->putJson("/api/employees/{$this->employee->getRouteKey()}", ['position' => 'Cajera']);

        // El buscador filtra en el navegador la página ya cargada; el servidor ignora "search"
        $this->assertNotEmpty($this->as($this->owner)->getJson('/api/activity?search=no-existe')->json('data'));
    }

    public function test_only_the_owner_sees_the_activity_log_by_default(): void
    {
        $admin = $this->createUserFor($this->company, $this->createEmployee($this->company), [Role::Admin]);
        $manager = $this->createUserFor($this->company, $this->createEmployee($this->company), [Role::Manager]);

        $this->as($this->owner)->getJson('/api/activity')->assertOk()->assertJsonStructure(['data', 'actions']);
        $this->as($admin)->getJson('/api/activity')->assertForbidden();
        $this->as($manager)->getJson('/api/activity')->assertForbidden();

        // El dueño puede otorgarlo a administradores, nunca a gerentes
        $this->as($this->owner)->putJson('/api/roles/admin/permissions', ['permissions' => ['employees.view', 'audit.view']])->assertOk();
        $this->as($admin->refresh())->getJson('/api/activity')->assertOk();
        $this->as($this->owner)->putJson('/api/roles/manager/permissions', ['permissions' => ['audit.view']])->assertUnprocessable();
    }

    public function test_activity_can_be_filtered_between_general_and_employee_actions(): void
    {
        $this->as($this->owner)->patchJson('/api/company/settings', ['deduct_seventh_day' => true]);
        $this->as($this->owner)->putJson("/api/employees/{$this->employee->getRouteKey()}", ['position' => 'Cajera']);

        $general = collect($this->as($this->owner)->getJson('/api/activity?scope=general')->json('data'));
        $employees = collect($this->as($this->owner)->getJson('/api/activity?scope=employees')->json('data'));

        $this->assertTrue($general->every(fn ($log) => $log['employee_id'] === null));
        $this->assertTrue($general->contains('action', 'settings_changed'));
        $this->assertTrue($employees->every(fn ($log) => $log['employee_id'] !== null));
        $this->assertTrue($employees->contains('action', 'updated'));
    }

    public function test_the_employee_history_shows_what_happened_to_them(): void
    {
        $this->as($this->owner)->putJson("/api/employees/{$this->employee->getRouteKey()}", ['position' => 'Cajera']);
        $this->as($this->owner)->patchJson('/api/company/settings', ['deduct_seventh_day' => true]);

        $history = collect($this->as($this->owner)->getJson("/api/employees/{$this->employee->getRouteKey()}/activity")->assertOk()->json('data'));

        $this->assertTrue($history->contains('action', 'updated'));
        $this->assertFalse($history->contains('action', 'settings_changed'));
    }

    public function test_role_changes_are_logged(): void
    {
        $user = $this->createUserFor($this->company, $this->employee);

        $this->as($this->owner)->putJson("/api/users/{$user->id}/roles", ['roles' => ['manager']])->assertOk();

        $roleLog = $this->logs()->where('action', 'role_changed')->firstOrFail();
        $this->assertSame($this->employee->id, $roleLog->employee_id);
        $this->assertContains('manager', $roleLog->changes['roles']['new']);
    }

    public function test_activity_older_than_the_plan_is_archived_to_csv_and_removed(): void
    {
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-12-08 12:00'));
        app(TenantManager::class)->connect($this->company);

        $old = (new ActivityLog(['user_name' => 'Ana', 'action' => 'updated', 'description' => 'Cambio de hace 13 meses']))
            ->forceFill(['created_at' => '2025-11-01 10:00:00']);
        $old->save();
        $recent = (new ActivityLog(['user_name' => 'Ana', 'action' => 'updated', 'description' => 'Cambio reciente']))
            ->forceFill(['created_at' => '2026-10-01 10:00:00']);
        $recent->save();

        $this->artisan('activity:archive')->assertSuccessful();

        app(TenantManager::class)->connect($this->company);
        $this->assertFalse(ActivityLog::query()->whereKey($old->id)->exists());
        $this->assertTrue(ActivityLog::query()->whereKey($recent->id)->exists());

        $csv = Storage::disk('local')->get("activity-archive/{$this->company->id}/2026-12.csv");
        $this->assertStringContainsString('Cambio de hace 13 meses', $csv);
        $this->assertStringNotContainsString('Cambio reciente', $csv);
    }

    public function test_payroll_exports_are_logged_because_they_carry_salaries(): void
    {
        $company = $this->createCompany('plus', ['payroll_enabled' => true]);
        $owner = $this->ownerOf($company);

        $this->as($owner)->get('/api/payroll?format=csv&from=2026-09-01&to=2026-09-15')->assertOk();

        app(TenantManager::class)->connect($company);
        $log = ActivityLog::query()->where('action', 'exported')->firstOrFail();
        $this->assertSame($owner->id, $log->user_id);
        $this->assertStringContainsString('pre-nómina del 01/09/2026 al 15/09/2026', $log->description);
    }
}
