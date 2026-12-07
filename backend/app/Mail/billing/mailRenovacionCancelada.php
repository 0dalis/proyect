<?php

namespace App\Mail\billing;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Al dueño: canceló la renovación; el plan sigue hasta plan_ends_at y luego pasa a Free.
 *
 * $object:
 * - user: User        dueño de la empresa.
 * - company: Company  empresa (plan_ends_at = día en que pasa a Free).
 */
class mailRenovacionCancelada extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: 'Cancelaste la renovación de tu plan en AsistControl');
    }

    public function content(){
        return new Content(markdown: 'mails.billing.mailRenovacionCancelada');
    }

    public function attachments(){
        return [];
    }
}
