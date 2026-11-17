<?php

namespace App\Http\Controllers;

use App\Enums\CompanyStatus;
use App\Http\Resources\CurrentUserResource;
use App\Mail\billing\mailPlanIniciado;
use App\Models\Plan;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

// Modal de bienvenida del dueño (onboarding) y cambio de plan posterior: términos, plan y tarjeta
class planSelectionController extends Controller{
    use functions;

    public function show(Request $request){
        $company = $request->user()->company;
        $mode = $this->billingIsDemo() ? 'demo' : 'stripe';

        return response()->json([
            'company_name' => $company->name,
            'accepted' => $company->onboarding_accepted_at !== null,
            'legal_version' => config('legal.version'),
            'billing_mode' => $mode,
            'stripe_key' => $mode === 'stripe' ? config('cashier.key') : null,
            'current_plan' => $company->plan->slug,
            'plans' => Plan::query()->where('is_active', true)->where('is_public', true)->orderBy('sort_order')
                ->get()->map(fn (Plan $plan) => $plan->toPublicArray()),
        ]);
    }

    // Primer paso del modal: autoriza el uso y acepta aviso de privacidad y términos
    public function accept(Request $request){
        $request->validate([
            'authorize_use' => ['accepted'],
            'accept_privacy' => ['accepted'],
            'accept_terms' => ['accepted'],
        ], [
            '*.accepted' => 'Debes aceptar para continuar.',
        ]);

        $user = $request->user();
        $user->company->forceFill(['onboarding_accepted_at' => now()])->save();
        $user->forceFill(['terms_accepted_at' => now(), 'terms_version' => config('legal.version')])->save();

        return response()->json(['accepted' => true]);
    }

    // Stripe.js necesita este secreto para guardar la tarjeta sin que pase por nuestro servidor
    public function setupIntent(Request $request){
        $this->ensureAccepted($request);

        return response()->json(['client_secret' => $this->billingSetupIntent($request->user()->company)]);
    }

    /*
     * En el modal de bienvenida (empresa sin base): Free queda activa sin prueba; los de pago inician
     * la prueba y el primer cobro es un día antes de que termine. Después se cobra de inmediato.
     */
    public function subscribe(Request $request){
        $this->ensureAccepted($request);

        $data = $request->validate([
            'plan' => ['required', 'string', Rule::exists('plans', 'slug')->where('is_active', true)->where('is_public', true)],
            'interval' => ['required', 'in:month,year'],
            'payment_method' => ['nullable', 'string', 'max:255'],
        ]);

        $user = $request->user();
        $company = $user->company;
        $plan = Plan::query()->where('slug', $data['plan'])->firstOrFail();
        $interval = $data['interval'];

        if ($company->status !== CompanyStatus::Onboarding && $company->plan_id === $plan->id) {
            throw ValidationException::withMessages(['plan' => 'Ya tienes este plan.']);
        }

        $tenants = app(TenantManager::class);
        $firstTime = $company->status === CompanyStatus::Onboarding;
        $trialDays = $firstTime && ! $plan->isFree() ? $plan->effectiveTrialDays() : 0;
        $trialEndsAt = $trialDays > 0 ? now()->addDays($trialDays) : null;
        $chargeOn = $trialEndsAt?->copy()->subDay();

        if (! $plan->isFree()) {
            // Si Stripe rechaza la tarjeta, no se crea nada
            $this->billingSubscribe($company, $plan, $interval, $data['payment_method'] ?? null, $chargeOn);
        } elseif (! $firstTime) {
            $this->billingCancelNow($company);
        }

        DB::connection('central')->beginTransaction();
        try {
            $company->forceFill([
                'plan_id' => $plan->id,
                'billing_interval' => $plan->isFree() ? null : $interval,
                'past_due_since' => null,
                // Free no incluye pre-nómina ni bonos
                'payroll_enabled' => $plan->includes_payroll && $company->payroll_enabled,
                'bonuses_enabled' => $plan->includes_payroll && $company->bonuses_enabled,
            ])->save();
            DB::connection('central')->commit();
        } catch (\Throwable $th) {
            DB::connection('central')->rollBack();
            throw $th;
        }
        $company->setRelation('plan', $plan);

        $status = $trialEndsAt ? CompanyStatus::Trial : CompanyStatus::Active;

        if ($firstTime) {
            $this->activateCompany($company, $status, $trialEndsAt);
        } else {
            $company->forceFill(['status' => $status, 'trial_ends_at' => null])->save();
            $tenants->run($company, fn () => $this->logActivity(
                'plan_changed',
                description: "Cambió al plan {$plan->name}".($plan->isFree() ? '' : ($interval === 'year' ? ' (anual)' : ' (mensual)')),
            ));
        }

        // Subió a Premium desde un pool: la base dedicada llega en la próxima ventana programada, no ahora
        $dedicatedOn = $tenants->pendingDedicatedMove($company) ? $tenants->nextMoveWindow() : null;

        if ($owner = $company->owner) {
            Mail::to($owner->email)->send(new mailPlanIniciado((object) [
                'plan' => $plan,
                'interval' => $interval,
                'trialEndsAt' => $trialEndsAt,
                'chargeOn' => $chargeOn,
                'dedicatedDatabaseOn' => $dedicatedOn,
                'user' => $owner,
            ]));
        }

        return response()->json([
            'status' => $status->value,
            'trial_ends_at' => $trialEndsAt,
            'charge_on' => $chargeOn,
            'dedicated_database_on' => $dedicatedOn,
            'plan' => $plan->toPublicArray(),
            'interval' => $plan->isFree() ? null : $interval,
            'user' => new CurrentUserResource($user->refresh()),
        ]);
    }

    private function ensureAccepted(Request $request): void{
        $company = $request->user()->company;

        if ($company->status === CompanyStatus::Onboarding && ! $company->onboarding_accepted_at) {
            throw ValidationException::withMessages(['accept_terms' => 'Primero acepta los términos y el aviso de privacidad.']);
        }
    }
}
