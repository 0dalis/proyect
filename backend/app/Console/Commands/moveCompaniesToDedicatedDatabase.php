<?php

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Enums\DatabaseTier;
use App\Jobs\MoveCompanyToDedicatedDatabase;
use App\Models\Company;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class moveCompaniesToDedicatedDatabase extends Command{
    protected $signature = 'companies:move-to-dedicated';

    protected $description = 'Pasa a su base dedicada a las empresas Premium que siguen en un pool compartido';

    public function handle(TenantManager $tenants){
        try {
            $companies = Company::query()
                ->whereIn('status', [CompanyStatus::Trial, CompanyStatus::Active, CompanyStatus::PastDue])
                ->whereHas('plan', fn ($query) => $query->where('database_tier', DatabaseTier::Premium))
                ->with('plan')
                ->get()
                ->filter(fn (Company $company) => $tenants->pendingDedicatedMove($company));

            foreach ($companies as $company) {
                MoveCompanyToDedicatedDatabase::dispatch($company->id);
                $this->line("{$company->name}: {$company->database} → {$tenants->databaseNameFor($company)}");
            }

            $this->info("Empresas en cola para su base dedicada: {$companies->count()}");

            return self::SUCCESS;
        } catch (\Throwable $th) {
            Log::error('companies:move-to-dedicated: error al encolar empresas', [
                'message' => $th->getMessage(),
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            $this->error($th->getMessage());

            return self::FAILURE;
        }
    }
}
