<?php

namespace App\Mail\auth;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Confirmación del correo del dueño al registrarse (antes VerifyCompanyEmail).
 *
 * $object:
 * - user: User   dueño que recibe el correo.
 * - url: string  enlace firmado a la página "Confirmar cuenta" de Angular (trait functions::verificationUrl).
 */
class mailVerificarCorreo extends Mailable{
    use Queueable, SerializesModels;

    // Horas que vale el enlace firmado
    public const VALID_HOURS = 24;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: 'Confirma tu correo para activar AsistControl');
    }

    public function content(){
        return new Content(markdown: 'mails.auth.mailVerificarCorreo');
    }

    public function attachments(){
        return [];
    }
}
