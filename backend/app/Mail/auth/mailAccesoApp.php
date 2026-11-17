<?php

namespace App\Mail\auth;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Al empleado: cómo entrar a la app (correo + código de empresa + contraseña temporal).
 * Antes EmployeeAppAccess.
 *
 * $object:
 * - user: User                 usuario del empleado.
 * - company: Company           empresa que le dio acceso.
 * - temporaryPassword: string  contraseña temporal.
 */
class mailAccesoApp extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: "Tu acceso a AsistControl de {$this->object->company->name}");
    }

    public function content(){
        return new Content(markdown: 'mails.auth.mailAccesoApp');
    }

    public function attachments(){
        return [];
    }
}
