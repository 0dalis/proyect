<?php

namespace App\Models;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Enums\WorkMode;
use App\Tenancy\TenantManager;
use App\Traits\Auditable;
use App\Traits\BelongsToCompany;
use App\Traits\functions;
use App\Traits\HasEncryptedRouteKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

// employee_number es interno (lo teclea quien checa con PIN) y no sale en las respuestas: lo visible es employee_code
class Employee extends Model{
    use Auditable, BelongsToCompany, HasEncryptedRouteKey, SoftDeletes;

    protected $connection = 'tenant';
    protected $table = 'employees';
    protected $fillable = [
        'employee_number',
        'first_name',
        'last_name',
        'email',
        'phone',
        'position',
        'office_id',
        'shift_id',
        'area_id',
        'status',
        'employment_type',
        'work_mode',
        'home_office_days_per_month',
        'hired_on',
        'tracking_starts_on',
        'contract_ends_on',
        'terminated_on',
        'badge_expires_on',
        'salary',
        'salary_period',
    ];
    protected $hidden = [
        'pin_hash',
        'badge_token',
        'salary',
        'employee_number',
    ];
    protected $appends = ['public_id'];
    protected $casts = [
        'status' => EmployeeStatus::class,
        'employment_type' => EmploymentType::class,
        'work_mode' => WorkMode::class,
        'hired_on' => 'date:Y-m-d',
        'tracking_starts_on' => 'date:Y-m-d',
        'contract_ends_on' => 'date:Y-m-d',
        'terminated_on' => 'date:Y-m-d',
        'badge_issued_at' => 'datetime',
        'badge_expires_on' => 'date:Y-m-d',
        'salary' => 'decimal:2',
    ];

    public function office(): BelongsTo{
        return $this->belongsTo(Office::class, 'office_id');
    }

