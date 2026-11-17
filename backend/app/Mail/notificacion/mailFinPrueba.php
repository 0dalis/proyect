<?php

namespace App\Mail\notificacion;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Number;

/**
 * Antes del primer cobro: 3 días antes (daysLeft = 3) y el mismo día (daysLeft = 0).
 * Antes TrialEnding.
 *
 * $object:
 * - user: User        dueño de la empresa.
 * - company: Company  empresa en prueba, con su plan.
 * - chargeOn: Carbon  día del cobro.
 * - daysLeft: int     días que faltan para el cobro.
 */
class mailFinPrueba extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: $this->object->daysLeft > 0
            ? "Tu prueba de AsistControl termina en {$this->object->daysLeft} días"
            : 'Hoy se cobra tu suscripción de AsistControl');
    }

    public function content(){
        $plan = $this->object->company->plan;
        $yearly = $this->object->company->billing_interval === 'year';

        return new Content(markdown: 'mails.notificacion.mailFinPrueba', with: [
            'amount' => Number::currency($yearly ? $plan->yearlyPrice() : (float) $plan->monthly_price, 'MXN', 'es_MX').($yearly ? ' al año' : ' al mes'),
            'date' => $this->object->chargeOn->translatedFormat('j \d\e F'),
        ]);
    }

    public function attachments(){
        return [];
    }
}
