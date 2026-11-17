<?php

namespace App\Jobs;

use App\Models\Announcement;
use App\Models\Company;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Envía la notificación push a los celulares de los destinatarios.
 * Mientras no haya credenciales de Firebase configuradas, solo se registra en el log.
 */
class SendAnnouncementPush implements ShouldQueue
{
    use Queueable, functions;

    public function __construct(public int $companyId, public int $announcementId) {}

    public function handle(TenantManager $tenants): void
    {
        $tenants->run(Company::query()->findOrFail($this->companyId), function () {
            $announcement = Announcement::query()->find($this->announcementId);

            if (! $announcement || $announcement->sent_at) {
                return;
            }

            // Campana de gerentes y empleados; notifySend también manda el push a sus celulares
            $this->notifyAnnouncementPublished($announcement);

            $announcement->forceFill(['sent_at' => now()])->save();
        });
    }
}
