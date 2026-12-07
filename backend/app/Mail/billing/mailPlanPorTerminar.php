<?php

namespace App\Mail\billing;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Al dueño: faltan 3 días para que termine el plan que canceló (puede reactivarlo).
 *
 * $object:
 * - user: User        dueño de la empresa.
 * - company: Company  empresa (plan_ends_at = día en que pasa a Free).
 */
class mailPlanPorTerminar extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: 'Tu plan de AsistControl termina en 3 días');
    }

    public function content(){
        return new Content(markdown: 'mails.billing.mailPlanPorTerminar');
    }

    public function attachments(){
        return [];
    }
}
