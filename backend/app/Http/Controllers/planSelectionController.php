<?php

namespace App\Http\Controllers;

use App\Enums\CompanyStatus;
use App\Enums\PlanModule;
use App\Http\Resources\CurrentUserResource;
use App\Mail\billing\mailPlanIniciado;
use App\Mail\billing\mailRenovacionCancelada;
use App\Models\Coupon;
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

    // "¿Tienes un cupón?": dice qué descuento da y a qué planes aplica, para mostrar el precio final
    public function coupon(Request $request){
        $this->ensureAccepted($request);

        $data = $request->validate(['code' => ['required', 'string', 'max:40']]);

        return response()->json($this->usableCoupon($data['code'])->toPublicArray());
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
            'coupon' => ['nullable', 'string', 'max:40'],
        ]);

        $user = $request->user();
        $company = $user->company;
        $plan = Plan::query()->where('slug', $data['plan'])->firstOrFail();
        $interval = $data['interval'];
        $coupon = filled($data['coupon'] ?? null) ? $this->usableCoupon($data['coupon'], $plan) : null;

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
            $this->billingSubscribe($company, $plan, $interval, $data['payment_method'] ?? null, $chargeOn, $coupon);
            $coupon?->increment('times_redeemed');
        } elseif (! $firstTime) {
            $this->billingCancelNow($company);
        }

        DB::connection('central')->beginTransaction();
        try {
            $company->forceFill([
                'plan_id' => $plan->id,
                'billing_interval' => $plan->isFree() ? null : $interval,
                'past_due_since' => null,
                'renews_at' => $plan->isFree() ? null : $this->billingRenewsAt($company, $interval, $chargeOn),
                'plan_ends_at' => null,
                'plan_end_reminder_sent_at' => null,
                // Si el plan nuevo no trae pre-nómina o bonos, se apagan
                'payroll_enabled' => $plan->hasModule(PlanModule::Payroll) && $company->payroll_enabled,
                'bonuses_enabled' => $plan->hasModule(PlanModule::Bonuses) && $company->bonuses_enabled,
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
                description: "Cambió al plan {$plan->name}".($plan->isFree() ? '' : ($interval === 'year' ? ' (anual)' : ' (mensual)'))
                    .($coupon ? " con el cupón {$coupon->code}" : ''),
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

    /** Motivos de cancelación (los ve el Super Admin). */
    public const CANCEL_REASONS = [
        'price' => 'El precio',
        'not_using' => 'No lo usamos lo suficiente',
        'missing_feature' => 'Le falta una función',
        'other_system' => 'Nos cambiamos a otro sistema',
        'closing' => 'Cerramos o reducimos personal',
        'other' => 'Otro',
    ];

    /**
     * Cancelar la renovación: no se cobra más y el plan sigue hasta el fin del periodo
     * (en prueba, hasta el fin de la prueba); ese día billing:end-canceled-plans la pasa a Free.
     */
    public function cancelRenewal(Request $request){
        $data = $request->validate([
            'reason' => ['nullable', Rule::in(array_keys(self::CANCEL_REASONS))],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        $company = $request->user()->company->load('plan');
        $endsAt = $company->status === CompanyStatus::Trial ? $company->trial_ends_at : $company->renews_at;

        if ($company->plan->isFree() || $company->plan_ends_at) {
            throw ValidationException::withMessages(['plan' => 'Tu plan no tiene una renovación que cancelar.']);
        }
        if ($company->status === CompanyStatus::PastDue) {
            throw ValidationException::withMessages(['plan' => 'Tienes un pago pendiente: actualiza tu tarjeta o cambia al plan Free.']);
        }
        if (! $endsAt) {
            throw ValidationException::withMessages(['plan' => 'Aún no tenemos la fecha de tu próximo cobro. Intenta en unos minutos.']);
        }

        $this->billingCancelAtPeriodEnd($company);
        $company->forceFill([
            'plan_ends_at' => $endsAt,
            'renews_at' => null,
            'plan_end_reminder_sent_at' => null,
            'cancel_reason' => $data['reason'] ?? null,
            'cancel_comment' => $data['comment'] ?? null,
        ])->save();

        app(TenantManager::class)->run($company, fn () => $this->logActivity(
            'renewal_canceled',
            description: "Canceló la renovación del plan {$company->plan->name}; termina el ".$endsAt->copy()->timezone($company->timezone)->format('d/m/Y'),
        ));

        if ($owner = $company->owner) {
            Mail::to($owner->email)->send(new mailRenovacionCancelada((object) ['user' => $owner, 'company' => $company]));
        }

        return response()->json(['plan_ends_at' => $company->plan_ends_at, 'user' => new CurrentUserResource($request->user()->refresh())]);
    }

    /** Reactivar la renovación antes de que termine el periodo: Stripe vuelve a cobrar en la fecha de siempre. */
    public function resumeRenewal(Request $request){
        $company = $request->user()->company->load('plan');

        if (! $company->plan_ends_at || $company->plan_ends_at->isPast()) {
            throw ValidationException::withMessages(['plan' => 'Tu plan no tiene una cancelación pendiente.']);
        }

        $this->billingResume($company);
        $company->forceFill([
            // En prueba el cobro vuelve a ser el día antes de que termine; si no, el fin del periodo
            'renews_at' => $company->status === CompanyStatus::Trial
                ? $company->firstChargeOn()
                : ($this->billingRenewsAt($company, $company->billing_interval) ?? $company->plan_ends_at),
            'plan_ends_at' => null,
            'plan_end_reminder_sent_at' => null,
        ])->save();

        app(TenantManager::class)->run($company, fn () => $this->logActivity(
            'renewal_resumed',
            description: "Reactivó la renovación del plan {$company->plan->name}",
        ));

        return response()->json(['renews_at' => $company->renews_at, 'user' => new CurrentUserResource($request->user()->refresh())]);
    }

    private function usableCoupon(string $code, ?Plan $plan = null): Coupon{
        $coupon = Coupon::findByCode($code);
        $reason = $coupon ? $coupon->unavailableReason($plan) : 'No encontramos ese cupón. Revisa que esté bien escrito.';

        if ($reason) {
            throw ValidationException::withMessages(['coupon' => $reason]);
        }

        return $coupon;
    }

    private function ensureAccepted(Request $request): void{
        $company = $request->user()->company;

        if ($company->status === CompanyStatus::Onboarding && ! $company->onboarding_accepted_at) {
            throw ValidationException::withMessages(['accept_terms' => 'Primero acepta los términos y el aviso de privacidad.']);
        }
    }
}
