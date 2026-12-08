<?php

namespace App\Console\Commands;

use App\Models\ActivityLog;
use App\Models\Company;
use App\Tenancy\TenantManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Bitácora más antigua de lo que guarda el plan (config tenancy.activity_retention_months):
 * corre el día 1 de cada mes, la guarda en activity-archive/{empresa}/{año-mes de la corrida}.csv
 * y solo después la borra de la tabla (un archivo por empresa al mes, solo si hubo qué archivar).
 * Lo anterior se entrega por correo a quien lo pida.
 */
class archiveActivityLogs extends Command{
    protected $signature = 'activity:archive';

    protected $description = 'Pasa a CSV y borra la bitácora más antigua de lo que guarda el plan de cada empresa';

    private const CHUNK = 1000;

    private const HEADERS = ['id', 'fecha_utc', 'user_id', 'usuario', 'accion', 'tipo', 'subject_id', 'sobre', 'employee_id', 'descripcion', 'cambios', 'user_agent'];

    public function handle(TenantManager $tenants){
        $archived = 0;

        foreach (Company::query()->whereNotNull('database')->with('plan')->get() as $company) {
            try {
                $months = config('tenancy.activity_retention_months')[$company->plan->database_tier->value];
                $cutoff = now()->subMonths($months);

                $archived += $tenants->run($company, fn () => $this->archive($company, $cutoff));
            } catch (Throwable $e) {
                // Una empresa con problemas no detiene a las demás; se reintenta mañana
                Log::error('activity:archive: error en una empresa', ['company_id' => $company->id, 'message' => $e->getMessage()]);
                $this->error("{$company->name}: {$e->getMessage()}");
            }
        }

        $this->info("Registros de bitácora archivados: {$archived}");

        return self::SUCCESS;
    }

    private function archive(Company $company, $cutoff): int{
        $total = 0;
        $file = "activity-archive/{$company->id}/".now()->format('Y-m').'.csv';

        do {
            // toBase(): filas tal cual (sin appends), con el filtro de empresa aplicado
            $rows = ActivityLog::query()->where('created_at', '<', $cutoff)->orderBy('id')->limit(self::CHUNK)->toBase()->get();

            if ($rows->isEmpty()) {
                break;
            }

            $this->append($file, $rows);

            // Se borra solo lo que ya quedó escrito en el CSV
            ActivityLog::query()->whereKey($rows->pluck('id'))->delete();
            $total += $rows->count();
        } while ($rows->count() === self::CHUNK);

        return $total;
    }

    private function append(string $file, iterable $rows): void{
        $disk = Storage::disk('local');
        $disk->makeDirectory(dirname($file));
        $path = $disk->path($file);
        $isNew = ! file_exists($path);

        $out = fopen($path, 'a') ?: throw new RuntimeException("No se pudo abrir {$file}");

        try {
            if ($isNew) {
                fwrite($out, "\xEF\xBB\xBF");
                fputcsv($out, self::HEADERS);
            }

            foreach ($rows as $row) {
                $written = fputcsv($out, [
                    $row->id, $row->created_at, $row->user_id, $row->user_name, $row->action, $row->subject_type,
                    $row->subject_id, $row->subject_label, $row->employee_id, $row->description, $row->changes, $row->user_agent,
                ]);

                if ($written === false) {
                    throw new RuntimeException("No se pudo escribir en {$file}");
                }
            }

            if (! fflush($out)) {
                throw new RuntimeException("No se pudo guardar {$file}");
            }
        } finally {
            fclose($out);
        }
    }
}
