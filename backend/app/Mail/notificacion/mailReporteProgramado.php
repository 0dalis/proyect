<?php

namespace App\Mail\notificacion;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Reporte programado de asistencia con el archivo adjunto (PDF o Excel).
 *
 * $object:
 * - company: string         nombre de la empresa.
 * - title: string           nombre de la tarea.
 * - from, to: Carbon        periodo.
 * - partial: bool           el periodo aún no termina.
 * - summary: array          employees, attendance (%), lates, absences.
 * - includesPayroll: bool   lleva el aviso de pre-nómina.
 * - test: bool              envío de prueba.
 * - file: array             filename, content, mime.
 */
class mailReporteProgramado extends Mailable{
    use Queueable, SerializesModels;

    public $object;

    public function __construct($object){
        $this->object = $object;
    }

    public function envelope(){
        $period = $this->object->from->translatedFormat('j M').' al '.$this->object->to->translatedFormat('j M');

        return new Envelope(subject: ($this->object->test ? '[Prueba] ' : '')."Reporte de asistencia: {$this->object->title} ({$period})");
    }

    public function content(){
        return new Content(markdown: 'mails.notificacion.mailReporteProgramado');
    }

    public function attachments(){
        return [
            Attachment::fromData(fn () => $this->object->file['content'], $this->object->file['filename'])
                ->withMime($this->object->file['mime']),
        ];
    }
}
