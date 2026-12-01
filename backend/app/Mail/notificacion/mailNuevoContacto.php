<?php

namespace App\Mail\notificacion;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * A soporte: alguien dejó sus datos en el formulario de contacto de la landing.
 *
 * $object:
 * - contact: ContactRequest
 */
class mailNuevoContacto extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: "Nuevo contacto: {$this->object->contact->name}");
    }

    public function content(){
        return new Content(markdown: 'mails.notificacion.mailNuevoContacto');
    }

    public function attachments(){
        return [];
    }
}
