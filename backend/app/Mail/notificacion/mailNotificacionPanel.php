<?php

namespace App\Mail\notificacion;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Copia por correo de una notificación de la campana (solicitudes de empleados).
 *
 * $object:
 * - user: User      destinatario.
 * - title: string   título de la notificación (también es el asunto).
 * - body: string    detalle.
 * - url: string     enlace al panel.
 * - button: string  texto del botón.
 */
class mailNotificacionPanel extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: $this->object->title);
    }

    public function content(){
        return new Content(markdown: 'mails.notificacion.mailNotificacionPanel');
    }

    public function attachments(){
        return [];
    }
}
