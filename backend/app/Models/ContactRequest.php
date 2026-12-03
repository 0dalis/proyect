<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

// Mensaje del formulario de contacto de la landing
class ContactRequest extends Model{
    public const NEW = 'new';
    public const ATTENDED = 'attended';
    public const STATUSES = [
        self::NEW => 'Nuevo',
        self::ATTENDED => 'Atendido',
    ];

    // Sitio de donde llegó el mensaje
    public const SOURCES = [
        'asistcontrol' => 'AsistControl',
        'jaly' => 'Jaly-System',
    ];

    protected $connection = 'central';
    protected $table = 'contact_requests';
    protected $fillable = [
        'source',
        'name',
        'phone',
        'email',
        'company',
        'employees',
        'offices',
        'message',
        'ip',
    ];
    protected $casts = [
        'employees' => 'integer',
        'offices' => 'integer',
        'attended_at' => 'datetime',
    ];

    public function markAttended(): void{
        $this->forceFill(['status' => self::ATTENDED, 'attended_at' => now()])->save();
    }

    // Enlace de WhatsApp (solo dígitos; 10 dígitos = México)
    public function whatsappUrl(): ?string{
        $digits = preg_replace('/\D+/', '', $this->phone);
        if (strlen($digits) < 10) {
            return null;
        }

        return 'https://wa.me/'.(strlen($digits) === 10 ? '52'.$digits : $digits);
    }
}
