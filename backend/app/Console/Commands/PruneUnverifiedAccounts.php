<?php

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class pruneUnverifiedAccounts extends Command{
    protected $signature = 'accounts:prune-unverified {--days=30 : Días sin confirmar el correo}';

    protected $description = 'Elimina los registros cuyo dueño no confirmó su correo en 30 días';

    public function handle(){
        try {
            // Aún no tienen base de datos: basta con borrar la empresa (y sus usuarios, en cascada)
            $deleted = Company::query()
                ->where('status', CompanyStatus::Pending)
                ->where('created_at', '<=', now()->subDays((int) $this->option('days')))
                ->whereDoesntHave('users', fn ($query) => $query->whereNotNull('email_verified_at'))
                ->whereNull('database')
                ->get()
                ->each->delete()
                ->count();

            $this->info("Registros sin confirmar eliminados: {$deleted}");

            return self::SUCCESS;
        } catch (\Throwable $th) {
            Log::error('accounts:prune-unverified: error al eliminar registros', [
                'message' => $th->getMessage(),
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            $this->error($th->getMessage());

            return self::FAILURE;
        }
    }
}
