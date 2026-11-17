<?php

namespace App\Mail\auth;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * "Olvidé mi contraseña" (antes ResetPasswordLink).
 *
 * $object:
 * - user: User     usuario que pidió el cambio.
 * - token: string  token del broker de contraseñas.
 * - url: string    enlace a /restablecer-contrasena de Angular (trait functions::passwordResetUrl).
 */
class mailRestablecerContrasena extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: 'Restablece tu contraseña de AsistControl');
    }

    public function content(){
        return new Content(markdown: 'mails.auth.mailRestablecerContrasena', with: [
            'minutes' => config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
        ]);
    }

    public function attachments(){
        return [];
    }
}
