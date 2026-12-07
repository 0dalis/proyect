<?php

namespace App\Console\Commands;

use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Fotos de checada (attendance/{empresa}/Y/m/d/...): se guardan los días que dice el plan de cada empresa
 * (0 = su plan no incluye fotos, p. ej. bajó a Free). Los adjuntos de solicitudes no se tocan.
 */
class prunePunchPhotos extends Command{
    protected $signature = 'attendance:prune-photos';

    protected $description = 'Borra las fotos de checada más antiguas de lo que guarda el plan de cada empresa';

    public function handle(TenantManager $tenants){
        $disk = Storage::disk('local');
        $deleted = 0;

        foreach (Company::query()->whereNotNull('database')->with('plan')->get() as $company) {
            try {
                $days = $company->punchPhotoDays();
                // Se conservan los días >= $keepFrom; sin fotos en el plan no se conserva nada
                $keepFrom = $days > 0 ? now()->subDays($days)->toDateString() : now()->addDay()->toDateString();

                $tenants->run($company, fn () => AttendanceRecord::query()
                    ->whereNotNull('photo_path')
                    ->whereDate('work_date', '<', $keepFrom)
                    ->update(['photo_path' => null]));

                // Por carpeta de día: también se van las fotos que nunca se ligaron a una checada
                foreach ($disk->directories("attendance/{$company->id}") as $year) {
                    foreach ($disk->directories($year) as $month) {
                        foreach ($disk->directories($month) as $day) {
                            $date = implode('-', array_slice(explode('/', $day), -3));
                            if ($date < $keepFrom) {
                                $disk->deleteDirectory($day);
                                $deleted++;
                            }
                        }
                        if ($disk->allFiles($month) === []) {
                            $disk->deleteDirectory($month);
                        }
                    }
                }
            } catch (Throwable $e) {
                // Una empresa con problemas no detiene a las demás; se reintenta mañana
                Log::error('attendance:prune-photos: error en una empresa', ['company_id' => $company->id, 'message' => $e->getMessage()]);
                $this->error("{$company->name}: {$e->getMessage()}");
            }
        }

        $this->info("Días de fotos eliminados: {$deleted}");

        return self::SUCCESS;
    }
}
