<?php

namespace App\Mail\eliminacion;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Último correo al dueño: sus datos ya no existen. Incluye un enlace único para
 * valorar AsistControl. Antes CompanyDataDeleted.
 *
 * $object:
 * - user: ?User                dueño; puede ser null (el usuario ya se borró).
 * - deletion: CompanyDeletion  baja ya purgada (company_name, feedback_token).
 * - name: ?string              nombre del dueño (el saludo es "Hola", como antes).
 */
class mailDatosEliminados extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        return new Envelope(subject: "Eliminamos los datos de {$this->object->deletion->company_name}");
    }

    public function content(){
        return new Content(markdown: 'mails.eliminacion.mailDatosEliminados', with: [
            'url' => rtrim(config('app.frontend_url'), '/').'/valoracion/'.$this->object->deletion->feedback_token,
        ]);
    }

    public function attachments(){
        return [];
    }
}
