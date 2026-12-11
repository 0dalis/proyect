<?php

namespace Tests\Feature;

use App\Enums\CompanyStatus;
use App\Models\Area;
use App\Models\Company;
use App\Models\Office;
use App\Models\Shift;
use App\Models\User;
use App\Mail\auth\mailVerificarCorreo;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    private function register(string $email = 'dueno@empresa.test'): void
    {
        $this->postJson('/api/auth/register', [
            'company_name' => 'Mi Empresa',
            'name' => 'Laura Dueña',
            'email' => $email,
            'password' => 'Secreto#123',
            'password_confirmation' => 'Secreto#123',
            'accept_terms' => true,
        ])->assertCreated();
    }

    private function verificationUrlFor(User $user): string
    {
        return URL::temporarySignedRoute('web.publico.verification.verify', now()->addHour(), [
            'id' => $user->id,
            'hash' => sha1($user->email),
        ], absolute: false);
    }

    public function test_registration_requires_a_strong_password(): void
    {
        $data = ['company_name' => 'Mi Empresa', 'name' => 'Laura Dueña', 'email' => 'dueno@empresa.test', 'accept_terms' => true];

        foreach (['secreto123' => 'mayúsculas y minúsculas', 'Secreto123' => 'símbolo', 'Secreto#abc' => 'número', 'Se#1' => 'al menos 8', 'Aa#1'.str_repeat('x', 61) => 'más de 64'] as $password => $error) {
            $this->postJson('/api/auth/register', $data + ['password' => $password, 'password_confirmation' => $password])
                ->assertUnprocessable()
                ->assertJsonPath('errors.password', fn (array $messages) => str_contains(implode(' ', $messages), $error));
        }
        $this->assertDatabaseMissing('users', ['email' => 'dueno@empresa.test'], 'central');
    }

    public function test_registration_leaves_company_pending_and_sends_verification_email(): void
    {
        Mail::fake();

        $this->register();

        $owner = User::query()->where('email', 'dueno@empresa.test')->firstOrFail();

        $this->assertTrue($owner->is_owner);
        $this->assertNull($owner->email_verified_at);
        $this->assertSame(CompanyStatus::Pending, $owner->company->status);
        $this->assertSame('free', $owner->company->plan->slug);
        $this->assertNull($owner->company->database);
        Mail::assertSent(mailVerificarCorreo::class, fn ($mail) => $mail->hasTo($owner->email));
    }

    public function test_owner_cannot_log_in_until_email_is_verified(): void
    {
        Mail::fake();
        $this->register();

        $this->fromPanel()->postJson('/api/auth/login', ['email' => 'dueno@empresa.test', 'password' => 'Secreto#123', 'client' => 'web'])
            ->assertForbidden()
            ->assertJsonPath('code', 'email_not_verified');
    }

    public function test_verification_then_onboarding_starts_the_trial_and_provisions_the_company(): void
    {
        Mail::fake();
        $this->register();
        $owner = User::query()->where('email', 'dueno@empresa.test')->firstOrFail();

        $this->postJson($this->verificationUrlFor($owner))
            ->assertOk()
            ->assertJsonPath('status', 'verified');

        $company = $owner->company->refresh();
        $this->assertSame(CompanyStatus::Onboarding, $company->status);
        $this->assertNull($company->database);
        setPermissionsTeamId($company->id);
        $this->assertTrue($owner->refresh()->hasRole('owner'));

        $this->fromPanel()->postJson('/api/auth/login', ['email' => 'dueno@empresa.test', 'password' => 'Secreto#123', 'client' => 'web'])
            ->assertOk()
            ->assertJsonPath('user.role', 'owner')
            ->assertJsonPath('user.company.onboarding', true)
            ->assertJsonMissingPath('token');

        $this->as($owner)->postJson('/api/onboarding/accept', ['authorize_use' => true, 'accept_privacy' => true, 'accept_terms' => true])->assertOk();
        $this->as($owner)->postJson('/api/onboarding/subscribe', ['plan' => 'basico', 'interval' => 'month'])
            ->assertOk()
            ->assertJsonPath('status', 'trial');

        $company->refresh();
        $this->assertSame(CompanyStatus::Trial, $company->status);
        $this->assertSame('basico', $company->plan->slug);
        $this->assertTrue($company->trial_ends_at->isAfter(now()->addDays(13)));
        $this->assertSame('asist_test_pool_basic', $company->database);

        app(TenantManager::class)->connect($company);
        $this->assertSame(1, Office::query()->where('is_default', true)->count());
        $this->assertSame(1, Shift::query()->where('is_default', true)->count());
        $this->assertNotNull($owner->refresh()->terms_accepted_at);
    }

    public function test_tampered_verification_link_is_rejected(): void
    {
        Mail::fake();
        $this->register();
        $owner = User::query()->where('email', 'dueno@empresa.test')->firstOrFail();

        $this->getJson($this->verificationUrlFor($owner).'x')->assertOk()->assertJsonPath('status', 'invalid');
        $this->postJson($this->verificationUrlFor($owner).'x')->assertForbidden()->assertJsonPath('status', 'invalid');
        $this->assertSame(CompanyStatus::Pending, $owner->company->refresh()->status);
    }

    public function test_each_plan_uses_its_own_database_tier(): void
    {
        $basic = $this->createCompany('basico');
        $free = $this->createCompany('free');
        $plus = $this->createCompany('plus');
        $premium = $this->createCompany('premium');

        $this->assertSame('asist_test_pool_basic', $basic->database);
        $this->assertSame('asist_test_pool_basic', $free->database);
        $this->assertSame('asist_test_pool_plus', $plus->database);
        $this->assertSame("asist_test_tenant_{$premium->id}", $premium->database);
    }

    public function test_companies_sharing_a_database_cannot_see_each_other(): void
    {
        $companyA = $this->createCompany('basico');
        $companyB = $this->createCompany('basico');
        $employeeA = $this->createEmployee($companyA, ['first_name' => 'Solo De A']);
        $this->createEmployee($companyB, ['first_name' => 'Solo De B']);

        $ownerB = $this->ownerOf($companyB);

        $this->as($ownerB)->getJson('/api/employees')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.first_name', 'Solo De B');

        $this->as($ownerB)->getJson("/api/employees/{$employeeA->getRouteKey()}")->assertNotFound();
        $this->as($ownerB)->putJson("/api/employees/{$employeeA->getRouteKey()}", ['first_name' => 'Hackeado'])->assertNotFound();
    }

    /**
     * El panel guarda lo que devuelve /me como el usuario actual: debe tener
     * la misma forma que "user" en el login (sin envoltura "data").
     */
    public function test_me_returns_the_same_shape_as_login(): void
    {
        $company = $this->createCompany();
        $owner = $this->ownerOf($company);

        $login = $this->fromPanel()->postJson('/api/auth/login', ['email' => $owner->email, 'password' => 'password', 'client' => 'web'])
            ->assertOk()
            ->json('user');

        $this->as($owner)->getJson('/api/me')
            ->assertOk()
            ->assertJsonMissingPath('data')
            ->assertJsonPath('role', 'owner')
            ->assertJsonPath('company.id', $company->id)
            ->assertJsonStructure(array_keys($login));
    }

    public function test_suspended_company_cannot_use_the_api(): void
    {
        $company = $this->createCompany();
        $company->update(['status' => CompanyStatus::Suspended]);

        $this->as($this->ownerOf($company))->getJson('/api/me')
            ->assertForbidden()
            ->assertJsonPath('code', 'company_inactive');
    }

    public function test_plan_employee_limit_is_enforced(): void
    {
        $company = $this->createCompany('free');
        foreach (range(1, 5) as $i) {
            $this->createEmployee($company);
        }

        app(TenantManager::class)->connect($company);
        $payload = [
            'first_name' => 'Uno', 'last_name' => 'Más', 'pin' => '123456',
            'office_id' => Office::query()->value('id'), 'shift_id' => Shift::query()->value('id'),
            'area_id' => Area::query()->value('id'),
            'employment_type' => 'permanent', 'work_mode' => 'onsite',
        ];

        // Le dice a qué plan subir
        $this->as($this->ownerOf($company))->postJson('/api/employees', $payload)
            ->assertUnprocessable()
            ->assertJsonPath('errors.employee.0', 'Llegaste al límite de 5 empleados de tu plan Free. Cambia al plan Básico (hasta 25 empleados) desde Suscripción.');

        // Plan a la medida: el Super Admin le sube el límite
        Company::query()->whereKey($company->id)->update(['custom_employee_limit' => 6]);

        $this->as($this->ownerOf($company))->postJson('/api/employees', $payload)->assertCreated();
    }

    public function test_reactivating_a_terminated_employee_needs_a_free_seat(): void
    {
        $company = $this->createCompany('free');
        $employees = collect(range(1, 5))->map(fn () => $this->createEmployee($company));
        $owner = $this->ownerOf($company);
        app(TenantManager::class)->connect($company);
        $first = $employees->first();

        // La baja libera su lugar y otro lo ocupa: el plan queda lleno
        $this->as($owner)->putJson("/api/employees/{$first->public_id}", ['status' => 'terminated'])->assertOk();
        $this->assertNotNull($first->fresh()->terminated_on);
        $this->createEmployee($company);

        $this->as($owner)->putJson("/api/employees/{$first->public_id}", ['status' => 'active'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.status.0', $company->limitReachedMessage('employees'));

        // Con un lugar libre sí vuelve, y sin fecha de baja
        $this->as($owner)->putJson("/api/employees/{$employees->last()->public_id}", ['status' => 'inactive'])->assertOk();
        $this->as($owner)->putJson("/api/employees/{$first->public_id}", ['status' => 'active'])->assertOk();
        $this->assertNull($first->fresh()->terminated_on);
    }

    public function test_above_the_biggest_plan_the_owner_is_invited_to_a_custom_plan(): void
    {
        $company = $this->createCompany('premium');

        $this->assertSame('Llegaste al límite de 150 empleados de tu plan Premium. ¿Necesitas más? Contáctanos y armamos un plan a la medida.', $company->limitReachedMessage('employees'));
        // El límite propio nunca baja lo que el plan incluye
        $company->update(['custom_employee_limit' => 3]);
        $this->assertSame(150, $company->employeeLimit());
    }

    public function test_paid_plans_have_unlimited_offices_and_free_has_one(): void
    {
        $free = $this->createCompany('free');
        app(TenantManager::class)->connect($free);

        $this->assertSame(1, $free->officeLimit());
        $this->assertTrue($free->officeLimitReached(1));
        $this->assertSame('Llegaste al límite de 1 oficina de tu plan Free. Cambia al plan Básico (oficinas ilimitadas) desde Suscripción.', $free->limitReachedMessage('offices'));
        $this->as($this->ownerOf($free))->postJson('/api/offices', ['name' => 'Sucursal 2', 'geofence_radius' => 50])
            ->assertUnprocessable()->assertJsonValidationErrors('office');

        $basico = $this->createCompany('basico');
        $this->assertNull($basico->officeLimit());
        $this->assertFalse($basico->officeLimitReached(500));
        $this->assertSame('', $basico->upgradeHint('offices'));
    }

    public function test_honeypot_fakes_success_without_creating_anything(): void
    {
        Mail::fake();

        $this->postJson('/api/auth/register', [
            'company_name' => 'Bot SA',
            'email' => 'bot@spam.test',
            'website' => 'https://spam.test',
        ])->assertCreated()->assertJsonStructure(['message']);

        $this->assertFalse(User::query()->where('email', 'bot@spam.test')->exists());
        $this->assertFalse(Company::query()->where('name', 'Bot SA')->exists());
        Mail::assertNothingSent();
    }
}
