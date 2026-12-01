<?php

namespace App\Jobs;

use App\Mail\notificacion\mailCampania;
use App\Models\EmailCampaign;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Un correo de una campaña a un dueño. Uno por job: si el SMTP falla con
 * alguien, los demás siguen y queda contado en failed_count.
 */
class SendCampaignEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [60, 300];

    public function __construct(public int $campaignId, public int $userId) {}

    public function handle(): void
    {
        $campaign = EmailCampaign::query()->find($this->campaignId);
        $user = User::query()->with('company.plan')->find($this->userId);

        // Se dio de baja o lo borraron mientras esperaba en la cola
        if (! $campaign || ! $user || $user->marketing_unsubscribed_at) {
            $campaign?->increment('failed_count');

            return;
        }

        Mail::to($user->email)->send(new mailCampania((object) [
            'subject' => $campaign->subjectFor($user),
            'html' => $campaign->renderFor($user),
            'unsubscribeUrl' => EmailCampaign::unsubscribeUrl($user),
        ]));

        $campaign->increment('sent_count');
    }

    public function failed(\Throwable $th): void
    {
        Log::warning('Campaña: no se pudo enviar', ['campaign' => $this->campaignId, 'user' => $this->userId, 'error' => $th->getMessage()]);
        EmailCampaign::query()->whereKey($this->campaignId)->increment('failed_count');
    }
}
