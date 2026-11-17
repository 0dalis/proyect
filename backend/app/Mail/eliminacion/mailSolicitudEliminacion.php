<?php

namespace App\Mail\eliminacion;

use App\Models\CompanyDeletion;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Al dueño: confirma la solicitud de baja y trae el enlace de exportación (48 horas).
 * Antes CompanyDeletionRequested.
 *
 * $object:
 * - user: ?User                dueño; puede ser null (se envía a deletion->owner_email).
 * - deletion: CompanyDeletion  solicitud de baja.
 * - exportToken: string        token del enlace de descarga.
 * - resent: bool               true cuando soporte reenvía el enlace (opcional, false por defecto).
 */
class mailSolicitudEliminacion extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        $company = $this->object->deletion->company_name;

        return new Envelope(subject: ($this->object->resent ?? false)
            ? "Nuevo enlace para descargar los datos de {$company}"
            : "Recibimos tu solicitud para eliminar {$company} de AsistControl");
    }

    public function content(){
        return new Content(markdown: 'mails.eliminacion.mailSolicitudEliminacion', with: [
            'purgeOn' => $this->object->deletion->purge_after->translatedFormat('j \d\e F \d\e Y'),
            'hours' => CompanyDeletion::EXPORT_LINK_HOURS,
            'url' => route('web.publico.exportacion.descargar', $this->object->exportToken),
            'support' => config('legal.support_email'),
        ]);
    }

    public function attachments(){
        return [];
    }
}
