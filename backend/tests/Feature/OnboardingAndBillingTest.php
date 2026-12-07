<?php

namespace Tests\Feature;

use App\Enums\CompanyStatus;
use App\Enums\Role;
use App\Filament\Resources\Coupons\Pages\CreateCoupon;
use App\Models\Company;
use App\Models\Coupon;
use App\Models\Plan;
use App\Models\SuperAdmin;
use App\Models\User;
use App\Mail\billing\mailPagoFallido;
use App\Mail\billing\mailPagoRecibido;
use App\Mail\billing\mailPlanBajado;
use App\Mail\billing\mailPlanIniciado;
use App\Mail\billing\mailPlanPorTerminar;
use App\Mail\billing\mailRenovacionCancelada;
use App\Tenancy\TenantManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Cashier\Events\WebhookReceived;
use Livewire\Livewire;
use Tests\TestCase;

class OnboardingAndBillingTest extends TestCase
{
    /**
     * Empresa recién confirmada: el dueño está en el modal de bienvenida.
     */
    private function onboardingCompany(string $email = 'sol@pan.test'): Company
    {
        $company = Company::query()->create([
            'name' => 'Panadería Sol',
            'slug' => 'panaderia-sol-'.Str::random(4),
            'plan_id' => Plan::free()->id,
            'status' => CompanyStatus::Pending,
        ]);
        $owner = User::query()->create([
            'company_id' => $company->id, 'name' => 'Sol', 'email' => $email,
            'password' => 'password', 'is_owner' => true,
        ]);
        $owner->markEmailAsVerified();
        $this->prepareOwner($company->refresh());

        return $company->refresh();
    }

    private function accept(User $owner): void
    {
        $this->as($owner)->postJson('/api/onboarding/accept', [
            'authorize_use' => true, 'accept_privacy' => true, 'accept_terms' => true,
        ])->assertOk();
    }

    public function test_owner_in_onboarding_only_reaches_the_welcome_modal(): void
    {
        $owner = $this->ownerOf($this->onboardingCompany());

        $this->as($owner)->getJson('/api/me')->assertOk()->assertJsonPath('company.onboarding', true);
        $this->as($owner)->getJson('/api/onboarding')->assertOk()
            ->assertJsonCount(4, 'plans')
            ->assertJsonPath('billing_mode', 'demo')
            ->assertJsonPath('accepted', false);

        $this->as($owner)->getJson('/api/dashboard')->assertForbidden()->assertJsonPath('code', 'onboarding_required');
        $this->as($owner)->getJson('/api/employees')->assertForbidden()->assertJsonPath('code', 'onboarding_required');
    }

    public function test_plan_cannot_be_chosen_before_accepting_the_terms(): void
    {
        $owner = $this->ownerOf($this->onboardingCompany());

        $this->as($owner)->postJson('/api/onboarding/accept', ['authorize_use' => true])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['accept_privacy', 'accept_terms']);

