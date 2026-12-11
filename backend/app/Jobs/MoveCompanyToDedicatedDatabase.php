<?php

namespace App\Jobs;

use App\Models\Company;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\WithoutOverlapping;
use Throwable;

/**
 * Pasa una empresa Premium de su pool a su base dedicada (ventana de los
 * sábados, ver companies:move-to-dedicated). Mientras copia, las checadas se
 * encolan en RegisterDeferredPunch y se registran al terminar.
 * Si falla, la empresa sigue en el pool y se reintenta en la siguiente ventana.
 */
class MoveCompanyToDedicatedDatabase implements ShouldQueue
{
    use Queueable, functions;

    public int $tries = 1;

    public int $timeout = 1800;

    public function __construct(public int $companyId)
    {
        $this->onConnection(config('queue.long'))->onQueue('tenant-moves');
    }

    /**
     * @return list<object>
     */
    public function middleware(): array
    {
        return [(new WithoutOverlapping((string) $this->companyId))->dontRelease()];
    }

    public function handle(TenantManager $tenants): void
    {
        $company = Company::query()->with('plan')->find($this->companyId);

        if (! $company || ! $company->status->canOperate()) {
            return;
        }

        $tenants->markMoving($company);

        try {
            // Deja terminar las peticiones que entraron justo antes de la marca
            if (($grace = (int) config('tenancy.move_grace_seconds')) > 0) {
                sleep($grace);
            }

            $moved = $tenants->moveToDedicated($company);
        } catch (Throwable $e) {
            report($e);

            return;
        } finally {
            $tenants->clearMoving($company);
        }

        if ($moved) {
            $tenants->run($company, fn () => $this->logActivity(
                'database_moved',
                description: 'La empresa pasó a su base de datos dedicada (plan Premium)',
            ));
        }
    }
}
