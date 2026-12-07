<?php

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Mail\billing\mailPlanPorTerminar;
use App\Models\Company;
use App\Traits\functions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Planes con la renovación cancelada (plan_ends_at): 3 días antes se recuerda al dueño
 * que puede reactivarlo; al llegar la fecha la empresa pasa a Free (Stripe ya no cobra).
 */
class endCanceledPlans extends Command{
    use functions;

    public const REMINDER_DAYS = 3;

    protected $signature = 'billing:end-canceled-plans';

    protected $description = 'Avisa 3 días antes y pasa a Free las empresas cuyo plan cancelado terminó';

    public function handle(){
        $companies = Company::query()
            ->whereNotNull('plan_ends_at')
            ->where('status', '!=', CompanyStatus::DeletionPending)
            ->with('plan', 'owner')
            ->get();

        foreach ($companies as $company) {
            try {
                if ($company->plan_ends_at->isPast()) {
                    $previous = $company->plan->name;
                    $this->downgradeToFree($company, canceled: true);
                    $this->line("{$company->name}: {$previous} → Free (cancelado)");
                } elseif (! $company->plan_end_reminder_sent_at && $company->plan_ends_at->lte(now()->addDays(self::REMINDER_DAYS)) && $company->owner) {
                    Mail::to($company->owner->email)->send(new mailPlanPorTerminar((object) ['user' => $company->owner, 'company' => $company]));
                    $company->forceFill(['plan_end_reminder_sent_at' => now()])->save();
                }
            } catch (Throwable $e) {
                // Una empresa con problemas no detiene a las demás; se reintenta en la siguiente hora
                Log::error('billing:end-canceled-plans: error en una empresa', ['company_id' => $company->id, 'message' => $e->getMessage()]);
                $this->error("{$company->name}: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
