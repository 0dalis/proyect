<?php

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Mail\billing\mailPagoFallido;
use App\Models\Company;
use App\Traits\functions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class downgradeOverdueCompanies extends Command{
    use functions;

    protected $signature = 'billing:downgrade-overdue';

    protected $description = 'Pasa a Free las empresas con el pago vencido desde hace 3 días o más';

    public function handle(){
        try {
            $companies = Company::query()
                ->where('status', CompanyStatus::PastDue)
                ->where('past_due_since', '<=', now()->subDays(mailPagoFallido::GRACE_DAYS))
                ->with('plan', 'owner')
                ->get();

            foreach ($companies as $company) {
                $previous = $company->plan->name;
                $this->downgradeToFree($company);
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
