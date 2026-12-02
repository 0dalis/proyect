<?php

namespace App\Models;

use App\Traits\Auditable;
use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

// Festivo de la empresa: no cuenta como falta, y si se trabaja se paga doble adicional (art. 75 LFT)
class Holiday extends Model{
    use Auditable, BelongsToCompany;

    protected $connection = 'tenant';
    protected $table = 'holidays';
    protected $fillable = [
        'date',
        'name',
        'is_official',
    ];
    protected $casts = [
        'date' => 'date:Y-m-d',
        'is_official' => 'boolean',
    ];

    /**
     * @return array<string, string> fecha (Y-m-d) => nombre
     */
    public static function between(Carbon $from, Carbon $to): array{
        return self::query()
            ->whereDate('date', '>=', $from->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->get()
            ->mapWithKeys(fn (Holiday $holiday) => [$holiday->date->toDateString() => $holiday->name])
            ->all();
    }
}
