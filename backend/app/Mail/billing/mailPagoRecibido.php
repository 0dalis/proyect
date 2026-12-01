<?php

namespace App\Mail\billing;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Al dueño: Stripe cobró la suscripción (webhook invoice.paid con monto).
 *
 * $object:
 * - user: User           dueño.
 * - company: Company     empresa, con su plan.
 * - amount: string       monto formateado (ej. "$499.00").
 * - invoiceUrl: ?string  factura/recibo de Stripe.
 */
class mailPagoRecibido extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: "Recibimos tu pago de ".config("legal.product"));
    }

    public function content(){
        return new Content(markdown: 'mails.billing.mailPagoRecibido');
    }

    public function attachments(){
        return [];
    }
}
