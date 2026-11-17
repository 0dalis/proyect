<?php

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Mail\billing\mailPagoFallido;
use App\Mail\billing\mailPlanBajado;
use App\Models\Company;
use App\Models\Plan;
use App\Traits\functions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class downgradeOverdueCompanies extends Command{
    use functions;

    protected $signature = 'billing:downgrade-overdue';

    protected $description = 'Pasa a Free las empresas con el pago vencido desde hace 3 días o más';

    public function handle(){
        try {
            $free = Plan::free();

            $companies = Company::query()
                ->where('status', CompanyStatus::PastDue)
                ->where('past_due_since', '<=', now()->subDays(mailPagoFallido::GRACE_DAYS))
                ->with('plan', 'owner')
                ->get();

            foreach ($companies as $company) {
                $previous = $company->plan->name;

                $this->billingCancelNow($company);

                $company->forceFill([
                    'plan_id' => $free->id,
                    'billing_interval' => null,
                    'status' => CompanyStatus::Active,
                    'past_due_since' => null,
                    'trial_ends_at' => null,
                    'payroll_enabled' => false,
                    'bonuses_enabled' => false,
                ])->save();
                $company->setRelation('plan', $free);

                if ($company->owner) {
                    Mail::to($company->owner->email)->send(new mailPlanBajado((object) [
                        'user' => $company->owner,
                        'company' => $company,
                        'previousPlan' => $previous,
                    ]));
                }
                $this->line("{$company->name}: {$previous} → Free");
            }

            $this->info("Empresas degradadas: {$companies->count()}");

            return self::SUCCESS;
        } catch (\Throwable $th) {
            Log::error('billing:downgrade-overdue: error al degradar empresas', [
                'message' => $th->getMessage(),
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            $this->error($th->getMessage());

            return self::FAILURE;
        }
    }
}
