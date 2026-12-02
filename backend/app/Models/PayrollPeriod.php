<?php

namespace App\Models;

use App\Traits\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

// Pre-nómina cerrada: guarda el cálculo al cerrar; mientras esté cerrada no se cambian checadas ni solicitudes de esas fechas
class PayrollPeriod extends Model{
    use BelongsToCompany;

    protected $connection = 'tenant';
    protected $table = 'payroll_periods';
    protected $fillable = [
        'name',
        'starts_on',
        'ends_on',
        'closed_by',
        'closed_by_name',
        'closed_at',
        'totals',
    ];
    protected $casts = [
        'starts_on' => 'date:Y-m-d',
        'ends_on' => 'date:Y-m-d',
        'closed_at' => 'datetime',
        'totals' => 'array',
    ];

    public function items(): HasMany{
        return $this->hasMany(PayrollItem::class, 'payroll_period_id');
    }

    public function scopeOverlapping(Builder $query, Carbon|string $from, Carbon|string $to): void{
        $query->whereDate('starts_on', '<=', Carbon::parse($to)->toDateString())
            ->whereDate('ends_on', '>=', Carbon::parse($from)->toDateString());
    }

    // Periodo cerrado que incluye la fecha, si lo hay
    public static function closedOn(Carbon|string $date): ?self{
        return self::query()->overlapping($date, $date)->first();
    }

    // Impide cambiar asistencia de fechas cuya pre-nómina ya se cerró
    public static function ensureOpen(Carbon|string $from, Carbon|string|null $to = null, string $field = 'date'): void{
        $period = self::query()->overlapping($from, $to ?? $from)->first();

        if ($period) {
            throw ValidationException::withMessages([
                $field => "La pre-nómina \"{$period->name}\" ({$period->starts_on->format('d/m/Y')} al {$period->ends_on->format('d/m/Y')}) ya está cerrada. "
                    .'El dueño puede reabrirla para hacer cambios.',
            ]);
        }
    }
}
