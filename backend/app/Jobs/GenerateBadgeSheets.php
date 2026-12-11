<?php

namespace App\Jobs;

use App\Models\Company;
use App\Models\Employee;
use App\Support\BadgeSheets;
use App\Tenancy\TenantManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * "Imprimir credenciales": arma el PDF fuera de la petición (con muchos empleados tarda) y lo deja en
 * storage/app/private/badges/{token}.pdf. El panel pregunta por el estado y lo descarga al quedar listo.
 */
class GenerateBadgeSheets implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 600;

    /** @param  list<int>  $employeeIds */
    public function __construct(
        public int $companyId,
        public string $token,
        public array $employeeIds,
        public string $orientation,
    ) {
        $this->onConnection(config('queue.long'));
    }

    public static function cacheKey(string $token): string
    {
        return "badges:{$token}";
    }

    public static function path(string $token): string
    {
        return "badges/{$token}.pdf";
    }

    public function handle(TenantManager $tenants, BadgeSheets $sheets): void
    {
        $company = Company::query()->findOrFail($this->companyId);

        // PDFs que nadie descargó (el aviso de estado ya expiró)
        collect(Storage::disk('local')->files('badges'))
            ->filter(fn (string $file) => Storage::disk('local')->lastModified($file) < now()->subHours(2)->getTimestamp())
            ->each(fn (string $file) => Storage::disk('local')->delete($file));

        $tenants->run($company, function () use ($company, $sheets) {
            $employees = Employee::query()->with('area', 'office')->whereIn('id', $this->employeeIds)->orderBy('first_name')->orderBy('last_name')->get()
                ->each(fn (Employee $employee) => $employee->badgeIsValid() || $employee->issueBadge());

            Storage::disk('local')->put(self::path($this->token), $sheets->pdf($employees, $company, $this->orientation)->output());
        });

        $this->setStatus('ready');
    }

    public function failed(?Throwable $e): void
    {
        $this->setStatus('failed');
    }

    private function setStatus(string $status): void
    {
        $state = Cache::get(self::cacheKey($this->token), []);
        Cache::put(self::cacheKey($this->token), [...$state, 'status' => $status], now()->addHour());
    }
}