    public function shift(): BelongsTo{
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function area(): BelongsTo{
        return $this->belongsTo(Area::class, 'area_id');
    }

    public function managedAreas(): BelongsToMany{
        return $this->belongsToMany(Area::class, 'area_manager', 'employee_id', 'area_id');
    }

    public function remoteWorkPeriods(): HasMany{
        return $this->hasMany(RemoteWorkPeriod::class, 'employee_id');
    }

    public function attendanceRecords(): HasMany{
        return $this->hasMany(AttendanceRecord::class, 'employee_id');
    }

    public function devices(): HasMany{
        return $this->hasMany(Device::class, 'employee_id');
    }

    public function events(): BelongsToMany{
        return $this->belongsToMany(Event::class, 'event_employee', 'employee_id', 'event_id')
            ->withPivot('response', 'reason', 'responded_at');
    }

    public function announcements(): BelongsToMany{
        return $this->belongsToMany(Announcement::class, 'announcement_employee', 'employee_id', 'announcement_id')->withPivot('read_at');
    }

    /**
     * Primer día en que el sistema cuenta su asistencia: el inicio de registro, o el
     * ingreso si es posterior. null = aún no empieza (nunca ha checado y RH no lo capturó).
     * hired_on solo es la antigüedad: puede ser de años antes de usar el sistema.
     */
    public function trackedSince(): ?Carbon{
        if ($this->tracking_starts_on === null) {
            return null;
        }

        return $this->hired_on?->gt($this->tracking_starts_on) ? $this->hired_on : $this->tracking_starts_on;
    }

    /**
     * Lo primero que pase (checada o justificación de RH) fija el inicio de registro, o lo adelanta.
     * Si es su primer día en el sistema y RH no capturó su ingreso, es nuevo: su antigüedad empieza ahí.
     * Se guarda con save() para que quede en la bitácora.
     */
    public function startTrackingOn(string $date): void{
        $changes = [];
        if ($this->tracking_starts_on === null || $date < $this->tracking_starts_on->toDateString()) {
            $changes['tracking_starts_on'] = $date;
            if ($this->tracking_starts_on === null && $this->hired_on === null) {
                $changes['hired_on'] = $date;
            }
        }

        if ($changes !== []) {
            $this->forceFill($changes)->save();
        }
    }

    /** Desde cuándo trabaja aquí, para sueldo y vacaciones: su ingreso, o si no lo tiene, su inicio de registro. */
    public function employedSince(): ?Carbon{
        return $this->hired_on ?? $this->tracking_starts_on;
    }

    /** Lo que debe tener para poder checar. */
    private const SETUP_FIELDS = ['office_id', 'shift_id', 'area_id', 'employment_type'];

    protected static function booted(): void{
        // Todo alta (formulario, importación, seeder, fábrica) recibe su número interno y su código visible (JASY-0001)
        static::creating(function (Employee $employee): void {
            $employee->employee_number ??= self::nextEmployeeNumber();
            $employee->employee_code ??= (new class { use functions; })->employeeCodeGenerate(app(TenantManager::class)->currentOrFail());
        });

        // Sin organizar queda Inactivo; al completar oficina, turno, área y tipo se activa solo.
        // Solo en esa transición: a quien ya estaba completo y se desactivó a mano no se le toca
        static::saving(function (Employee $employee): void {
            $wasIncomplete = collect(self::SETUP_FIELDS)->contains(fn (string $field) => $employee->getOriginal($field) === null);

            if ($employee->exists && $wasIncomplete && ! $employee->needsSetup() && $employee->status === EmployeeStatus::Inactive) {
                $employee->status = EmployeeStatus::Active;
            }
        });
    }

    // Consecutivo por empresa: 00001, 00002...
    private static function nextEmployeeNumber(): string{
        $next = self::withTrashed()->count() + 1;

        while (self::withTrashed()->where('employee_number', $number = str_pad((string) $next, 5, '0', STR_PAD_LEFT))->exists()) {
            $next++;
        }

        return $number;
    }

    // Identificador cifrado para las URLs; el id numérico no se expone
    protected function publicId(): Attribute{
        return Attribute::make(get: fn (): string => $this->getRouteKey());
    }

    public function fullName(): string{
        return trim("{$this->first_name} {$this->last_name}");
    }

    // Recién importado (carga masiva): sin oficina, turno, área o tipo no puede checar
    /** Sin organizar y no dados de baja: los que aparecen en Organizar empleados. */
    public function scopePendingSetup(Builder $query): void{
        $query->needsSetup()->where('status', '!=', EmployeeStatus::Terminated);
    }

    public function scopeNeedsSetup(Builder $query): void{
        $query->where(fn ($q) => $q->whereNull('office_id')->orWhereNull('shift_id')
            ->orWhereNull('area_id')->orWhereNull('employment_type'));
    }

    public function needsSetup(): bool{
        return ! $this->office_id || ! $this->shift_id || ! $this->area_id || ! $this->employment_type;
    }

    public function isActive(): bool{
        return $this->status === EmployeeStatus::Active;
    }

    public function setPin(string $pin): void{
        $this->pin_hash = Hash::make($pin);
    }

    public function checkPin(string $pin): bool{
        return $this->pin_hash !== null && Hash::check($pin, $this->pin_hash);
    }

    // Token nuevo para el QR de la credencial; el anterior deja de servir
    public function issueBadge(): string{
        $this->badge_token = Str::random(48);
        $this->badge_issued_at = now();

        if ($this->employment_type === EmploymentType::Temporary && $this->badge_expires_on === null) {
            $this->badge_expires_on = $this->contract_ends_on;
        }

        $this->save();

        return $this->badge_token;
    }

    public function badgeIsValid(): bool{
        return $this->badge_token !== null
            && ($this->badge_expires_on === null || $this->badge_expires_on->copy()->endOfDay()->isFuture());
    }

    // Home office permanente o un periodo de home office que cubre esa fecha.
    // Un día especial de la empresa manda: "remote" = todos en casa (p. ej. por
    // una manifestación); "office" = los remotos deben ir a la oficina.
    public function worksRemotelyOn(Carbon $date): bool{
        $special = CompanyDay::forOffice($this->office_id, $date);
        if ($special) {
            return $special->mode === CompanyDay::REMOTE;
        }

        if ($this->work_mode === WorkMode::Remote) {
            return true;
        }

        return $this->remoteWorkPeriods()
            ->whereDate('starts_on', '<=', $date)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $date))
            ->get()
            ->contains(fn (RemoteWorkPeriod $period) => $period->weekdays === null
                || in_array($date->dayOfWeekIso, array_map('intval', $period->weekdays), true));
    }
}