        $this->as($owner)->postJson('/api/onboarding/subscribe', ['plan' => 'plus', 'interval' => 'month'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('accept_terms');
    }

    public function test_free_plan_starts_active_without_trial_or_payroll(): void
    {
        Mail::fake();
        $company = $this->onboardingCompany();
        $owner = $this->ownerOf($company);
        $this->accept($owner);

        $this->as($owner)->postJson('/api/onboarding/subscribe', ['plan' => 'free', 'interval' => 'month'])
            ->assertOk()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('trial_ends_at', null)
            ->assertJsonPath('user.company.onboarding', false)
            ->assertJsonPath('user.company.plan_modules', fn (array $modules) => ! in_array('payroll', $modules, true));

        $company->refresh();
        $this->assertSame(CompanyStatus::Active, $company->status);
        $this->assertNull($company->trial_ends_at);
        $this->assertNotNull($company->database);
        Mail::assertSent(mailPlanIniciado::class, fn ($mail) => $mail->hasTo($owner->email));

        $this->as($owner)->getJson('/api/dashboard')->assertOk();
        $this->as($owner)->getJson('/api/payroll?from=2026-09-01&to=2026-09-15')
            ->assertForbidden()
            ->assertJsonPath('code', 'module_not_in_plan');
    }

    public function test_paid_plan_starts_the_trial_and_charges_one_day_before_it_ends(): void
    {
        // Reloj fijo: en un equipo lento pasan varios segundos entre crear y comparar
        $this->freezeTime();
        Mail::fake();
        $company = $this->onboardingCompany();
        $owner = $this->ownerOf($company);
        $this->accept($owner);

        $response = $this->as($owner)->postJson('/api/onboarding/subscribe', ['plan' => 'plus', 'interval' => 'year'])
            ->assertOk()
            ->assertJsonPath('status', 'trial')
            ->assertJsonPath('interval', 'year')
            ->assertJsonPath('plan.yearly_price', 699 * 11);

        $trialEnds = $company->refresh()->trial_ends_at;
        $this->assertSame(CompanyStatus::Trial, $company->status);
        $this->assertSame('year', $company->billing_interval);
        $this->assertSame('asist_test_pool_plus', $company->database);
        $this->assertEqualsWithDelta(now()->addDays(14)->timestamp, $trialEnds->timestamp, 5);
        $this->assertSame(
            $trialEnds->copy()->subDay()->toDateString(),
            Carbon::parse($response->json('charge_on'))->toDateString(),
        );
    }

    public function test_owner_checks_a_coupon_and_uses_it_on_a_paid_plan(): void
    {
        Mail::fake();
        Coupon::query()->create([
            'code' => 'buenfin30', 'name' => 'Buen Fin', 'discount_type' => Coupon::PERCENT, 'value' => 30,
            'duration' => Coupon::REPEATING, 'duration_in_months' => 3, 'max_redemptions' => 1,
            'plan_ids' => [Plan::query()->where('slug', 'plus')->value('id')],
        ]);
        $owner = $this->ownerOf($this->onboardingCompany());

        // Antes de aceptar los términos no se valida nada
        $this->as($owner)->postJson('/api/onboarding/coupon', ['code' => 'BUENFIN30'])->assertUnprocessable()->assertJsonValidationErrors('accept_terms');
        $this->accept($owner);

        // Sin importar mayúsculas: dice el descuento y a qué planes aplica
        $this->as($owner)->postJson('/api/onboarding/coupon', ['code' => ' buenFin30 '])->assertOk()
            ->assertJsonPath('code', 'BUENFIN30')
            ->assertJsonPath('description', '30% de descuento durante 3 meses')
            ->assertJsonPath('plans', ['plus']);
        $this->as($owner)->postJson('/api/onboarding/coupon', ['code' => 'NOEXISTE'])->assertUnprocessable()->assertJsonValidationErrors('coupon');

        // Solo en los planes que tiene marcados
        $this->as($owner)->postJson('/api/onboarding/subscribe', ['plan' => 'basico', 'interval' => 'month', 'coupon' => 'BUENFIN30'])
            ->assertUnprocessable()->assertJsonPath('errors.coupon.0', 'Este cupón no aplica al plan Básico.');

        $this->as($owner)->postJson('/api/onboarding/subscribe', ['plan' => 'plus', 'interval' => 'month', 'coupon' => 'BUENFIN30'])->assertOk();
        $this->assertSame(1, Coupon::findByCode('BUENFIN30')->times_redeemed);

        // Llegó a su máximo de usos
        $other = $this->ownerOf($this->onboardingCompany('luna@pan.test'));
        $this->accept($other);
        $this->as($other)->postJson('/api/onboarding/coupon', ['code' => 'BUENFIN30'])
            ->assertUnprocessable()->assertJsonPath('errors.coupon.0', 'Este cupón ya se usó el máximo de veces.');
    }

    public function test_expired_or_inactive_coupons_are_rejected(): void
    {
        $owner = $this->ownerOf($this->onboardingCompany());
        $this->accept($owner);
        Coupon::query()->create(['code' => 'VIEJO', 'name' => 'Viejo', 'discount_type' => Coupon::AMOUNT, 'value' => 100, 'duration' => Coupon::ONCE, 'expires_at' => now()->subDay()]);
        Coupon::query()->create(['code' => 'PAUSADO', 'name' => 'Pausado', 'discount_type' => Coupon::AMOUNT, 'value' => 100, 'duration' => Coupon::ONCE, 'is_active' => false]);

        $this->as($owner)->postJson('/api/onboarding/coupon', ['code' => 'viejo'])->assertUnprocessable()->assertJsonPath('errors.coupon.0', 'Este cupón ya venció.');
        $this->as($owner)->postJson('/api/onboarding/coupon', ['code' => 'pausado'])->assertUnprocessable()->assertJsonPath('errors.coupon.0', 'Este cupón ya no está activo.');
    }

    public function test_super_admin_creates_a_coupon(): void
    {
        $this->actingAs(SuperAdmin::query()->firstOrFail(), 'super_admin');

        Livewire::test(CreateCoupon::class)
            ->fillForm([
                'code' => 'bienvenida', 'name' => 'Bienvenida', 'discount_type' => Coupon::AMOUNT, 'value' => 200,
                'duration' => Coupon::ONCE, 'is_active' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $coupon = Coupon::findByCode('BIENVENIDA');
        $this->assertSame('$200.00 de descuento en tu primer cobro', $coupon->describe());
        // Modo demo (sin Stripe en las pruebas): queda solo local
        $this->assertNull($coupon->stripe_promotion_code_id);
    }

    public function test_the_app_cannot_be_used_while_onboarding(): void
    {
        $owner = $this->ownerOf($this->onboardingCompany());

        $this->postJson('/api/app/login', ['email' => $owner->email, 'password' => 'password', 'company_code' => $owner->company->code, ...$this->appDevice()])
            ->assertForbidden()
            ->assertJsonPath('code', 'onboarding_required');
    }

    public function test_failed_payment_marks_past_due_and_notifies_the_owner(): void
    {
        Mail::fake();
        $company = $this->createCompany('plus');
        $company->forceFill(['stripe_id' => 'cus_123'])->save();

        $this->stripe('invoice.payment_failed', 'cus_123');
        $this->stripe('invoice.payment_failed', 'cus_123');

        $company->refresh();
        $this->assertSame(CompanyStatus::PastDue, $company->status);
        $this->assertNotNull($company->past_due_since);
        // Stripe reintenta; el aviso sale una sola vez
        $this->assertCount(1, Mail::sent(mailPagoFallido::class, fn ($mail) => $mail->hasTo($this->ownerOf($company)->email)));

        $this->stripe('invoice.paid', 'cus_123', amountPaid: 129900);
        $this->assertSame(CompanyStatus::Active, $company->refresh()->status);
        $this->assertNull($company->past_due_since);
        Mail::assertSent(mailPagoRecibido::class, fn ($mail) => $mail->hasTo($this->ownerOf($company)->email)
            && str_contains($mail->object->amount, '1,299.00'));
    }

    public function test_three_days_without_payment_downgrades_to_free(): void
    {
        Mail::fake();
        $company = $this->createCompany('plus', ['payroll_enabled' => true]);
        $company->forceFill(['stripe_id' => 'cus_456'])->save();
        $this->stripe('invoice.payment_failed', 'cus_456');

        $this->travel(2)->days();
        $this->artisan('billing:downgrade-overdue')->assertSuccessful();
        $this->assertSame('plus', $company->refresh()->plan->slug);

        $this->travel(1)->days();
        $this->travel(1)->minutes();
        $this->artisan('billing:downgrade-overdue')->assertSuccessful();

        $company->refresh();
        $this->assertSame('free', $company->plan->slug);
        $this->assertSame(CompanyStatus::Active, $company->status);
        $this->assertFalse($company->moduleAvailable('payroll'));
        // Los datos se quedan en su base
        $this->assertSame('asist_test_pool_plus', $company->database);
        Mail::assertSent(mailPlanBajado::class, fn ($mail) => $mail->hasTo($this->ownerOf($company)->email));
    }

    public function test_employees_over_the_free_limit_are_listed_but_locked(): void
    {
        $company = $this->createCompany('basico');
        $employees = collect(range(1, 7))->map(fn () => $this->createEmployee($company));
        $lockedEmployee = $employees->last();
        $lockedUser = $this->createUserFor($company, $lockedEmployee);
        $freeUser = $this->createUserFor($company, $employees->first());

        $company->update(['plan_id' => Plan::free()->id]);
        $company->refresh();
        $owner = $this->ownerOf($company);

        app(TenantManager::class)->connect($company);
        $this->assertCount(2, $this->planSeatsLockedEmployeeIds($company));

        $list = collect($this->as($owner)->getJson('/api/employees?per_page=50')->assertOk()->json('data'));
        $this->assertCount(7, $list);
        $this->assertSame(2, $list->where('locked_by_plan', true)->count());

        $this->as($owner)->getJson("/api/employees/{$lockedEmployee->getRouteKey()}")->assertOk()->assertJsonPath('locked_by_plan', true);
        $this->as($owner)->putJson("/api/employees/{$lockedEmployee->getRouteKey()}", ['first_name' => 'Nuevo'])
            ->assertForbidden()
            ->assertJsonPath('code', 'employee_locked');
        $this->as($owner)->postJson('/api/attendance/manual', [
            'employee_id' => $lockedEmployee->id, 'type' => 'check_in', 'recorded_at' => now()->toDateTimeString(), 'reason' => 'Olvidó checar',
        ])->assertForbidden();

        // Ni entra ni checa en el kiosko
        $this->fromPanel()->postJson('/api/app/login', ['email' => $lockedUser->email, 'password' => 'password', 'company_code' => $company->code, ...$this->appDevice()])
            ->assertForbidden()
            ->assertJsonPath('code', 'employee_locked');
        $this->fromPanel()->postJson('/api/app/login', ['email' => $freeUser->email, 'password' => 'password', 'company_code' => $company->code, ...$this->appDevice()])
            ->assertOk();

        $token = $this->as($owner)->postJson('/api/kiosks', ['name' => 'Entrada', 'office_id' => $lockedEmployee->office_id])
            ->assertCreated()->json('token');
        $this->withHeader('X-Kiosk-Token', $token)
            ->postJson('/api/kiosk/punch', ['method' => 'pin', 'employee_number' => $lockedEmployee->employee_number, 'pin' => '123456'])
            ->assertUnprocessable();

        // Al pagar un plan mayor, se desbloquean
        $company->update(['plan_id' => Plan::query()->where('slug', 'plus')->value('id')]);
        $this->as($owner->fresh())->putJson("/api/employees/{$lockedEmployee->getRouteKey()}", ['first_name' => 'Nuevo'])->assertOk();
    }

    public function test_owner_can_upgrade_from_free(): void
    {
        Mail::fake();
        $company = $this->createCompany('free');
        $company->update(['status' => CompanyStatus::Active]);
        $owner = $this->ownerOf($company);

        $this->as($owner)->postJson('/api/company/billing/subscribe', ['plan' => 'free', 'interval' => 'month'])
            ->assertUnprocessable();

        $this->as($owner)->postJson('/api/company/billing/subscribe', ['plan' => 'plus', 'interval' => 'month'])
            ->assertOk()
            ->assertJsonPath('status', 'active')
            ->assertJsonPath('trial_ends_at', null);

        $this->assertSame('plus', $company->refresh()->plan->slug);
    }

    public function test_only_the_owner_changes_the_plan(): void
    {
        $company = $this->createCompany('basico');
        $admin = $this->createUserFor($company, $this->createEmployee($company), [Role::Admin, Role::Employee]);

        $this->as($admin)->postJson('/api/company/billing/subscribe', ['plan' => 'plus', 'interval' => 'month'])->assertForbidden();
        $this->as($admin)->postJson('/api/company/deletion', [])->assertForbidden();
    }

    public function test_trial_shows_the_first_charge_and_canceling_keeps_the_trial_until_it_ends(): void
    {
        $this->freezeTime();
        Mail::fake();
        $company = $this->onboardingCompany();
        $owner = $this->ownerOf($company);
        $this->accept($owner);
        $this->as($owner)->postJson('/api/onboarding/subscribe', ['plan' => 'plus', 'interval' => 'month'])->assertOk();

        $company->refresh();
        $firstCharge = $company->trial_ends_at->copy()->subDay();
        $this->assertSame($firstCharge->toDateString(), $company->renews_at->toDateString());
        $this->as($owner)->getJson('/api/company/subscription')
            ->assertJsonPath('first_charge_on', $firstCharge->toJSON())
            ->assertJsonPath('plan_ends_at', null);

        // RH ve la suscripción, pero solo el dueño cancela
        $admin = $this->createUserFor($company, $this->createEmployee($company), [Role::Admin, Role::Employee]);
        $this->as($admin)->postJson('/api/company/billing/cancel', [])->assertForbidden();

        $this->as($owner)->postJson('/api/company/billing/cancel', ['reason' => 'nope'])->assertJsonValidationErrors('reason');
        $this->as($owner)->postJson('/api/company/billing/cancel', ['reason' => 'price', 'comment' => 'Muy caro para 8 personas'])->assertOk();

        $company->refresh();
        $this->assertTrue($company->plan_ends_at->equalTo($company->trial_ends_at)); // usa la prueba completa
        $this->assertNull($company->renews_at);
        $this->assertSame('price', $company->cancel_reason);
        Mail::assertSent(mailRenovacionCancelada::class, fn ($mail) => $mail->hasTo($owner->email));
        $this->as($owner)->postJson('/api/company/billing/cancel', [])->assertUnprocessable(); // ya estaba cancelada

        // Con la renovación cancelada ya no se anuncia el primer cobro
        $this->travelTo($company->trial_ends_at->copy()->subDays(3)->addMinute());
        $this->artisan('billing:trial-reminders')->assertSuccessful();
        Mail::assertNotSent(\App\Mail\notificacion\mailFinPrueba::class);

        // 3 días antes, un solo recordatorio
        $this->artisan('billing:end-canceled-plans')->assertSuccessful();
        $this->artisan('billing:end-canceled-plans')->assertSuccessful();
        $this->assertCount(1, Mail::sent(mailPlanPorTerminar::class));
        $this->assertSame('plus', $company->refresh()->plan->slug);

        // Al terminar pasa a Free con el aviso de "terminó el plan que cancelaste"
        $this->travelTo($company->plan_ends_at->copy()->addMinute());
        $this->artisan('billing:end-canceled-plans')->assertSuccessful();
        $company->refresh();
        $this->assertSame('free', $company->plan->slug);
        $this->assertSame(CompanyStatus::Active, $company->status);
        $this->assertNull($company->plan_ends_at);
        Mail::assertSent(mailPlanBajado::class, fn ($mail) => $mail->object->canceled === true);
    }

    public function test_owner_resumes_a_canceled_renewal_and_stripe_sets_the_next_charge(): void
    {
        Mail::fake();
        $company = $this->createCompany('plus');
        $company->forceFill(['status' => CompanyStatus::Active, 'billing_interval' => 'month', 'stripe_id' => 'cus_789'])->save();
        $owner = $this->ownerOf($company);

        // Stripe avisa la fecha del próximo cobro (API nuevo: por partida)
        $periodEnd = now()->addMonth()->startOfMinute();
        event(new WebhookReceived(['type' => 'customer.subscription.updated', 'data' => ['object' => [
            'customer' => 'cus_789', 'status' => 'active', 'cancel_at_period_end' => false,
            'items' => ['data' => [['current_period_end' => $periodEnd->timestamp]]],
        ]]]));
        $this->assertTrue($company->refresh()->renews_at->equalTo($periodEnd));
        $this->as($owner)->getJson('/api/me')->assertJsonPath('company.renews_at', $periodEnd->toJSON());

        $this->as($owner)->postJson('/api/company/billing/cancel', [])->assertOk();
        $this->assertTrue($company->refresh()->plan_ends_at->equalTo($periodEnd));

        $this->as($owner)->postJson('/api/company/billing/resume')->assertOk();
        $company->refresh();
        $this->assertNull($company->plan_ends_at);
        $this->assertNotNull($company->renews_at);

        // Con el pago vencido no se cancela: se muestra cuándo pasa a Free
        $company->forceFill(['status' => CompanyStatus::PastDue, 'past_due_since' => $since = now()->startOfSecond()])->save();
        $owner->refresh();
        $this->as($owner)->postJson('/api/company/billing/cancel', [])->assertUnprocessable();
        $this->as($owner)->getJson('/api/company/subscription')
            ->assertJsonPath('downgrade_on', $since->copy()->addDays(mailPagoFallido::GRACE_DAYS)->toJSON());
    }

    private function stripe(string $type, string $customer, int $amountPaid = 0): void
    {
        event(new WebhookReceived([
            'type' => $type,
            'data' => ['object' => ['customer' => $customer, 'amount_paid' => $amountPaid]],
        ]));
    }
}
