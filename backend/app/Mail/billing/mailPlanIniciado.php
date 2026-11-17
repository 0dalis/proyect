<?php

namespace App\Mail\billing;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Number;

/**
 * Al dueño: su plan quedó listo (antes PlanStarted).
 *
 * $object:
 * - user: User                    dueño de la empresa.
 * - plan: Plan                    plan elegido.
 * - interval: string              'month' o 'year'.
 * - trialEndsAt: ?Carbon          fin de la prueba, si hay.
 * - chargeOn: ?Carbon             día del primer cobro, si hay prueba.
 * - dedicatedDatabaseOn: ?Carbon  cuándo pasa a su base dedicada (Premium); opcional.
 */
class mailPlanIniciado extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: "Tu plan {$this->object->plan->name} de AsistControl está listo");
    }

    public function content(){
        $plan = $this->object->plan;
        $yearly = $this->object->interval === 'year';
        $amount = $plan->isFree() ? null
            : Number::currency($yearly ? $plan->yearlyPrice() : (float) $plan->monthly_price, 'MXN', 'es_MX').($yearly ? ' al año' : ' al mes');

        return new Content(markdown: 'mails.billing.mailPlanIniciado', with: ['amount' => $amount]);
    }

    public function attachments(){
        return [];
    }
}
