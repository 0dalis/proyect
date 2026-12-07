<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Traits\functions;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Copia de Stripe la fecha del próximo cobro (renews_at) de cada empresa con suscripción.
 * Corre una vez al desplegar (empresas que ya pagaban) y diario por si se perdió un webhook.
 */
class syncRenewalDates extends Command{
    use functions;

    protected $signature = 'billing:sync-renewals';

    protected $description = 'Actualiza desde Stripe la fecha del próximo cobro de cada empresa';

    public function handle(){
        if ($this->billingIsDemo()) {
            $this->warn('Stripe no está configurado: nada que sincronizar.');

            return self::SUCCESS;
        }

        $updated = 0;
        $companies = Company::query()->whereNotNull('stripe_id')->whereNotNull('billing_interval')->whereNull('plan_ends_at')->get();

        foreach ($companies as $company) {
            try {
                $renewsAt = $this->billingRenewsAt($company, $company->billing_interval);
                if ($renewsAt && ! $renewsAt->equalTo($company->renews_at)) {
                    $company->forceFill(['renews_at' => $renewsAt])->save();
                    $updated++;
                }
            } catch (Throwable $e) {
                Log::error('billing:sync-renewals: error en una empresa', ['company_id' => $company->id, 'message' => $e->getMessage()]);
                $this->error("{$company->name}: {$e->getMessage()}");
            }
        }

        $this->info("Fechas actualizadas: {$updated}");

        return self::SUCCESS;
    }
}
