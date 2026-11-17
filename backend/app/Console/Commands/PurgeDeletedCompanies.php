<?php

namespace App\Console\Commands;

use App\Models\CompanyDeletion;
use App\Traits\functions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class purgeDeletedCompanies extends Command{
    use functions;

    protected $signature = 'companies:purge-deleted';

    protected $description = 'Borra de forma definitiva las empresas cuya solicitud de baja cumplió 30 días';

    public function handle(){
        try {
            $deletions = CompanyDeletion::query()->inProgress()->where('purge_after', '<=', now())->get();

            foreach ($deletions as $deletion) {
                try {
                    $this->purgeCompany($deletion);
                    $this->line("Eliminada: {$deletion->company_name}");
                } catch (Throwable $e) {
                    // Se reintenta en la siguiente ejecución
                    report($e);
                    $this->error("{$deletion->company_name}: {$e->getMessage()}");
                }
            }

            $this->info("Empresas eliminadas: {$deletions->count()}");

            return self::SUCCESS;
        } catch (Throwable $th) {
            Log::error('companies:purge-deleted: error al purgar empresas', [
                'message' => $th->getMessage(),
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            $this->error($th->getMessage());

            return self::FAILURE;
        }
    }
}
