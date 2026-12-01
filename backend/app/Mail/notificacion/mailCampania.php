<?php

namespace App\Mail\notificacion;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Mail\Mailables\Headers;
use Illuminate\Queue\SerializesModels;

/**
 * Correo masivo del Super Admin, ya personalizado para un dueño.
 *
 * $object:
 * - subject: string         asunto con variables reemplazadas.
 * - html: string            diseño del editor con variables reemplazadas.
 * - unsubscribeUrl: string  enlace firmado de baja (también va en las cabeceras).
 */
class mailCampania extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: $this->object->subject);
    }

    // Gmail y Outlook muestran "Cancelar suscripción" con esto (baja en un clic)
    public function headers(){
        return new Headers(text: [
            'List-Unsubscribe' => '<'.$this->object->unsubscribeUrl.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ]);
    }

    public function content(){
        return new Content(htmlString: $this->object->html);
    }

    public function attachments(){
        return [];
    }
}
