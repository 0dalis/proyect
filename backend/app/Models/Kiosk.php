<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class Kiosk extends Model{
    use Auditable, BelongsToCompany;

    /** Tema de la pantalla del kiosko web; el modo kiosko de la app móvil no lo usa. */
    public const THEMES = ['light', 'dark', 'system'];

    protected $connection = 'tenant';
    protected $table = 'kiosks';
    protected $fillable = [
        'office_id',
        'name',
        'theme',
        'is_active',
    ];
    protected $hidden = [
        'token_hash',
    ];
    protected $casts = [
        'is_active' => 'boolean',
        'last_seen_at' => 'datetime',
    ];

    public function office(): BelongsTo{
        return $this->belongsTo(Office::class, 'office_id');
    }

    // Token {empresa}|{kiosko}|{secreto}: solo se muestra una vez; se guarda su hash
    public function issueToken(): string{
        $secret = Str::random(40);
        $this->token_hash = hash('sha256', $secret);
        $this->save();

        return "{$this->company_id}|{$this->id}|{$secret}";
    }
}
