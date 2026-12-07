<?php

namespace App\Console\Commands;

use App\Enums\CompanyStatus;
use App\Mail\notificacion\mailFinPrueba;
use App\Models\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class sendTrialReminders extends Command{
    protected $signature = 'billing:trial-reminders';

    protected $description = 'Avisa al dueño 3 días antes del primer cobro y el día del cobro';

    // Días antes del cobro para el primer aviso
    private const DAYS_BEFORE = 3;

    public function handle(){
        try {
            $sent = 0;

            $companies = Company::query()
                ->where('status', CompanyStatus::Trial)
                ->whereNotNull('trial_ends_at')
                ->whereNull('plan_ends_at')
                ->with('plan', 'owner')
                ->get();

            foreach ($companies as $company) {
                if (! $company->owner || $company->plan->isFree()) {
                    continue;
                }

                // El cobro es un día antes del fin de la prueba; se compara en la zona de la empresa
                $chargeOn = $company->trial_ends_at->copy()->subDay()->timezone($company->timezone)->startOfDay();
                $today = now($company->timezone)->startOfDay();
                $daysLeft = (int) $today->diffInDays($chargeOn, false);

                $object = (object) ['user' => $company->owner, 'company' => $company, 'chargeOn' => $chargeOn];

                if ($daysLeft <= 0 && ! $company->trial_charge_notice_sent_at) {
                    $object->daysLeft = 0;
                    Mail::to($company->owner->email)->send(new mailFinPrueba($object));
                    $company->forceFill(['trial_charge_notice_sent_at' => now()])->save();
                    $sent++;
                } elseif ($daysLeft > 0 && $daysLeft <= self::DAYS_BEFORE && ! $company->trial_reminder_sent_at) {
                    $object->daysLeft = $daysLeft;
                    Mail::to($company->owner->email)->send(new mailFinPrueba($object));
                    $company->forceFill(['trial_reminder_sent_at' => now()])->save();
                    $sent++;
                }
            }

            $this->info("Avisos enviados: {$sent}");

            return self::SUCCESS;
        } catch (\Throwable $th) {
            Log::error('billing:trial-reminders: error al enviar avisos', [
                'message' => $th->getMessage(),
                'file' => $th->getFile(),
                'line' => $th->getLine(),
            ]);
            $this->error($th->getMessage());

            return self::FAILURE;
        }
    }
}
