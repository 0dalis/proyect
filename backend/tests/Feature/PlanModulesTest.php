<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Tenancy\TenantManager;
use Tests\TestCase;

class PlanModulesTest extends TestCase
{
    public function test_route_is_blocked_when_the_plan_lacks_the_module(): void
    {
        $company = $this->createCompany('basico');
        $owner = $this->ownerOf($company);

        $this->as($owner)->getJson('/api/activity')->assertOk();

        $company->plan->update(['modules' => ['reports']]);
        app(TenantManager::class)->forget(); // en HTTP real cada petición carga la empresa de nuevo
        $owner = $owner->fresh();

        $this->as($owner)->getJson('/api/activity')
            ->assertForbidden()
            ->assertJsonPath('code', 'module_not_in_plan');
    }

    public function test_plan_modules_show_up_without_any_owner_switch(): void
    {
        $company = $this->createCompany('basico');
        $owner = $this->ownerOf($company);

        $this->assertNotContains('payroll', $this->as($owner)->getJson('/api/me')->json('company.modules'));

        $company->plan->update(['modules' => [...$company->plan->modules, 'payroll', 'bonuses']]);
        app(TenantManager::class)->forget();
        $owner = $owner->fresh();

        $modules = $this->as($owner)->getJson('/api/me')->assertOk()->json('company.modules');
        $this->assertContains('payroll', $modules);
        $this->assertContains('bonuses', $modules);
        $this->as($owner)->getJson('/api/bonus-rules')->assertOk();
    }

    public function test_seeded_plans_keep_payroll_only_from_plus_up(): void
    {
        $this->assertFalse(Plan::query()->where('slug', 'basico')->first()->hasModule('payroll'));
        $this->assertTrue(Plan::query()->where('slug', 'plus')->first()->hasModule('payroll'));
    }
}
