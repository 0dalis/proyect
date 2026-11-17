<?php

namespace App\Mail\billing;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Al dueño: la empresa pasó a Free por falta de pago (antes PlanDowngraded).
 *
 * $object:
 * - user: User            dueño de la empresa.
 * - company: Company      empresa, ya con el plan Free.
 * - previousPlan: string  nombre del plan anterior.
 */
class mailPlanBajado extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: 'Tu empresa pasó al plan Free de AsistControl');
    }

    public function content(){
        return new Content(markdown: 'mails.billing.mailPlanBajado');
    }

    public function attachments(){
        return [];
    }
}
