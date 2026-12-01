<?php

namespace App\Mail\auth;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Al dueño, al confirmar su correo: primeros pasos.
 *
 * $object:
 * - user: User        dueño.
 * - company: Company  su empresa.
 */
class mailBienvenida extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: 'Bienvenido a '.config('legal.product'));
    }

    public function content(){
        return new Content(markdown: 'mails.auth.mailBienvenida');
    }

    public function attachments(){
        return [];
    }
}
