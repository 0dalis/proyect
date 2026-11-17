<?php

namespace App\Mail\billing;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Al dueño: Stripe no pudo cobrar la suscripción (antes PaymentFailed).
 *
 * $object:
 * - user: User        dueño de la empresa.
 * - company: Company  empresa, con su plan.
 */
class mailPagoFallido extends Mailable{
    use Queueable, SerializesModels;

    // Días sin pago antes de bajar a Free (billing:downgrade-overdue)
    public const GRACE_DAYS = 3;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: 'No pudimos cobrar tu suscripción de AsistControl');
    }

    public function content(){
        return new Content(markdown: 'mails.billing.mailPagoFallido', with: [
            'deadline' => now()->addDays(self::GRACE_DAYS)->translatedFormat('j \d\e F'),
        ]);
    }

    public function attachments(){
        return [];
    }
}
