<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Reporte de asistencia que se envía solo por correo (Plus y Premium).
 * El periodo siempre termina el día anterior al envío (ese día aún no acaba):
 * - weekly:   los 7 días anteriores.
 * - biweekly: la quincena del día de corte (1-15 o 16-fin de mes).
 * - monthly:  del 1 del mes del día de corte hasta el corte.
 */
class ScheduledReport extends Model{
    public const MAX_PER_COMPANY = 4;
    public const MAX_RECIPIENTS = 3;

    public const WEEKLY = 'weekly';
    public const BIWEEKLY = 'biweekly';
    public const MONTHLY = 'monthly';
    public const FREQUENCIES = [self::WEEKLY, self::BIWEEKLY, self::MONTHLY];

    /** En month_days, 0 = último día del mes. */
    public const LAST_DAY = 0;

    protected $connection = 'central';
    protected $table = 'scheduled_reports';
    protected $fillable = [
        'company_id',
        'name',
        'frequency',
        'weekday',
        'month_days',
        'send_time',
        'employees_scope',
        'area_ids',
        'employee_ids',
        'format',
        'detail',
        'recipients',
        'include_payroll',
        'payroll_acknowledged_at',
        'include_bonuses',
        'is_active',
        'created_by',
    ];
    protected $casts = [
        'weekday' => 'integer',
        'month_days' => 'array',
        'area_ids' => 'array',
        'employee_ids' => 'array',
        'recipients' => 'array',
        'include_payroll' => 'boolean',
        'payroll_acknowledged_at' => 'datetime',
        'include_bonuses' => 'boolean',
        'is_active' => 'boolean',
        'skip_next_run' => 'boolean',
        'next_run_at' => 'datetime',
        'last_sent_at' => 'datetime',
    ];

    public function company(): BelongsTo{
        return $this->belongsTo(Company::class);
    }

    public function timezone(): string{
        return $this->company?->timezone ?: config('app.timezone');
    }

    /** Siguiente envío después de $after (UTC), en la hora local de la empresa. */
    public function nextRunAfter(Carbon $after): Carbon{
        $tz = $this->timezone();
        [$hour, $minute] = array_map('intval', explode(':', $this->send_time));
        $local = $after->copy()->setTimezone($tz);

        // Revisa hasta ~2 meses adelante: siempre hay un día que cumple
        for ($day = $local->copy()->startOfDay(), $i = 0; $i < 70; $day->addDay(), $i++) {
            if (! $this->runsOn($day)) {
                continue;
            }
            $at = $day->copy()->setTime($hour, $minute);
            if ($at->gt($local)) {
                return $at->utc();
            }
        }

        return $local->addMonths(2)->utc();
    }

    public function runsOn(Carbon $day): bool{
        return match ($this->frequency) {
            self::WEEKLY => $day->dayOfWeekIso === $this->weekday,
            default => collect($this->month_days ?? [])->contains(
                fn ($d) => (int) $d === self::LAST_DAY ? $day->isLastOfMonth() : $day->day === min((int) $d, $day->daysInMonth)
            ),
        };
    }

    /**
     * Periodo que cubre un envío con este día de corte (incluido).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function periodFor(Carbon $cutoff): array{
        $to = $cutoff->copy()->startOfDay();

        $from = match ($this->frequency) {
            self::WEEKLY => $to->copy()->subDays(6),
            self::BIWEEKLY => $to->day <= 15 ? $to->copy()->startOfMonth() : $to->copy()->setDay(16),
            default => $to->copy()->startOfMonth(),
        };

        return [$from, $to->copy()->endOfDay()];
    }

    /** "Lunes 6:00", "Días 13 y 27 · 9:00", "Día 1 · 8:30", "Último día · 18:00" */
    public function scheduleLabel(): string{
        $weekdays = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];
        $day = fn ($d) => (int) $d === self::LAST_DAY ? 'último día' : (string) $d;

        $when = match ($this->frequency) {
            self::WEEKLY => $weekdays[$this->weekday] ?? '',
            self::BIWEEKLY => 'Días '.collect($this->month_days)->map($day)->join(' y '),
            default => (int) ($this->month_days[0] ?? 1) === self::LAST_DAY ? 'Último día' : 'Día '.$this->month_days[0],
        };

        return "{$when} · {$this->send_time}";
    }

    public function refreshNextRun(?Carbon $after = null): void{
        $this->forceFill(['next_run_at' => $this->is_active ? $this->nextRunAfter($after ?? now()) : null])->save();
    }
}
