<?php

namespace App\Models;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Device extends Model{
    // Sin Auditable: se crea y borra en cada inicio/cierre de sesión de la app; el panel registra desbloquear/bloquear
    use BelongsToCompany;

    protected $connection = 'tenant';
    protected $table = 'devices';
    protected $fillable = [
        'employee_id',
        'device_identifier',
        'name',
        'platform',
        'public_key',
        'push_token',
    ];
    protected $hidden = [
        'public_key',
        'push_token',
    ];
    protected $casts = [
        'approved_at' => 'datetime',
        'revoked_at' => 'datetime',
        'last_used_at' => 'datetime',
    ];

    public function employee(): BelongsTo{
        return $this->belongsTo(Employee::class, 'employee_id');
    }

    public function isUsable(): bool{
        return $this->approved_at !== null && $this->revoked_at === null;
    }

    // La llave privada del celular solo se desbloquea con huella, Face ID o el PIN del dispositivo
    public function verifySignature(string $payload, string $base64Signature): bool{
        $signature = base64_decode($base64Signature, true);

        return $signature !== false
            && openssl_verify($payload, $signature, $this->public_key, OPENSSL_ALGO_SHA256) === 1;
    }
}
