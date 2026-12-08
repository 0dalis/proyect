<?php

namespace App\Traits;

use App\Enums\AttendanceChannel;
use App\Enums\AudienceType;
use App\Enums\AttendanceStatus;
use App\Enums\AttendanceType;
use App\Enums\CompanyStatus;
use App\Enums\EmployeeStatus;
use App\Enums\Permission;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\Role;
use App\Jobs\RegisterDeferredPunch;
use App\Mail\auth\mailAccesoApp;
use App\Mail\eliminacion\mailDatosEliminados;
use App\Mail\notificacion\mailNotificacionPanel;
use App\Mail\billing\mailPlanBajado;
use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\Area;
use App\Models\AttendanceRecord;
use App\Models\BonusRule;
use App\Models\Company;
use App\Models\Coupon;
use App\Models\CompanyDeletion;
use App\Models\Device;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\Kiosk;
use App\Models\Office;
use App\Models\PanelNotification;
use App\Models\PayrollPeriod;
use App\Models\Plan;
use App\Models\RemoteWorkPeriod;
use App\Models\Shift;
use App\Models\User;
use App\Support\FcmPush;
use App\Tenancy\TenantManager;
use BackedEnum;
use Carbon\CarbonPeriod;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Laravel\Cashier\Cashier;
use Laravel\Sanctum\PersonalAccessToken;
use RuntimeException;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;
use ZipArchive;

/**
 * Lógica que se usa en dos o más lugares (controladores, jobs, middlewares,
 * comandos y Filament). Se usa con `use functions;` o con
 * `(new class { use \App\Traits\functions; })` fuera de una clase propia.
 */
trait functions{

    /** Indicadores de asistencia (reportes, pre-nómina y reglas de bonos). */
    public const SUMMARY_METRICS = [
        'scheduled_days' => 'Días laborables',
        'worked_days' => 'Días trabajados',
        'on_time' => 'Entradas a tiempo',
        'lates' => 'Retardos',
        'unjustified_lates' => 'Retardos sin justificar',
        'absences' => 'Faltas',
        'unjustified_absences' => 'Faltas sin justificar',
        'early_leaves' => 'Salidas anticipadas',
        'minutes_late' => 'Minutos de retardo',
        'excused_days' => 'Días de vacaciones o permiso',
        // Incluidos en excused_days: no son falta, pero se descuentan en pre-nómina
        'unpaid_leave_days' => 'Días de permiso sin goce',
        'holidays' => 'Días festivos',
        'holidays_worked' => 'Festivos trabajados',
        'overtime_minutes' => 'Minutos de tiempo extra',
    ];

    public const PAYROLL_OPERATORS = ['<', '<=', '=', '>=', '>'];

    // =====================================================================
    // Asistencia
    // =====================================================================

    /**
     * Registra entrada o salida para cualquier canal (app, kiosko o manual).
     *
     * @param  array{latitude?: float|null, longitude?: float|null, accuracy?: float|null, device_id?: int|null, kiosk_id?: int|null, photo_path?: string|null, client_uuid?: string|null}  $context
     */
    public function registerAttendance(Employee $employee, AttendanceChannel $channel, array $context = [], ?Carbon $at = null): AttendanceRecord{
        $fail = function (string $message): never {
            throw ValidationException::withMessages(['attendance' => $message]);
        };

        if (! $employee->isActive()) {
            $fail('El empleado no está activo.');
        }

        $company = app(TenantManager::class)->current();
        if ($company && $this->planSeatsIsLocked($company, $employee->id)) {
            $fail($this->planSeatsMessage($company));
        }

        $employee->loadMissing('office', 'shift');
        $office = $employee->office;
        $shift = $employee->shift;

        // Carga masiva: hasta que lo organicen (oficina y turno) no puede checar
        if (! $office || ! $shift) {
            $fail('Este empleado aún no está organizado: le falta oficina o turno. Organízalo en Empleados → Organizar para que pueda checar.');
        }
        $now = ($at ?? now())->copy()->setTimezone($office->timezone);

        $duplicate = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereBetween('recorded_at', [
                $now->copy()->utc()->subMinutes(config('tenancy.duplicate_punch_minutes')),
                $now->copy()->utc()->addMinutes(config('tenancy.duplicate_punch_minutes')),
            ])
            ->latest('recorded_at')
            ->first();
        if ($duplicate) {
            return $duplicate;
        }

        $dayBounds = fn (Carbon $day): array => $this->shiftBoundsFor($shift, $day);

        // A qué jornada pertenece la checada: un turno nocturno que empieza ayer
        // a las 22:00 sigue siendo "la jornada de ayer" a las 05:50 de hoy.
        // Solo cuentan días activos del turno y no festivos, dentro de su ventana:
        // entrada desde early_checkin_minutes antes, salida hasta late_checkout_minutes después.
        $early = $shift->early_checkin_minutes ?? 120;
        $late = $shift->late_checkout_minutes ?? 240;
        $holidays = Holiday::between($now->copy()->subDay(), $now);
        $workDay = fn (Carbon $day) => $shift->isActiveOn($day->dayOfWeekIso) && ! isset($holidays[$day->toDateString()]);

        $candidates = [];
        foreach ([$now->copy(), $now->copy()->subDay()] as $day) {
            [$start, $end] = $dayBounds($day);

            if ($workDay($day) && $now->between($start->copy()->subMinutes($early), $end->copy()->addMinutes($late))) {
                $candidates[] = [$day->toDateString(), $start, $end];
            }
        }

        if ($candidates !== []) {
            // La más reciente (hoy antes que ayer)
            [$workDate, $shiftStart, $shiftEnd] = $candidates[0];
        } elseif ($channel === AttendanceChannel::Manual) {
            // RH puede registrar cualquier día y hora (descanso trabajado, olvidos...)
            [$start, $end] = $dayBounds($now);
            [$workDate, $shiftStart, $shiftEnd] = [$now->toDateString(), $start, $end];
        } else {
            [$start, $end] = $dayBounds($now);
            match (true) {
                ! $workDay($now) => $fail('Hoy no tienes turno asignado. Si vas a trabajar, pide a RH que registre tu asistencia.'),
                $now->lt($start) => $fail(sprintf('Aún no es tu horario. Puedes checar desde las %s.', $start->copy()->subMinutes($early)->format('H:i'))),
                default => $fail(sprintf('Ya pasó el horario para checar (hasta las %s). Pide a RH que registre tu salida.', $end->copy()->addMinutes($late)->format('H:i'))),
            };
        }

        $existing = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', $workDate)
            ->pluck('type')
            ->map(fn ($type) => $type instanceof AttendanceType ? $type : AttendanceType::from($type));

        $type = match (true) {
            ! $existing->contains(AttendanceType::CheckIn) => AttendanceType::CheckIn,
            ! $existing->contains(AttendanceType::CheckOut) => AttendanceType::CheckOut,
            default => $fail('Ya registraste entrada y salida de este turno.'),
        };

        $location = $this->checkGeofence($employee, $channel, $context, $now);

        ['status' => $status, 'minutes_late' => $minutesLate, 'minutes_early' => $minutesEarly, 'overtime_minutes' => $overtimeMinutes]
            = $this->punchMetrics($shift, $type, $shiftStart, $shiftEnd, $now);

        // El kiosko pregunta antes de registrar una salida anticipada (un QR pasado por error)
        if ($status === AttendanceStatus::EarlyLeave && ($context['confirm_early_leave'] ?? null) === false) {
            throw ValidationException::withMessages([
                'early_leave' => sprintf('Aún no es tu hora de salida (%s). ¿Quieres registrarla de todos modos?', $shiftEnd->format('H:i')),
            ]);
        }

        // Aviso de llegada tarde / salida anticipada aprobado antes de checar
        $hasApprovedNotice = fn () => EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', RequestStatus::Approved)
            ->where('type', $type === AttendanceType::CheckIn ? RequestType::LateArrival : RequestType::EarlyDeparture)
            ->whereDate('starts_on', '<=', $workDate)
            ->where(fn ($query) => $query->whereNull('ends_on')->whereDate('starts_on', $workDate)->orWhereDate('ends_on', '>=', $workDate))
            ->exists();

        // Su primera checada (o una manual de antes) marca desde cuándo se cuenta su asistencia
        $employee->startTrackingOn($workDate);

        return AttendanceRecord::query()->create([
            'employee_id' => $employee->id,
            'office_id' => $office->id,
            'shift_id' => $shift->id,
            'work_date' => $workDate,
            'type' => $type,
            'recorded_at' => $now->copy()->utc(),
            'channel' => $channel,
            'status' => $status,
            'minutes_late' => $minutesLate,
            'minutes_early' => $minutesEarly,
            'overtime_minutes' => $overtimeMinutes,
            // Privacidad: las coordenadas del celular solo validan la zona de la oficina (checkGeofence)
            // y no se guardan; queda solo la distancia a la oficina como prueba de la validación.
            'distance_meters' => $location['distance'],
            'geofence_skipped' => $location['skipped'],
            'photo_path' => $context['photo_path'] ?? null,
            'device_id' => $context['device_id'] ?? null,
            'kiosk_id' => $context['kiosk_id'] ?? null,
            'client_uuid' => $context['client_uuid'] ?? null,
            'is_justified' => $status !== AttendanceStatus::OnTime && $hasApprovedNotice(),
        ]);
    }

    /**
     * Entrada y salida de la jornada que empieza ese día, con su horario especial
     * si lo tiene (la salida de un turno nocturno cae al día siguiente).
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function shiftBoundsFor(Shift $shift, Carbon $day): array{
        $schedule = $shift->scheduleFor($day->dayOfWeekIso);
        $start = $day->copy()->setTimeFromTimeString($schedule['starts_at']);
        $end = $day->copy()->setTimeFromTimeString($schedule['ends_at']);

        if ($shift->crossesMidnight($day->dayOfWeekIso)) {
            $end->addDay();
        }

        return [$start, $end];
    }

    /**
     * Estado de una checada contra su jornada: retardo/falta en la entrada,
     * salida anticipada y tiempo extra en la salida.
     *
     * @return array{status: AttendanceStatus, minutes_late: int, minutes_early: int, overtime_minutes: int}
     */
    public function punchMetrics(Shift $shift, AttendanceType $type, Carbon $shiftStart, Carbon $shiftEnd, Carbon $at): array{
        if ($type === AttendanceType::CheckIn) {
            $minutesLate = max(0, (int) floor($shiftStart->diffInMinutes($at, false)));
            $status = match (true) {
                $minutesLate <= $shift->tolerance_minutes => AttendanceStatus::OnTime,
                $minutesLate <= $shift->absence_after_minutes => AttendanceStatus::Late,
                default => AttendanceStatus::Absent,
            };

            return [
                'status' => $status,
                'minutes_late' => $status === AttendanceStatus::OnTime ? 0 : $minutesLate,
                'minutes_early' => 0,
                'overtime_minutes' => 0,
            ];
        }

        $minutesEarly = max(0, (int) floor($at->diffInMinutes($shiftEnd, false)));

        // El sueldo es por día: solo cuenta el tiempo extra después de la salida
        // del turno, en bloques completos (tenancy.overtime_block_minutes)
        $block = max(1, (int) config('tenancy.overtime_block_minutes'));
        $after = max(0, (int) floor($shiftEnd->diffInMinutes($at, false)));

        return [
            'status' => $minutesEarly > ($shift->early_leave_tolerance_minutes ?? 9) ? AttendanceStatus::EarlyLeave : AttendanceStatus::OnTime,
            'minutes_late' => 0,
            'minutes_early' => $minutesEarly,
            'overtime_minutes' => intdiv($after, $block) * $block,
        ];
    }

    /**
     * @return array{distance: float|null, skipped: bool}
     */
    public function checkGeofence(Employee $employee, AttendanceChannel $channel, array $context, Carbon $now): array{
        $fail = function (string $message): never {
            throw ValidationException::withMessages(['attendance' => $message]);
        };

        $office = $employee->office;
        $hasCoordinates = isset($context['latitude'], $context['longitude']);
        $distance = $hasCoordinates && $office->hasLocation()
            ? $this->geoDistance($office->latitude, $office->longitude, $context['latitude'], $context['longitude'])
            : null;

        // El kiosko está físicamente en la oficina: no valida geocerca
        if (in_array($channel, [AttendanceChannel::KioskQr, AttendanceChannel::KioskPin, AttendanceChannel::AppKioskQr, AttendanceChannel::AppKioskPin, AttendanceChannel::Manual], true)) {
            return ['distance' => $distance, 'skipped' => false];
        }

        // Turno sin geocerca (o home office): solo se valida la hora contra el turno
        if (! $employee->shift?->requires_geofence || $employee->worksRemotelyOn($now)) {
            return ['distance' => $distance, 'skipped' => true];
        }

        if (! $office->hasLocation()) {
            $fail('La oficina aún no tiene ubicación configurada. Pide a un administrador que la registre.');
        }

        if (! $hasCoordinates) {
            $fail('Activa la ubicación de tu celular para registrar asistencia.');
        }

        if ($distance > $office->geofence_radius) {
            $fail(sprintf(
                'Estás a %d m de %s. Debes estar a menos de %d m para registrar.',
                round($distance), $office->name, $office->geofence_radius
            ));
        }

        return ['distance' => $distance, 'skipped' => false];
    }

    /**
     * Registra la checada en el momento o, si no se puede responder de
     * inmediato, la encola con su hora real y responde 202:
     * - durante la copia de la empresa a su base dedicada, o
     * - cuando hay demasiadas checadas al mismo tiempo (attendance.max_concurrent_punches).
     *
     * @param  array<string, mixed>  $context
     */
    /** Zona horaria de la empresa actual: "hoy" y los filtros por día se cuentan en ella. */
    public function companyTimezone(): string{
        return app(TenantManager::class)->currentOrFail()->timezone ?: config('app.timezone');
    }

    /** Validación de ?from=&to= (días Y-m-d) para los filtros de fecha de las listas. */
    public static function rangeRules(): array{
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /** Filtra $column (guardada en UTC) a los días from..to de la empresa; cualquiera de los dos puede faltar. */
    public function inRange(Builder $query, string $column, \Illuminate\Http\Request $request): Builder{
        $tz = $this->companyTimezone();

        return $query
            ->when($request->query('from'), fn ($q, $from) => $q->where($column, '>=', Carbon::parse($from, $tz)->startOfDay()->utc()))
            ->when($request->query('to'), fn ($q, $to) => $q->where($column, '<=', Carbon::parse($to, $tz)->endOfDay()->utc()));
    }

    public function registerOrDefer(Employee $employee, AttendanceChannel $channel, array $context): JsonResponse{
        $tenants = app(TenantManager::class);
        $company = $tenants->currentOrFail();
        $who = ['employee' => ['name' => $employee->fullName(), 'employee_code' => $employee->employee_code]];

        $defer = function (string $message) use ($company, $employee, $channel, $context, $who): JsonResponse {
            // Fuera del radio (y sin home office) se rechaza ya, no después de decir "en proceso"
            $this->checkGeofence($employee, $channel, $context, now());

            RegisterDeferredPunch::dispatch($company->id, $employee->id, $channel, $context, now()->toIso8601String());

            return response()->json([...$who, 'deferred' => true, 'message' => $message], 202);
        };

        if ($tenants->isMoving($company)) {
            return $defer('Checada recibida. Se registrará en unos minutos (mantenimiento programado).');
        }

        return Cache::funnel('attendance-punches')
            ->limit((int) config('attendance.max_concurrent_punches'))
            ->releaseAfter(30)
            ->block(0)
            ->then(function () use ($employee, $channel, $context, $who): JsonResponse {
                $record = $this->registerAttendance($employee, $channel, $context);

                return response()->json([...$this->presentPunch($record), ...$who], $record->wasRecentlyCreated ? 201 : 200);
            }, fn () => $defer('Tu registro está en proceso. Se guardará con la hora en que checaste.'));
    }

    /**
     * recorded_at va en UTC (instante exacto); local_time y timezone dicen qué
     * hora era en la oficina (9:00 en Cancún no es el mismo instante que 9:00 en CDMX).
     */
    public function presentPunch(AttendanceRecord $record): array{
        $timezone = $record->loadMissing('office:id,timezone')->office?->timezone ?? config('app.timezone');

        return [
            'id' => $record->id,
            'type' => $record->type->value,
            'type_label' => $record->type->label(),
            'status' => $record->status->value,
            'status_label' => $record->status->label(),
            'minutes_late' => $record->minutes_late,
            'minutes_early' => $record->minutes_early,
            'recorded_at' => $record->recorded_at,
            'local_time' => $record->recorded_at->copy()->setTimezone($timezone)->format('H:i'),
            'timezone' => $timezone,
            'overtime_minutes' => $record->overtime_minutes,
            'work_date' => $record->work_date->toDateString(),
            'is_justified' => $record->is_justified,
            'duplicate' => ! $record->wasRecentlyCreated,
        ];
    }

    /** Quien checa en un kiosko con el QR de su credencial. */
    public function findEmployeeByQr(string $token): Employee{
        $employee = Employee::query()->where('badge_token', $token)->first();

        if (! $employee || ! $employee->badgeIsValid()) {
            throw ValidationException::withMessages(['qr' => 'Credencial no válida o vencida.']);
        }

        return $employee;
    }

    /**
     * El teclado del kiosko es numérico: acepta la parte numérica del código
     * impreso (ALDE-0006 -> 6 o 0006) o el número interno (00006) de las
     * credenciales antiguas, que siguen funcionando.
     *
     * @param  string  $rateKey  Límite de 5 intentos por terminal y número de empleado
     */
    public function findEmployeeByPin(string $employeeNumber, string $pin, string $rateKey): Employee{
        if (RateLimiter::tooManyAttempts($rateKey, 5)) {
            throw ValidationException::withMessages(['pin' => 'Demasiados intentos. Espera un minuto.']);
        }

        $employee = ! preg_match('/^\d+$/', $employeeNumber)
            ? Employee::query()->where('employee_code', strtoupper($employeeNumber))->first()
            : Employee::query()->where(fn ($query) => $query
                ->where('employee_number', $employeeNumber)
                ->orWhere('employee_code', 'like', '%-'.str_pad($employeeNumber, 4, '0', STR_PAD_LEFT)))
                ->first();

        if (! $employee || ! $employee->checkPin($pin)) {
            RateLimiter::hit($rateKey);
            throw ValidationException::withMessages(['pin' => 'Número de empleado o PIN incorrecto.']);
        }

        RateLimiter::clear($rateKey);

        return $employee;
    }

    /** Distancia en metros entre dos coordenadas (fórmula de Haversine). */
    public function geoDistance(float $latitudeA, float $longitudeA, float $latitudeB, float $longitudeB): float{
        $deltaLatitude = deg2rad($latitudeB - $latitudeA);
        $deltaLongitude = deg2rad($longitudeB - $longitudeA);

        $a = sin($deltaLatitude / 2) ** 2
            + cos(deg2rad($latitudeA)) * cos(deg2rad($latitudeB)) * sin($deltaLongitude / 2) ** 2;

        return 6371000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    // =====================================================================
    // Visibilidad: Owner/Admin todos, Gerente los de sus áreas, Empleado solo él
    // =====================================================================

    /**
     * @return Builder<Employee>
     */
    public function visibilityEmployees(User $user): Builder{
        $query = Employee::query();

        return match ($user->primaryRole()) {
            Role::Owner, Role::Admin => $query,
            Role::Manager => $query->whereIn('area_id', ($employee = $user->employee()) ? $employee->managedAreas()->pluck('areas.id')->all() : []),
            Role::Employee => $query->whereKey($user->employee_id ?? 0),
        };
    }

    public function visibilityCanSeeEmployee(User $user, int $employeeId): bool{
        return $this->visibilityEmployees($user)->whereKey($employeeId)->exists();
    }

    // =====================================================================
    // Bitácora
    // =====================================================================

    /**
     * Registra en la bitácora de la empresa activa quién hizo qué.
     *
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    public function logActivity(
        string $action,
        ?Model $subject = null,
        ?string $description = null,
        array $changes = [],
        ?User $actor = null,
        ?int $employeeId = null,
    ): void{
        // Sin empresa conectada no hay bitácora donde escribir
        if (app(TenantManager::class)->current() === null) {
            return;
        }

        // Nombre corto de cada modelo para filtrar en la bitácora
        $subjectTypes = [
            Employee::class => 'employee',
            Office::class => 'office',
            Shift::class => 'shift',
            Area::class => 'area',
            Kiosk::class => 'kiosk',
            Device::class => 'device',
            BonusRule::class => 'bonus_rule',
            EmployeeRequest::class => 'request',
            AttendanceRecord::class => 'attendance',
            RemoteWorkPeriod::class => 'remote_work',
            User::class => 'user',
            Holiday::class => 'holiday',
            PayrollPeriod::class => 'payroll_period',
        ];

        $actor ??= auth()->user() instanceof User ? auth()->user() : null;
        $request = app()->runningInConsole() ? null : request();

        if ($description === null) {
            $verb = match ($action) {
                'created' => 'Creó',
                'updated' => 'Modificó',
                'deleted' => 'Eliminó',
                'downloaded' => 'Descargó',
                default => ucfirst($action),
            };
            $description = $subject ? "{$verb} ".$this->activityLabel($subject) : $verb;
        }

        $employeeId ??= match (true) {
            $subject instanceof Employee => $subject->getKey(),
            $subject instanceof User => $subject->employee_id,
            $subject !== null && $subject->getAttribute('employee_id') !== null => (int) $subject->getAttribute('employee_id'),
            default => null,
        };

        try {
            ActivityLog::query()->create([
                'user_id' => $actor?->id,
                'user_name' => $actor?->name ?? 'Sistema',
                'action' => $action,
                'subject_type' => $subject ? ($subjectTypes[$subject::class] ?? Str::snake(class_basename($subject))) : null,
                'subject_id' => $subject?->getKey(),
                'subject_label' => $subject ? $this->activityLabel($subject) : null,
                'employee_id' => $employeeId,
                'description' => Str::limit($description, 250),
                'changes' => $changes ?: null,
                // No se guarda la IP (decisión de privacidad de la empresa)
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
            ]);
        } catch (Throwable $e) {
            // La bitácora nunca debe romper la operación que se registra
            report($e);
        }
    }

    public function activityLabel(Model $subject): string{
        return match (true) {
            $subject instanceof Employee => $subject->fullName(),
            $subject instanceof User => $subject->name,
            $subject instanceof EmployeeRequest => 'Solicitud #'.$subject->getKey(),
            $subject instanceof AttendanceRecord => 'Checada #'.$subject->getKey(),
            $subject instanceof Device => $subject->name ?: $subject->device_identifier,
            $subject instanceof RemoteWorkPeriod => 'Home office desde '.$subject->starts_on?->format('d/m/Y'),
            default => (string) ($subject->getAttribute('name') ?? class_basename($subject).' #'.$subject->getKey()),
        };
    }

    // =====================================================================
    // Campana del panel
    // =====================================================================

    /** Solicitud nueva: al dueño y a quien puede revisarla. */
    public function notifyRequestSubmitted(EmployeeRequest $request): void{
        $request->loadMissing('employee');
        $name = $request->employee?->fullName() ?? 'Un empleado';
        $typeLabel = match ($request->type) {
            RequestType::Justification => 'justificar una falta o retardo',
            RequestType::LateArrival => 'avisar que llegará tarde',
            RequestType::EarlyDeparture => 'salir antes',
            RequestType::Vacation => 'vacaciones',
            RequestType::Leave => 'permiso con goce',
            RequestType::LeaveUnpaid => 'permiso sin goce',
            RequestType::HomeOffice => 'home office',
        };

        foreach ($this->notifyReviewersOf($request) as $user) {
            $attributes = [
                'body' => $this->notifyPeriod($request).' · '.Str::limit($request->reason, 140),
                'link' => '/panel/solicitudes',
                'subject_type' => 'request',
                'subject_id' => $request->id,
            ];
            $this->notifySend($user, PanelNotification::REQUEST_SUBMITTED, "{$name} pidió ".$typeLabel, $attributes);
            $this->notifyMail($user, "{$name} pidió ".$typeLabel, $attributes, 'Revisar solicitud');
        }
    }

    /** Solicitud revisada: a quien la pidió, con la decisión y el motivo. */
    public function notifyRequestReviewed(EmployeeRequest $request, User $reviewer): void{
        $user = $this->notifyUsersOf([$request->employee_id])->first();

        if (! $user) {
            return;
        }

        $approved = $request->status === RequestStatus::Approved;
        $title = sprintf('%s tu %s', $approved ? 'Aprobaron' : 'Rechazaron', mb_strtolower($request->type->label()));
        $body = $this->notifyPeriod($request).' · Revisó '.$reviewer->name
            .($request->review_notes ? ". Motivo: {$request->review_notes}" : '.');

        $attributes = [
            'body' => $body,
            'link' => '/panel/solicitudes',
            'subject_type' => 'request',
            'subject_id' => $request->id,
        ];
        $this->notifySend($user, $approved ? PanelNotification::REQUEST_APPROVED : PanelNotification::REQUEST_REJECTED, $title, $attributes);
        // Queda constancia en su correo (sobre todo si la rechazaron)
        $this->notifyMail($user, $title, $attributes, 'Ver mis solicitudes');

        // Los revisores ya no tienen nada pendiente con esta solicitud
        $pending = PanelNotification::query()
            ->where('type', PanelNotification::REQUEST_SUBMITTED)
            ->where('subject_type', 'request')
            ->where('subject_id', $request->id)
            ->whereNull('read_at');

        $pending->update(['read_at' => now()]);
    }

    /**
     * Empleados activos de una audiencia (Avisos y Eventos): toda la empresa,
     * áreas, oficinas, empleados o roles.
     *
     * @return list<int>
     */
    public function audienceEmployeeIds(AudienceType $type, array $ids, int $companyId): array{
        $employees = Employee::query()->where('status', EmployeeStatus::Active);
        match ($type) {
            AudienceType::All => null,
            AudienceType::Areas => $employees->whereIn('area_id', $ids),
            AudienceType::Offices => $employees->whereIn('office_id', $ids),
            AudienceType::Employees => $employees->whereIn('id', $ids),
            AudienceType::Roles => $employees->whereIn('id', User::query()
                ->where('company_id', $companyId)
                ->whereNotNull('employee_id')
                ->role(array_values(array_intersect($ids, array_column(Role::cases(), 'value'))))
                ->pluck('employee_id')),
        };

        return $employees->pluck('id')->all();
    }

    /**
     * Aviso publicado: a todos los que lo recibieron según su audiencia, sea cual sea
     * su rol (un admin de RH también es empleado). Solo se excluye a quien lo publicó.
     */
    public function notifyAnnouncementPublished(Announcement $announcement): void{
        $employeeIds = $announcement->recipients()->pluck('employees.id')->all();

        foreach ($this->notifyUsersOf($employeeIds) as $user) {
            if ($user->id === $announcement->author_user_id) {
                continue;
            }

            $this->notifySend($user, PanelNotification::ANNOUNCEMENT, $announcement->title, [
                'body' => Str::limit($announcement->body, 200),
                'link' => '/panel/notificaciones?tab=avisos',
                'subject_type' => 'announcement',
                'subject_id' => $announcement->id,
            ]);
        }
    }

    /**
     * Usuarios que pueden revisar la solicitud: el dueño siempre; los demás
     * con el permiso del tipo (vacaciones u otras) y que vean al empleado.
     *
     * @return Collection<int, User>
     */
    public function notifyReviewersOf(EmployeeRequest $request): Collection{
        $permission = $request->type === RequestType::Vacation ? Permission::VacationsApprove : Permission::RequestsApprove;

        return User::query()
            ->where('company_id', app(TenantManager::class)->currentOrFail()->id)
            ->whereNull('blocked_at')
            ->get()
            ->filter(fn (User $user) => $user->employee_id !== $request->employee_id)
            ->filter(fn (User $user) => $user->is_owner || (
                $user->primaryRole() !== Role::Employee
                && $user->can($permission->value)
                && $this->visibilityCanSeeEmployee($user, $request->employee_id)
            ))
            ->values();
    }

    /**
     * @param  list<int>  $employeeIds
     * @return Collection<int, User>
     */
    protected function notifyUsersOf(array $employeeIds): Collection{
        if ($employeeIds === []) {
            return collect();
        }

        return User::query()
            ->where('company_id', app(TenantManager::class)->currentOrFail()->id)
            ->whereIn('employee_id', $employeeIds)
            ->whereNull('blocked_at')
            ->get();
    }

    protected function notifySend(User $user, string $type, string $title, array $attributes): void{
        PanelNotification::query()->create([
            'user_id' => $user->id,
            'type' => $type,
            'title' => Str::limit($title, 147),
            ...$attributes,
        ]);

        // La misma notificación como push en sus celulares (si Firebase está configurado)
        if (FcmPush::configured()) {
            $tokens = Device::query()
                ->where(fn ($q) => $q->where('user_id', $user->id)->when($user->employee_id, fn ($q) => $q->orWhere('employee_id', $user->employee_id)))
                ->whereNull('revoked_at')
                ->whereNotNull('push_token')
                ->pluck('push_token')
                ->all();
            $body = Str::limit((string) ($attributes['body'] ?? ''), 180);
            $data = ['type' => $type, 'subject_type' => (string) ($attributes['subject_type'] ?? ''), 'subject_id' => (string) ($attributes['subject_id'] ?? '')];
            dispatch(fn () => FcmPush::send($tokens, Str::limit($title, 100), $body, $data))->afterResponse();
        }
    }

    /** Copia por correo de una notificación de la campana. */
    protected function notifyMail(User $user, string $title, array $attributes, string $button): void{
        $this->mailQuietly($user->email, new mailNotificacionPanel((object) [
            'user' => $user,
            'title' => Str::limit($title, 147),
            'body' => (string) ($attributes['body'] ?? ''),
            'url' => rtrim(config('app.frontend_url'), '/').($attributes['link'] ?? '/panel'),
            'button' => $button,
        ]));
    }

    /**
     * Envía un correo al terminar la respuesta; si el SMTP falla solo queda en
     * el log, para que el correo no tumbe la acción que ya se guardó.
     */
    public function mailQuietly(mixed $to, Mailable $mail): void{
        if (blank($to)) {
            return;
        }

        dispatch(function () use ($to, $mail) {
            try {
                Mail::to($to)->send($mail);
            } catch (\Throwable $th) {
                Log::warning('No se pudo enviar un correo', ['mail' => $mail::class, 'error' => $th->getMessage()]);
            }
        })->afterResponse();
    }

    protected function notifyPeriod(EmployeeRequest $request): string{
        $format = fn (Carbon $date) => $date->locale('es')->translatedFormat('j \d\e F');

        if ($request->ends_on && ! $request->ends_on->isSameDay($request->starts_on)) {
            return 'Del '.$format($request->starts_on).' al '.$format($request->ends_on);
        }

        $day = ucfirst($format($request->starts_on));

        return $request->expected_time ? "{$day}, ".substr($request->expected_time, 0, 5) : $day;
    }

    // =====================================================================
    // Resumen de asistencia (reportes, pre-nómina y bonos). Las checadas se
    // guardan en UTC; "hoy" y las horas son las de la oficina del empleado.
    // =====================================================================

    /**
     * @param  Collection<int, Employee>  $employees  con la relación shift cargada
     * @param  array<string, array<string, int>>|null  $perDay  si se pasa, recibe fecha => [on_time, late, absent, excused] de todo el equipo
     * @return array<int, array<string, int>> employee_id => métricas
     */
    public function summaryForEmployees(Collection $employees, Carbon $from, Carbon $to, ?array &$perDay = null): array{
        $tally = function (string $date, string $key) use (&$perDay): void {
            if ($perDay !== null) {
                $perDay[$date][$key] = ($perDay[$date][$key] ?? 0) + 1;
            }
        };
        $to = $to->copy()->min(now()->addDay()->endOfDay());
        $ids = $employees->pluck('id');
        // Puede llegar una colección simple (p. ej. el resumen de un solo empleado)
        EloquentCollection::make($employees->all())->loadMissing('office');
        $holidays = Holiday::between($from, $to);

        $checkOuts = AttendanceRecord::query()
            ->whereIn('employee_id', $ids)
            ->where('type', AttendanceType::CheckOut)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $to)
            ->selectRaw('employee_id, coalesce(sum(overtime_minutes), 0) as overtime')
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');

        $checkIns = AttendanceRecord::query()
            ->whereIn('employee_id', $ids)
            ->where('type', AttendanceType::CheckIn)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $to)
            ->get()
            ->groupBy('employee_id');

        $earlyLeaves = AttendanceRecord::query()
            ->whereIn('employee_id', $ids)
            ->where('status', AttendanceStatus::EarlyLeave)
            ->where('is_justified', false)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $to)
            ->selectRaw('employee_id, count(*) as total')
            ->groupBy('employee_id')
            ->pluck('total', 'employee_id');

        $excused = EmployeeRequest::query()
            ->whereIn('employee_id', $ids)
            ->where('status', RequestStatus::Approved)
            ->whereIn('type', [RequestType::Vacation, RequestType::Leave, RequestType::LeaveUnpaid, RequestType::Justification])
            ->whereDate('starts_on', '<=', $to)
            ->where(fn ($query) => $query->whereNull('ends_on')->whereDate('starts_on', '>=', $from)->orWhereDate('ends_on', '>=', $from))
            ->get()
            ->groupBy('employee_id');

        $result = [];

        foreach ($employees as $employee) {
            // "Hoy" de la oficina del empleado, no del servidor (UTC)
            $timezone = $employee->office?->timezone ?? config('app.timezone');
            $today = now($timezone)->toDateString();

            // Antes de su inicio de registro no hay datos: ni faltas ni nada que contar
            $since = $employee->trackedSince();
            $start = $since && $since->gt($from) ? $since : $from;
            $end = $employee->terminated_on && $employee->terminated_on->lt($to) ? $employee->terminated_on : $to;

            $checkInDays = ($checkIns[$employee->id] ?? collect())->keyBy(fn (AttendanceRecord $record) => $record->work_date->toDateString());
            $excusedDays = $this->summaryExcusedDays($excused[$employee->id] ?? collect());

            $metrics = array_fill_keys(array_keys(self::SUMMARY_METRICS), 0);
            // Desglose de excused_days por tipo, para los reportes (no son métricas de bonos)
            $metrics += ['vacation_days' => 0, 'paid_leave_days' => 0, 'justified_days' => 0];

            if ($since !== null && $start->lte($end)) {
                foreach (CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay()) as $day) {
                    if (! ($employee->shift?->isActiveOn($day->dayOfWeekIso) ?? false)) {
                        continue;
                    }

                    $date = $day->toDateString();
                    $record = $checkInDays[$date] ?? null;

                    // Aún no llega ese día en su oficina
                    if ($date > $today) {
                        continue;
                    }

                    // Festivo: descanso obligatorio; si trabajó, se paga doble adicional
                    if (isset($holidays[$date])) {
                        if ($record === null) {
                            $metrics['holidays']++;

                            continue;
                        }
                        $metrics['holidays_worked']++;
                    }

                    $metrics['scheduled_days']++;

                    if ($record === null) {
                        // Hoy, antes del límite para falta, todavía puede checar: no se cuenta
                        if ($date === $today && now($timezone)->lte($employee->shift->absentAfter($date, $timezone))) {
                            $metrics['scheduled_days']--;
                        } elseif (isset($excusedDays[$date])) {
                            $tally($date, 'excused');
                            $metrics['excused_days']++;
                            match ($excusedDays[$date]) {
                                RequestType::LeaveUnpaid->value => $metrics['unpaid_leave_days']++,
                                RequestType::Vacation->value => $metrics['vacation_days']++,
                                RequestType::Leave->value => $metrics['paid_leave_days']++,
                                default => $metrics['justified_days']++,
                            };
                        } else {
                            $tally($date, 'absent');
                            $metrics['absences']++;
                            $metrics['unjustified_absences']++;
                        }

                        continue;
                    }

                    $metrics['worked_days']++;

                    if ($record->status === AttendanceStatus::OnTime) {
                        $tally($date, 'on_time');
                        $metrics['on_time']++;
                    } elseif ($record->status === AttendanceStatus::Late) {
                        $tally($date, 'late');
                        $metrics['lates']++;
                        $metrics['minutes_late'] += $record->minutes_late;
                        if (! $record->is_justified) {
                            $metrics['unjustified_lates']++;
                        }
                    } elseif ($record->status === AttendanceStatus::Absent) {
                        // Llegó después del límite: estuvo presente, pero cuenta como falta
                        $tally($date, 'absent');
                        $metrics['absences']++;
                        $metrics['minutes_late'] += $record->minutes_late;
                        if (! $record->is_justified) {
                            $metrics['unjustified_absences']++;
                        }
                    }
                }
            }

            $metrics['early_leaves'] = (int) ($earlyLeaves[$employee->id] ?? 0);
            $metrics['overtime_minutes'] = (int) ($checkOuts[$employee->id]->overtime ?? 0);

            $result[$employee->id] = $metrics;
        }

        return $result;
    }

    /**
     * Estado de cada día de un empleado, para gráficas y el reporte individual.
     *
     * status: on_time | late | absent | excused | holiday | rest | pending | not_employed
     *
     * @return list<array<string, mixed>>
     */
    public function summaryDailyStatuses(Employee $employee, Carbon $from, Carbon $to): array{
        $employee->loadMissing('shift', 'office');
        $timezone = $employee->office?->timezone ?? config('app.timezone');
        $today = now($timezone)->toDateString();
        $holidays = Holiday::between($from, $to);

        $records = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $to)
            ->get()
            ->groupBy(fn (AttendanceRecord $record) => $record->work_date->toDateString());

        $excusedRequests = EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('status', RequestStatus::Approved)
            ->whereIn('type', [RequestType::Vacation, RequestType::Leave, RequestType::LeaveUnpaid, RequestType::Justification])
            ->whereDate('starts_on', '<=', $to)
            ->where(fn ($query) => $query->whereNull('ends_on')->whereDate('starts_on', '>=', $from)->orWhereDate('ends_on', '>=', $from))
            ->get();
        $excusedDays = $this->summaryExcusedDays($excusedRequests);

        // Justificaciones de un solo día: el modal del calendario puede quitarlas
        $since = $employee->trackedSince();

        $justifications = $excusedRequests
            ->filter(fn (EmployeeRequest $r) => $r->type === RequestType::Justification && ($r->ends_on === null || $r->ends_on->isSameDay($r->starts_on)))
            ->mapWithKeys(fn (EmployeeRequest $r) => [$r->starts_on->toDateString() => $r->id])
            ->all();

        $days = [];

        foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $day) {
            $date = $day->toDateString();
            $dayRecords = $records[$date] ?? collect();
            $checkIn = $dayRecords->first(fn (AttendanceRecord $r) => $r->type === AttendanceType::CheckIn);
            $checkOut = $dayRecords->first(fn (AttendanceRecord $r) => $r->type === AttendanceType::CheckOut);

            $status = match (true) {
                // Sin inicio de registro (o antes de él) el sistema aún no llevaba su asistencia
                $since === null || $date < $since->toDateString() || ($employee->terminated_on && $day->gt($employee->terminated_on)) => 'not_employed',
                $checkIn !== null => match ($checkIn->status) {
                    AttendanceStatus::OnTime => 'on_time',
                    AttendanceStatus::Late => 'late',
                    default => 'absent',
                },
                isset($holidays[$date]) => 'holiday',
                // Sin turno (recién importado) no hay días laborables
                ! ($employee->shift?->isActiveOn($day->dayOfWeekIso) ?? false) => 'rest',
                isset($excusedDays[$date]) => 'excused',
                // Hoy y ya pasó el límite para falta: aunque checara, entraría como falta
                $date === $today && now($timezone)->gt($employee->shift->absentAfter($date, $timezone)) => 'absent',
                $date >= $today => 'pending',
                default => 'absent',
            };

            $days[] = [
                'date' => $date,
                'status' => $status,
                // Para el modal del día en el calendario: sobre qué checada actuar
                'records' => $dayRecords->sortBy('recorded_at')->map(fn (AttendanceRecord $r) => [
                    'id' => $r->id,
                    'type' => $r->type->value,
                    'time' => $r->recorded_at->copy()->setTimezone($timezone)->format('H:i'),
                    'status' => $r->status->value,
                    'minutes_late' => (int) $r->minutes_late,
                    'minutes_early' => (int) $r->minutes_early,
                    'overtime_minutes' => (int) $r->overtime_minutes,
                    'is_justified' => (bool) $r->is_justified,
                    'channel' => $r->channel->value,
                    'photo_url' => $this->imageUrl('web.asistencia.foto', $r->photo_path, ['record' => $r->id]),
                ])->values()->all(),
                'justification_id' => $justifications[$date] ?? null,
                'justified' => (bool) $checkIn?->is_justified,
                'excused_type' => $excusedDays[$date] ?? null,
                'check_in' => $checkIn?->recorded_at->setTimezone($timezone)->format('H:i'),
                'check_out' => $checkOut?->recorded_at->setTimezone($timezone)->format('H:i'),
                'minutes_late' => (int) ($checkIn?->minutes_late ?? 0),
                'overtime_minutes' => (int) ($checkOut?->overtime_minutes ?? 0),
                'holiday' => $holidays[$date] ?? null,
                // Solo aviso para RH: entró, no checó salida y ya cerró la ventana; no cambia el estado
                'missing_check_out' => $checkIn !== null && $checkOut === null && $employee->shift !== null
                    && now($timezone)->gt($employee->shift->checkoutClosesAt($date, $timezone)),
                // Hoy, sin entrada y ya pasó su hora + tolerancia: el calendario lo marca en amarillo.
                // Sigue 'pending' para métricas; la falta o el retardo se definen al checar o al cerrar el día.
                'overdue' => $status === 'pending' && $date === $today && $employee->shift
                    && now($timezone)->gt(Carbon::parse("{$date} {$employee->shift->scheduleFor($day->dayOfWeekIso)['starts_at']}", $timezone)
                        ->addMinutes((int) $employee->shift->tolerance_minutes)),
            ];
        }

        return $days;
    }

    /**
     * Día => tipo de solicitud aprobada que lo cubre (vacation | leave | justification).
     *
     * @return array<string, string>
     */
    protected function summaryExcusedDays(Collection $requests): array{
        $days = [];

        foreach ($requests as $request) {
            foreach (CarbonPeriod::create($request->starts_on, $request->ends_on ?? $request->starts_on) as $day) {
                $days[$day->toDateString()] = $request->type->value;
            }
        }

        return $days;
    }

    // =====================================================================
    // Vacaciones (art. 76 LFT, reforma 2023): 12 días al primer año, +2 por
    // año hasta 20 en el quinto, después +2 cada 5 años. Por año de servicio.
    // =====================================================================

    /**
     * @return array{years_of_service: int, entitled: int, used: int, pending: int, available: int,
     *   period_from: ?string, period_to: ?string, next_entitlement_on: ?string, hired_on: ?string}
     */
    public function vacationBalance(Employee $employee, ?Carbon $on = null): array{
        $on = ($on ?? now())->copy()->startOfDay();
        // Su ingreso, o si es nuevo sin ingreso capturado, su primer día en el sistema
        $hiredOn = ($employee->employedSince() ?? $employee->created_at)?->copy()->startOfDay();
        $empty = [
            'years_of_service' => 0,
            'entitled' => 0,
            'used' => 0,
            'pending' => 0,
            'available' => 0,
            'period_from' => null,
            'period_to' => null,
            'next_entitlement_on' => null,
            'hired_on' => $hiredOn?->toDateString(),
        ];

        if (! $hiredOn || $hiredOn->gt($on)) {
            return $empty;
        }

        $years = (int) $hiredOn->diffInYears($on);

        // Aún no cumple un año: todavía no tiene vacaciones
        if ($years < 1) {
            return [...$empty, 'next_entitlement_on' => $hiredOn->copy()->addYear()->toDateString()];
        }

        $periodFrom = $hiredOn->copy()->addYears($years);
        $periodTo = $periodFrom->copy()->addYear()->subDay();
        $entitled = $this->vacationDaysFor($years);

        $requests = EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('type', RequestType::Vacation)
            ->whereIn('status', [RequestStatus::Approved, RequestStatus::Pending])
            ->whereDate('starts_on', '<=', $periodTo)
            ->whereDate('ends_on', '>=', $periodFrom)
            ->get();

        $used = 0;
        $pending = 0;

        foreach ($requests as $request) {
            $days = $this->vacationWorkingDays($employee, $request->starts_on->max($periodFrom), $request->ends_on->min($periodTo));
            $request->status === RequestStatus::Approved ? $used += $days : $pending += $days;
        }

        return [
            'years_of_service' => $years,
            'entitled' => $entitled,
            'used' => $used,
            'pending' => $pending,
            'available' => max(0, $entitled - $used - $pending),
            'period_from' => $periodFrom->toDateString(),
            'period_to' => $periodTo->toDateString(),
            'next_entitlement_on' => $periodTo->copy()->addDay()->toDateString(),
            'hired_on' => $hiredOn->toDateString(),
        ];
    }

    /** Días de vacaciones por años cumplidos. */
    public function vacationDaysFor(int $years): int{
        return match (true) {
            $years < 1 => 0,
            $years <= 5 => 12 + ($years - 1) * 2,
            default => 22 + intdiv($years - 6, 5) * 2,
        };
    }

    /** Días laborables de home office del mes de $month ya pedidos (aprobados o pendientes). */
    public function homeOfficeDaysUsed(Employee $employee, Carbon $month): int{
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();

        return EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('type', RequestType::HomeOffice)
            ->whereIn('status', [RequestStatus::Pending, RequestStatus::Approved])
            ->whereDate('starts_on', '<=', $to)
            ->whereDate('starts_on', '>=', $from)
            ->get()
            ->sum(fn (EmployeeRequest $r) => $this->vacationWorkingDays($employee, $r->starts_on, $r->ends_on ?? $r->starts_on));
    }

    /** Días del rango que el empleado trabajaría: activos en su turno y no festivos. */
    public function vacationWorkingDays(Employee $employee, Carbon $from, Carbon $to): int{
        if ($from->gt($to)) {
            return 0;
        }

        $employee->loadMissing('shift');
        $holidays = Holiday::between($from, $to);
        $days = 0;

        foreach (CarbonPeriod::create($from->copy()->startOfDay(), $to->copy()->startOfDay()) as $day) {
            if (($employee->shift?->isActiveOn($day->dayOfWeekIso) ?? false) && ! isset($holidays[$day->toDateString()])) {
                $days++;
            }
        }

        return $days;
    }

    // =====================================================================
    // Acceso: login web/app, sesiones de la app y usuario de la app del empleado
    // =====================================================================

    /**
     * Reglas para entrar, comunes al panel web y a la app. Devuelve la
     * respuesta de rechazo o null si puede entrar (y deja conectada la base de
     * la empresa, salvo mientras elige plan).
     */
    public function checkLoginAccess(User $user): ?JsonResponse{
        if (! $user->hasVerifiedEmail()) {
            return response()->json([
                'message' => 'Aún no confirmas tu correo. Revisa tu bandeja de entrada.',
                'code' => 'email_not_verified',
            ], 403);
        }

        if ($user->isBlocked()) {
            return response()->json(['message' => 'Tu acceso fue desactivado.', 'code' => 'user_blocked'], 403);
        }

        // Solo entra quien tenga empresa activa. El dueño también entra mientras elige plan
        $company = $user->company;
        if (! ($company->status === CompanyStatus::Onboarding && $user->is_owner)) {
            if ($company->status === CompanyStatus::DeletionPending) {
                return response()->json([
                    'message' => 'Tu empresa pidió eliminar sus datos de AsistControl. El acceso está cerrado.',
                    'code' => 'company_deleted',
                ], 403);
            }

            if (! $company->status->canOperate()) {
                return response()->json([
                    'message' => 'La cuenta de tu empresa no está activa: '.$company->status->label().'.',
                    'code' => 'company_inactive',
                ], 403);
            }
        }

        // Mientras elige plan la empresa aún no tiene base de datos
        if ($user->company->status === CompanyStatus::Onboarding) {
            return null;
        }

        app(TenantManager::class)->connect($user->company);

        if ($this->planSeatsUserIsLocked($user)) {
            return response()->json([
                'message' => 'Tu empresa superó el límite de empleados de su plan y tu acceso quedó en pausa. Contacta a tu empresa.',
                'code' => 'employee_locked',
            ], 403);
        }

        return null;
    }

    /**
     * Login de la app: cada sesión es un celular ligado a su token de Sanctum.
     * Máximo 2 celulares con sesión abierta; para entrar en uno más debe cerrar
     * otro o aceptar que se cierre el más antiguo (replace_oldest).
     *
     * @param  array{device_identifier: string, device_name?: ?string, platform?: ?string, public_key: string, push_token?: ?string}  $data
     * @return string Token en texto plano para el celular
     */
    public function openAppSession(User $user, array $data, bool $replaceOldest = false): string{
        $maxDevices = 2;

        if (openssl_pkey_get_public($data['public_key']) === false) {
            throw ValidationException::withMessages(['public_key' => 'La llave pública del celular no es válida.']);
        }

        // También los celulares que se registraron antes por empleado (sin user_id)
        $existing = Device::query()
            ->where('device_identifier', $data['device_identifier'])
            ->where(fn ($query) => $query
                ->where('user_id', $user->id)
                ->when($user->employee_id, fn ($query, $employeeId) => $query->orWhere('employee_id', $employeeId)))
            ->first();

        if ($existing?->revoked_at) {
            throw new HttpResponseException(response()->json([
                'message' => 'Tu empresa desactivó este celular. Pide que lo vuelvan a autorizar.',
                'code' => 'device_revoked',
            ], 403));
        }

        $others = Device::query()
            ->where('user_id', $user->id)
            ->where('device_identifier', '!=', $data['device_identifier'])
            ->whereNotNull('token_id')
            ->whereNull('revoked_at')
            ->get();

        // Un celular sin usar más de app_idle_days ya no tiene sesión: libera su lugar
        $activeTokens = PersonalAccessToken::query()->whereKey($others->pluck('token_id'))->get()
            ->reject(fn (PersonalAccessToken $token) => $this->appSessionIsIdle($token))
            ->modelKeys();
        [$active, $idle] = $others->partition(fn (Device $device) => in_array($device->token_id, $activeTokens, true));
        $idle->each(fn (Device $device) => $this->closeAppSession($device, 'Sesión cerrada por inactividad en el celular'));

        $others = $active
            ->sortBy(fn (Device $device) => $device->last_used_at ?? $device->created_at)
            ->values();

        if ($others->count() >= $maxDevices) {
            if (! $replaceOldest) {
                throw new HttpResponseException(response()->json([
                    'message' => 'Tienes tu sesión abierta en '.$maxDevices.' dispositivos. Cierra sesión en alguno para continuar, o continúa aquí y se cerrará la del más antiguo.',
                    'code' => 'device_limit',
                    'devices' => $others->map(fn (Device $device) => [
                        'name' => $device->name,
                        'platform' => $device->platform,
                        'last_used_at' => $device->last_used_at ?? $device->created_at,
                    ]),
                ], 409));
            }

            // Se cierran los más antiguos hasta dejar lugar para este
            foreach ($others->take($others->count() - $maxDevices + 1) as $oldest) {
                $this->closeAppSession($oldest, 'Sesión cerrada al entrar en otro celular');
            }
        }

        // Mismo celular que vuelve a entrar: su token anterior deja de valer
        if ($existing?->token_id) {
            PersonalAccessToken::query()->whereKey($existing->token_id)->delete();
        }

        $token = $user->createToken($data['device_name'] ?? 'app', ['app']);

        $device = $existing ?? new Device([
            'device_identifier' => $data['device_identifier'],
        ]);
        $device->fill([
            'employee_id' => $user->employee_id,
            'name' => $data['device_name'] ?? null,
            'platform' => $data['platform'] ?? null,
            'public_key' => $data['public_key'],
            'push_token' => $data['push_token'] ?? null,
        ]);
        $device->forceFill([
            'user_id' => $user->id,
            'token_id' => $token->accessToken->getKey(),
            'approved_at' => $device->approved_at ?? now(),
            'last_used_at' => now(),
        ])->save();

        $this->logActivity('device_login', $device, 'Inició sesión en el celular '.($device->name ?? $device->device_identifier), actor: $user);

        return $token->plainTextToken;
    }

    /**
     * La sesión de la app se cierra tras app_idle_days sin ninguna petición
     * (Sanctum actualiza last_used_at en cada una).
     */
    public function appSessionIsIdle(PersonalAccessToken $token): bool{
        return ($token->last_used_at ?? $token->created_at)->lt(now()->subDays(config('sanctum.app_idle_days')));
    }

    /** Cierra la sesión de un celular: borra su token y el registro del celular. */
    public function closeAppSession(Device $device, string $description = 'Cerró sesión en el celular'): void{
        if ($device->token_id) {
            PersonalAccessToken::query()->whereKey($device->token_id)->delete();
        }

        $this->logActivity('device_logout', $device, $description.' '.($device->name ?? $device->device_identifier));
        $device->delete();
    }

    /**
     * Activa la app del empleado: crea su usuario (o lo reactiva) y le envía
     * el código de la empresa y una contraseña temporal.
     */
    public function enableAppAccess(Employee $employee, string $email): User{
        $company = app(TenantManager::class)->currentOrFail();
        $user = $this->appAccessUserOf($employee);

        $taken = User::query()
            ->where('email', $email)
            ->when($user, fn ($query) => $query->whereKeyNot($user->id))
            ->exists();
        if ($taken) {
            throw ValidationException::withMessages(['email' => 'Ese correo ya tiene una cuenta en AsistControl.']);
        }

        if ($user) {
            $emailChanged = strcasecmp($user->email, $email) !== 0;
            $wasOff = ! $user->app_access;
            $user->forceFill(['email' => $email, 'app_access' => true])->save();

            // Correo nuevo: las credenciales viajan a la nueva dirección
            if ($emailChanged) {
                $this->appAccessSendCredentials($user);
            }

            if ($wasOff || $emailChanged) {
                $this->logActivity('access_changed', $user, "Activó la app de {$employee->fullName()} ({$email})", employeeId: $employee->id);
            }

            return $user;
        }

        $user = User::query()->create([
            'company_id' => $company->id,
            'employee_id' => $employee->id,
            'name' => $employee->fullName(),
            'email' => $email,
            'password' => Str::password(32),
            'app_access' => true,
            'web_access' => true,
        ]);
        $user->markEmailAsVerified();
        $user->assignRole(Role::Employee->value);

        $this->appAccessSendCredentials($user);
        $this->logActivity('access_changed', $user, "Dio acceso a la app a {$employee->fullName()} ({$email})", employeeId: $employee->id);

        return $user;
    }

    /**
     * Apaga la app: la cuenta (y sus roles) se conserva para volver a activarla.
     * Sigue pudiendo checar en el kiosko con su PIN o credencial.
     */
    public function disableAppAccess(Employee $employee): void{
        $user = $this->appAccessUserOf($employee);

        if (! $user || ! $user->app_access) {
            return;
        }

        $user->forceFill(['app_access' => false])->save();
        $user->tokens()->delete();
        DB::connection('central')->table('sessions')->where('user_id', $user->id)->delete();
        Device::query()->where('employee_id', $employee->id)->whereNull('revoked_at')->update(['revoked_at' => now()]);

        $this->logActivity('access_changed', $user, "Quitó la app a {$employee->fullName()}", employeeId: $employee->id);
    }

    /** Nueva contraseña temporal (por ejemplo, si el empleado perdió el correo). */
    public function resendAppAccess(Employee $employee): void{
        $user = $this->appAccessUserOf($employee);

        if (! $user || ! $user->app_access) {
            throw ValidationException::withMessages(['app_access' => 'Este empleado no tiene la app activada.']);
        }

        $this->appAccessSendCredentials($user);
        $this->logActivity('access_changed', $user, "Reenvió el acceso a la app a {$employee->fullName()}", employeeId: $employee->id);
    }

    public function appAccessUserOf(Employee $employee): ?User{
        return User::query()
            ->where('company_id', $employee->company_id)
            ->where('employee_id', $employee->id)
            ->first();
    }

    protected function appAccessSendCredentials(User $user): void{
        // Fácil de dictar o copiar: 10 caracteres sin símbolos ambiguos
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $temporary = '';
        for ($i = 0; $i < 10; $i++) {
            $temporary .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        $user->forceFill(['password' => $temporary, 'must_change_password' => true])->save();
        $user->tokens()->delete();

        Mail::to($user->email)->send(new mailAccesoApp((object) [
            'company' => app(TenantManager::class)->currentOrFail(),
            'temporaryPassword' => $temporary,
            'user' => $user,
        ]));
    }

    // =====================================================================
    // Imágenes en el disco privado: {carpeta}/{empresa}/{uuid}.{ext}
    // =====================================================================

    /** Guarda la imagen nueva y borra la anterior. Devuelve la ruta relativa. */
    public function storeImage(UploadedFile $file, int $companyId, string $folder, ?string $current = null): string{
        $this->deleteImage($current);

        $extension = strtolower($file->getClientOriginalExtension() ?: (string) $file->extension());
        $path = sprintf('%s/%d/%s.%s', $folder, $companyId, Str::uuid(), $extension);

        Storage::disk('local')->put($path, (string) file_get_contents($file->getRealPath()));

        return $path;
    }

    /** Borra solo si la ruta parece una de las nuestras. */
    public function deleteImage(?string $path): void{
        if (! $this->imageIsSafe($path)) {
            return;
        }

        Storage::disk('local')->delete($path);
    }

    /** Ruta absoluta en disco: la usa dompdf, que no lee del disco privado por HTTP. */
    public function imageAbsolutePath(?string $path): ?string{
        if (! $this->imageIsSafe($path)) {
            return null;
        }

        return Storage::disk('local')->path($path);
    }

    /** Bytes + tipo correcto y caché privada. El cliente agrega ?v={uuid} al subir. */
    public function imageResponse(?string $path): ?Response{
        if (! $this->imageIsSafe($path)) {
            return null;
        }

        $disk = Storage::disk('local');

        if (! $disk->exists($path)) {
            return null;
        }

        $mimeTypes = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif', 'pdf' => 'application/pdf'];

        return response($disk->get($path), 200, [
            'Content-Type' => $mimeTypes[strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? 'application/octet-stream',
            'Content-Disposition' => 'inline',
            // Private: no lo guardamos en cachés compartidas
            'Cache-Control' => 'private, max-age=604800',
        ]);
    }

    /** URL relativa con ?v={uuid} para invalidar la caché del navegador; null si no hay imagen. */
    public function imageUrl(string $routeName, ?string $path, array $parameters = []): ?string{
        if (! $path) {
            return null;
        }

        return route($routeName, [...$parameters, 'v' => basename($path)], false);
    }

    protected function imageIsSafe(?string $path): bool{
        if (! $path || $path === '' || str_contains($path, '..')) {
            return false;
        }

        return in_array(explode('/', $path)[0], ['avatars', 'logos', 'photos', 'attendance', 'exports', 'attachments', 'events'], true);
    }

    // =====================================================================
    // Varios
    // =====================================================================

    /**
     * Inyección de fórmulas: un texto que empieza con = + - @ (o tab/retorno) Excel lo
     * ejecuta al abrir el CSV. Se le antepone un apóstrofo para que quede como texto.
     * Los números (sueldos, descuentos negativos) no se tocan.
     *
     * @param  list<scalar|null>  $row
     * @return list<scalar|null>
     */
    public function csvSafeRow(array $row): array{
        return array_map(
            fn ($value) => is_string($value) && preg_match('/^[=+\-@\x09\x0D]/', $value) === 1 ? "'".$value : $value,
            $row,
        );
    }

    /**
     * CSV con BOM UTF-8 para que Excel muestre bien los acentos.
     *
     * @param  list<string>  $headers
     * @param  iterable<list<scalar|null>>  $rows
     */
    public function csvDownload(string $filename, array $headers, iterable $rows): StreamedResponse{
        return response()->streamDownload(function () use ($headers, $rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);

            foreach ($rows as $row) {
                fputcsv($out, $this->csvSafeRow($row));
            }

            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Google reCAPTCHA v3 configurado. */
    public function recaptchaEnabled(): bool{
        return filled(config('services.recaptcha.secret_key'));
    }

    public function recaptchaSiteKey(): ?string{
        return $this->recaptchaEnabled() ? config('services.recaptcha.site_key') : null;
    }

    /** Valida el token de reCAPTCHA v3 contra Google (acción y puntaje mínimo). */
    public function verifyRecaptcha(?string $token, string $action, ?string $ip = null): bool{
        if (! $this->recaptchaEnabled()) {
            // En producción, sin claves no se deja pasar a nadie
            return ! app()->isProduction();
        }

        if (blank($token)) {
            return false;
        }

        try {
            $result = Http::asForm()->timeout(5)->post('https://www.google.com/recaptcha/api/siteverify', array_filter([
                'secret' => config('services.recaptcha.secret_key'),
                'response' => $token,
                'remoteip' => $ip,
            ]))->json();
        } catch (Throwable $e) {
            Log::warning('reCAPTCHA no respondió', ['error' => $e->getMessage()]);

            return false;
        }

        return ($result['success'] ?? false)
            && ($result['action'] ?? null) === $action
            && (float) ($result['score'] ?? 0) >= (float) config('services.recaptcha.min_score');
    }

    /**
     * Lugares del plan: si hay más empleados activos de los que permite, solo
     * los primeros (por alta) se pueden usar. Requiere la empresa conectada.
     *
     * @return list<int>
     */
    public function planSeatsLockedEmployeeIds(Company $company): array{
        return Employee::query()
            ->where('status', EmployeeStatus::Active)
            ->orderBy('id')
            ->pluck('id')
            ->slice($company->employeeLimit())
            ->values()
            ->all();
    }

    /** Una sola consulta: corre en cada petición. */
    public function planSeatsIsLocked(Company $company, int $employeeId): bool{
        return Employee::query()
            ->where('status', EmployeeStatus::Active)
            ->where('id', '<', $employeeId)
            ->count() >= $company->employeeLimit();
    }

    /** El dueño nunca se bloquea; los demás, si su empleado quedó fuera del plan. */
    public function planSeatsUserIsLocked(User $user): bool{
        return ! $user->is_owner
            && $user->employee_id !== null
            && $this->planSeatsIsLocked($user->company, $user->employee_id);
    }

    public function planSeatsMessage(Company $company): string{
        return "Este empleado está fuera del límite de tu plan ({$company->employeeLimit()} empleados). "
            .$company->upgradeHint('employees');
    }

    /** exists en la BD de la empresa, limitado a la empresa activa (las bases pueden ser compartidas). */
    public function tenantExists(string $table, string $column = 'id'): Exists{
        return Rule::exists("tenant.{$table}", $column)->where('company_id', app(TenantManager::class)->currentOrFail()->id);
    }

    public function tenantUnique(string $table, string $column): Unique{
        return Rule::unique("tenant.{$table}", $column)->where('company_id', app(TenantManager::class)->currentOrFail()->id);
    }

    /** Id cifrado y apto para URL ("+" → "-", "/" → "_"). */
    public function encryptedIdEncode(int|string $id): string{
        return strtr(Crypt::encryptString((string) $id), ['+' => '-', '/' => '_']);
    }

    public function encryptedIdDecode(string $value): ?string{
        try {
            return Crypt::decryptString(strtr($value, ['-' => '+', '_' => '/']));
        } catch (Throwable) {
            // Token alterado, vencido o de otra APP_KEY
            return null;
        }
    }

    /**
     * Prefijo del código del empleado: dos letras por palabra hasta 4
     * ("Almacenes Demo" -> ALDE); una sola palabra se toma entera hasta 4.
     * Sin letras usa el código de la empresa y, al final, EMPR.
     */
    public function employeeCodePrefix(string $companyName, ?string $fallback = null): string{
        $lettersOf = function (string $value): string {
            $words = preg_split('/[^A-Za-z]+/', Str::ascii($value), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            $letters = '';

            foreach ($words as $word) {
                $letters .= mb_substr($word, 0, 2);
                if (mb_strlen($letters) >= 4) {
                    break;
                }
            }

            if (count($words) === 1) {
                $letters = mb_substr($words[0], 0, 4);
            }

            return strtoupper($letters);
        };

        $letters = $lettersOf($companyName);
        if ($letters === '') {
            $letters = $lettersOf((string) $fallback);
        }
        if ($letters === '') {
            $letters = 'EMPR';
        }

        return str_pad(mb_substr($letters, 0, 4), 4, 'X');
    }

    /**
     * Letras que usa la empresa en los códigos. Si aún no las eligió, se toman de sus
     * códigos actuales (o del nombre si no tiene empleados) y se guardan: así renombrar
     * la empresa no cambia el prefijo de los nuevos. Requiere la base de la empresa conectada.
     */
    public function employeeCodePrefixFor(Company $company): string{
        if ($company->employee_code_prefix) {
            return $company->employee_code_prefix;
        }

        $latest = Employee::withTrashed()->where('company_id', $company->id)
            ->whereNotNull('employee_code')->latest('id')->value('employee_code');
        $prefix = $latest && str_contains($latest, '-')
            ? strstr($latest, '-', true)
            : $this->employeeCodePrefix($company->name, $company->code);

        $company->forceFill(['employee_code_prefix' => $prefix])->save();

        return $prefix;
    }

    /**
     * Siguiente código libre (PREFIJO-0001...); cuenta a los dados de baja. El número
     * sigue la secuencia de la empresa sin importar las letras, para que nunca se
     * repita: el kiosko identifica al empleado solo con las cifras.
     */
    public function employeeCodeGenerate(Company $company): string{
        $prefix = $this->employeeCodePrefixFor($company);

        $numbers = Employee::withTrashed()
            ->where('company_id', $company->id)
            ->whereNotNull('employee_code')
            ->pluck('employee_code')
            ->map(fn (string $code): int => (int) substr((string) strrchr($code, '-'), 1));

        $next = 1 + (int) $numbers->max();
        while ($numbers->contains($next)) {
            $next++;
        }

        return sprintf('%s-%04d', $prefix, $next);
    }

    /**
     * Cambia las letras de todos los códigos (incluidos los dados de baja) y deja igual
     * el número: JASY-0005 sigue tecleando 0005 en el kiosko y su QR no cambia.
     *
     * @throws ValidationException si dos empleados comparten número (códigos de antes con otras letras)
     */
    public function employeeCodeChangePrefix(Company $company, string $prefix): void{
        $prefix = strtoupper($prefix);

        $duplicated = Employee::withTrashed()
            ->where('company_id', $company->id)
            ->whereNotNull('employee_code')
            ->pluck('employee_code')
            ->groupBy(fn (string $code): int => (int) substr((string) strrchr($code, '-'), 1))
            ->filter(fn (Collection $codes) => $codes->count() > 1)
            ->flatten();
        if ($duplicated->isNotEmpty()) {
            throw ValidationException::withMessages(['employee_code_prefix' => 'Hay códigos con el mismo número ('
                .$duplicated->take(4)->implode(', ').'). Escribe a soporte para ordenarlos antes de cambiar las letras.']);
        }

        DB::connection('tenant')->transaction(function () use ($company, $prefix) {
            Employee::withTrashed()
                ->where('company_id', $company->id)
                ->whereNotNull('employee_code')
                ->update(['employee_code' => DB::raw("CONCAT(".DB::connection('tenant')->getPdo()->quote($prefix).", SUBSTRING(employee_code, LOCATE('-', employee_code)))")]);
        });

        $company->forceFill(['employee_code_prefix' => $prefix])->save();
    }

    // =====================================================================
    // Pre-nómina: sueldo diario, faltas, tiempo extra (9 h/semana al doble,
    // el resto al triple), festivos trabajados (doble) y bonos. Sin impuestos.
    // =====================================================================

    /**
     * @param  Collection<int, Employee>  $employees
     * @param  Collection<int, BonusRule>  $rules  vacía si el módulo de bonos está apagado
     * @return list<array<string, mixed>>
     */
    public function payrollCalculate(Collection $employees, Carbon $from, Carbon $to, Collection $rules, bool $includeSalary = true): array{
        $doubleOvertimePerWeek = 9 * 60;
        $daysPerSalaryPeriod = ['daily' => 1, 'weekly' => 7, 'biweekly' => 15, 'monthly' => 30];

        $metrics = $this->summaryForEmployees($employees, $from, $to);
        $periodDays = (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
        // Séptimo día proporcional (LFT art. 69): cada falta injustificada descuenta además 1/6 de día
        $deductSeventhDay = (bool) app(TenantManager::class)->current()?->deduct_seventh_day;

        // Bonos y prestaciones se revisan por su ventana de calendario (semana,
        // quincena, mes) y se pagan en la pre-nómina donde termina la ventana.
        // Las métricas de cada ventana se calculan una sola vez para todos.
        $windowMetrics = [];
        $metricsForWindow = function (array $window) use (&$windowMetrics, $employees): array {
            $key = $window[0]->toDateString().'|'.$window[1]->toDateString();

            return $windowMetrics[$key] ??= $this->summaryForEmployees($employees, $window[0], $window[1]->copy()->endOfDay());
        };
        $rulesWithWindows = $rules->map(fn (BonusRule $rule) => [$rule, $this->bonusWindows($rule->period, $from, $to)]);
        $windowHolidays = [];
        $coverageFor = function (Employee $employee, array $window) use (&$windowHolidays): array {
            $key = $window[0]->toDateString().'|'.$window[1]->toDateString();

            return $this->windowCoverage($employee, $window[0], $window[1], $windowHolidays[$key] ??= Holiday::between($window[0], $window[1]));
        };
        // Para "requiere ganar X" se buscan también las reglas pausadas: siguen siendo requisito
        $allRules = $rules->isEmpty() ? collect() : BonusRule::query()->get()->keyBy('id');

        // Minutos extra de cada empleado por semana (lunes a domingo)
        $overtimeByWeek = [];
        AttendanceRecord::query()
            ->whereIn('employee_id', $employees->pluck('id')->all())
            ->where('type', AttendanceType::CheckOut)
            ->where('overtime_minutes', '>', 0)
            ->whereDate('work_date', '>=', $from)
            ->whereDate('work_date', '<=', $to)
            ->get(['employee_id', 'work_date', 'overtime_minutes'])
            ->each(function (AttendanceRecord $record) use (&$overtimeByWeek) {
                $week = $record->work_date->format('o-W');
                $overtimeByWeek[$record->employee_id][$week] = ($overtimeByWeek[$record->employee_id][$week] ?? 0) + $record->overtime_minutes;
            });

        return $employees->map(function (Employee $employee) use ($from, $to, $metrics, $periodDays, $rulesWithWindows, $allRules, $metricsForWindow, $coverageFor, $deductSeventhDay, $includeSalary, $overtimeByWeek, $doubleOvertimePerWeek, $daysPerSalaryPeriod) {
            $employeeMetrics = $metrics[$employee->id];
            $since = $employee->trackedSince();
            $employedSince = $employee->employedSince();

            // Sin ningún día con datos en el periodo (nunca ha checado o empezó después):
            // no se calcula nada; RH lo revisa antes de pagar
            if ($since === null || $since->gt($to) || ($employee->terminated_on && $employee->terminated_on->lt($from))) {
                return $this->payrollEmptyRow($employee, $employeeMetrics, $includeSalary);
            }

            $dailyRate = 0.0;
            $hourlyRate = 0.0;
            if ($includeSalary) {
                $days = $daysPerSalaryPeriod[$employee->salary_period ?? ''] ?? null;
                $dailyRate = (! $employee->salary || ! $days) ? 0.0 : (float) $employee->salary / $days;

                // Valor de la hora extra: sueldo diario entre el promedio de horas de su jornada
                $shift = $employee->shift;
                $hours = $shift && count($shift->weekdays) > 0
                    ? $shift->weeklyMinutes() / count($shift->weekdays) / 60
                    : ($shift?->scheduledMinutes() ?? 480) / 60;
                $hourlyRate = $hours > 0 ? $dailyRate / $hours : 0.0;
            }

            // Días del periodo en que ya trabajaba aquí (alta a media quincena o baja), por sueldo
            // diario, menos las faltas sin justificar. Quien entró después del periodo queda en 0.
            // Nunca montos fijos por falta o retardo: serían multas (LFT art. 107).
            // Inicio del empleo: su ingreso; si es nuevo sin ingreso capturado, su primer día en el sistema
            $employedFrom = $employedSince && $employedSince->gt($from) ? $employedSince->copy()->startOfDay() : $from->copy()->startOfDay();
            $employedTo = $employee->terminated_on && $employee->terminated_on->lt($to) ? $employee->terminated_on->copy()->startOfDay() : $to->copy()->startOfDay();
            $employedDays = $employedFrom->lte($employedTo) ? (int) $employedFrom->diffInDays($employedTo) + 1 : 0;
            $base = round($dailyRate * min($employedDays, $periodDays), 2);
            // Días pagados de antes de que el sistema tuviera datos suyos (empleado antiguo, empresa recién llegada)
            $unverifiedDays = $since->gt($employedFrom) ? min($employedDays, (int) $employedFrom->diffInDays($since->copy()->startOfDay())) : 0;
            $seventhDay = $deductSeventhDay ? round($dailyRate / 6 * $employeeMetrics['unjustified_absences'], 2) : 0.0;
            // Permiso sin goce: se descuenta el día, sin séptimo día (no es falta)
            $deductions = round($dailyRate * ($employeeMetrics['unjustified_absences'] + $employeeMetrics['unpaid_leave_days']) + $seventhDay, 2);

            $doubleMinutes = 0;
            $tripleMinutes = 0;
            foreach ($overtimeByWeek[$employee->id] ?? [] as $minutes) {
                $doubleMinutes += min($minutes, $doubleOvertimePerWeek);
                $tripleMinutes += max(0, $minutes - $doubleOvertimePerWeek);
            }
            $overtimePay = round($hourlyRate * ($doubleMinutes / 60 * 2 + $tripleMinutes / 60 * 3), 2);
            $holidayPay = round($dailyRate * 2 * $employeeMetrics['holidays_worked'], 2);

            // Cada regla suma lo ganado en todas sus ventanas que terminan en el rango
            // (p. ej. un bono semanal en una quincena puede pagarse dos veces)
            $earned = collect();
            foreach ($rulesWithWindows as [$rule, $windows]) {
                if (! $rule->appliesTo($employee->id)) {
                    continue;
                }

                $amount = 0.0;
                $won = 0;
                $partial = null;
                foreach ($windows as $window) {
                    // Solo los días laborables con datos (entre su inicio de registro y su baja)
                    ['covered' => $covered, 'total' => $total] = $coverageFor($employee, $window);
                    if ($covered === 0 || $total === 0 || ($covered < $total && $rule->partial_period === BonusRule::PARTIAL_NONE)) {
                        continue;
                    }
                    $windowDays = (int) $window[0]->diffInDays($window[1]) + 1;
                    $value = $this->payrollRuleAmount($rule, $allRules, $this->payrollProratedMetrics($metricsForWindow($window)[$employee->id], $covered, $total), $dailyRate * $windowDays, $employee->id);
                    if ($value > 0) {
                        // Parcial: se paga la parte de los días que cubrió
                        $amount += $value * $covered / $total;
                        $won++;
                        if ($covered < $total) {
                            $partial = ['covered' => $covered, 'total' => $total];
                        }
                    }
                }

                if ($amount > 0) {
                    $earned->push([
                        'rule_id' => $rule->id,
                        'kind' => $rule->kind,
                        'benefit_type' => $rule->benefit_type,
                        'name' => $rule->name,
                        'windows' => $won,
                        'amount' => round($amount, 2),
                        // Días laborables cubiertos de una ventana parcial ("7 de 21"); null = completo
                        'partial' => $partial,
                    ]);
                }
            }
            $bonuses = $earned->where('kind', BonusRule::KIND_BONUS)->values();
            $benefits = $earned->where('kind', BonusRule::KIND_BENEFIT)->values();

            return [
                'employee' => [
                    'id' => $employee->id,
                    'employee_code' => $employee->employee_code,
                    'name' => $employee->fullName(),
                    'area' => $employee->area?->name,
                    'salary' => $includeSalary ? (float) $employee->salary : null,
                    'salary_period' => $employee->salary_period,
                    // Para marcar "Alta el 20 nov." / "Aún no ingresaba" / "Baja el 8 nov."
                    'hired_on' => $employee->hired_on?->toDateString(),
                    'terminated_on' => $employee->terminated_on?->toDateString(),
                    'employed_days' => $employedDays,
                    'tracked_since' => $since->toDateString(),
                    // Días pagados sin datos de asistencia (antes de su inicio de registro)
                    'unverified_days' => $unverifiedDays,
                ],
                'status' => 'ok',
                'metrics' => $employeeMetrics,
                'base' => $base,
                'deductions' => $deductions,
                // Parte de los descuentos que corresponde al séptimo día proporcional
                'seventh_day' => $seventhDay,
                'overtime' => [
                    'double_hours' => round($doubleMinutes / 60, 2),
                    'triple_hours' => round($tripleMinutes / 60, 2),
                    'amount' => $overtimePay,
                ],
                'holiday_pay' => $holidayPay,
                'bonuses' => $bonuses->all(),
                'bonus_total' => round($bonuses->sum('amount'), 2),
                // Prestaciones (vales, fondo de ahorro, transporte...): aparte de los bonos
                'benefits' => $benefits->all(),
                'benefit_total' => round($benefits->sum('amount'), 2),
                'total' => round($base - $deductions + $overtimePay + $holidayPay + $bonuses->sum('amount') + $benefits->sum('amount'), 2),
            ];
        })->values()->all();
    }

    /**
     * Cuánto gana un empleado con una regla en UNA ventana (0 si no la gana):
     * empleados → condiciones (todas) → bonos requeridos ganados en la misma
     * ventana → escalón (o monto único) → fijo o % de la base de la ventana.
     *
     * @param  Collection<int, BonusRule>  $allRules  todas las reglas por id (también pausadas), para los requisitos
     * @param  array<string, int>  $metrics  métricas del empleado en esa ventana
     */
    /**
     * Días laborables de una ventana (semana, quincena, mes) que el sistema cubrió:
     * entre su inicio de registro y su baja. total: los de la ventana completa.
     *
     * @param  array<string, string>  $holidays  fecha => nombre (Holiday::between)
     * @return array{covered: int, total: int}
     */
    public function windowCoverage(Employee $employee, Carbon $start, Carbon $end, array $holidays): array{
        $shift = $employee->shift;
        if ($shift === null) {
            return ['covered' => 0, 'total' => 0];
        }

        $since = $employee->trackedSince()?->toDateString();
        $until = $employee->terminated_on?->toDateString();
        $covered = 0;
        $total = 0;

        foreach (CarbonPeriod::create($start->copy()->startOfDay(), $end->copy()->startOfDay()) as $day) {
            $date = $day->toDateString();
            if (! $shift->isActiveOn($day->dayOfWeekIso) || isset($holidays[$date])) {
                continue;
            }
            $total++;
            if ($since !== null && $date >= $since && ($until === null || $date <= $until)) {
                $covered++;
            }
        }

        return ['covered' => $covered, 'total' => $total];
    }

    /**
     * Ventana parcial: las métricas se llevan a la ventana completa (2 faltas en 7 de 21
     * días cuentan como 6), así "máximo 2 faltas" o "mínimo 20 días" exigen lo mismo en proporción.
     *
     * @param  array<string, int>  $metrics
     * @return array<string, int|float>
     */
    public function payrollProratedMetrics(array $metrics, int $covered, int $total): array{
        if ($covered >= $total || $covered === 0) {
            return $metrics;
        }

        return array_map(fn ($value) => $value * $total / $covered, $metrics);
    }

    /**
     * Fila de pre-nómina de quien no tiene ningún día con datos en el periodo
     * (nunca ha checado o empezó después): todo en cero, RH la revisa antes de pagar.
     *
     * @param  array<string, int>  $metrics
     * @return array<string, mixed>
     */
    private function payrollEmptyRow(Employee $employee, array $metrics, bool $includeSalary): array{
        return [
            'employee' => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'name' => $employee->fullName(),
                'area' => $employee->area?->name,
                'salary' => $includeSalary ? (float) $employee->salary : null,
                'salary_period' => $employee->salary_period,
                'hired_on' => $employee->hired_on?->toDateString(),
                'terminated_on' => $employee->terminated_on?->toDateString(),
                'employed_days' => 0,
                'tracked_since' => $employee->trackedSince()?->toDateString(),
                'unverified_days' => 0,
            ],
            'status' => 'no_data',
            'metrics' => $metrics,
            'base' => 0.0,
            'deductions' => 0.0,
            'seventh_day' => 0.0,
            'overtime' => ['double_hours' => 0, 'triple_hours' => 0, 'amount' => 0.0],
            'holiday_pay' => 0.0,
            'bonuses' => [],
            'bonus_total' => 0.0,
            'benefits' => [],
            'benefit_total' => 0.0,
            'total' => 0.0,
        ];
    }

    public function payrollRuleAmount(BonusRule $rule, Collection $allRules, array $metrics, float $base, int $employeeId, int $depth = 0): float{
        if (! $rule->appliesTo($employeeId) || ! $this->payrollMeetsConditions($rule, $metrics)) {
            return 0.0;
        }

        // "Requiere ganar X": se evalúa X con las mismas métricas. Si X se borró, ya no es requisito.
        // El límite de profundidad es solo una red: los ciclos se rechazan al guardar.
        foreach ($rule->requires_rule_ids ?? [] as $requiredId) {
            $required = $allRules[(int) $requiredId] ?? null;
            if ($required && ($depth >= 5 || $this->payrollRuleAmount($required, $allRules, $metrics, $base, $employeeId, $depth + 1) <= 0)) {
                return 0.0;
            }
        }

        $amount = $this->payrollTierAmount($rule, $metrics);

        return $amount === null ? 0.0 : round($rule->amount_type === 'percent' ? $base * $amount / 100 : $amount, 2);
    }

    /**
     * Monto (o %) según el escalón que toca: el primero con métrica <= max.
     * Sin escalones devuelve amount; null si la métrica pasa todos los escalones.
     *
     * @param  array<string, int>  $metrics
     */
    public function payrollTierAmount(BonusRule $rule, array $metrics): ?float{
        if (empty($rule->tiers)) {
            return (float) $rule->amount;
        }

        $value = $metrics[$rule->tier_metric] ?? null;
        $tier = $value === null ? null : collect($rule->tiers)->sortBy('max')->first(fn (array $tier) => $value <= (float) $tier['max']);

        return $tier ? (float) $tier['amount'] : null;
    }

    /**
     * Ventanas de calendario del periodo que TERMINAN dentro de [from, to]:
     * un bono mensual sale en la pre-nómina donde acaba el mes, no antes.
     *
     * @return list<array{0: Carbon, 1: Carbon}>
     */
    public function bonusWindows(string $period, Carbon $from, Carbon $to): array{
        $windows = [];
        $last = $to->copy()->startOfDay();

        for ($day = $from->copy()->startOfDay(); $day->lte($last); $day->addDay()) {
            $window = $this->bonusWindowContaining($period, $day);
            if ($window[1]->isSameDay($day)) {
                $windows[] = $window;
            }
        }

        return $windows;
    }

    /**
     * Ventana que contiene el día: semana lunes-domingo, quincena 1-15 /
     * 16-fin de mes, o mes calendario.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    public function bonusWindowContaining(string $period, Carbon $day): array{
        $day = $day->copy()->startOfDay();

        return match ($period) {
            'weekly' => [$day->copy()->startOfWeek(Carbon::MONDAY), $day->copy()->endOfWeek(Carbon::SUNDAY)->startOfDay()],
            'monthly' => [$day->copy()->startOfMonth(), $day->copy()->endOfMonth()->startOfDay()],
            default => $day->day <= 15
                ? [$day->copy()->startOfMonth(), $day->copy()->setDay(15)]
                : [$day->copy()->setDay(16), $day->copy()->endOfMonth()->startOfDay()],
        };
    }

    /**
     * @param  array<string, int>  $metrics
     */
    public function payrollMeetsConditions(BonusRule $rule, array $metrics): bool{
        foreach ($rule->conditions ?? [] as $condition) {
            $actual = $metrics[$condition['metric']] ?? null;
            $expected = (float) $condition['value'];

            $passes = match ($condition['operator']) {
                '<' => $actual < $expected,
                '<=' => $actual <= $expected,
                '=' => $actual == $expected,
                '>=' => $actual >= $expected,
                '>' => $actual > $expected,
                default => false,
            };

            if ($actual === null || ! $passes) {
                return false;
            }
        }

        return true;
    }

    // =====================================================================
    // Empresa: alta, baja definitiva y exportación
    // =====================================================================

    /**
     * Paso 1 del alta: el dueño confirmó su correo. Puede entrar, pero solo ve
     * el modal de bienvenida (términos, plan y tarjeta).
     */
    public function prepareOwner(Company $company): void{
        if ($company->status !== CompanyStatus::Pending) {
            return;
        }

        // Aún no hay base conectada: los roles se buscan por empresa (Spatie teams)
        $previousTeam = getPermissionsTeamId();
        setPermissionsTeamId($company->id);

        try {
            $this->activateCompanyCreateRoles($company);
            $company->owner->assignRole(Role::Owner->value);
        } finally {
            setPermissionsTeamId($previousTeam);
        }

        $company->forceFill(['status' => CompanyStatus::Onboarding])->save();
    }

    /**
     * Paso 2: eligió plan. Crea (o reutiliza) la BD según el plan y deja la
     * empresa lista, en prueba o activa (Free).
     */
    public function activateCompany(Company $company, CompanyStatus $status = CompanyStatus::Trial, ?Carbon $trialEndsAt = null): void{
        if (! in_array($company->status, [CompanyStatus::Pending, CompanyStatus::Onboarding], true)) {
            return;
        }

        app(TenantManager::class)->provision($company);

        $this->activateCompanyCreateRoles($company);
        $company->owner->assignRole(Role::Owner->value);

        // Organización por defecto
        $office = Office::query()->create([
            'name' => 'Oficina principal',
            'geofence_radius' => 50,
            'timezone' => $company->timezone,
            'is_default' => true,
        ]);

        Shift::query()->create([
            'office_id' => $office->id,
            'name' => 'Turno matutino',
            'starts_at' => '09:00',
            'ends_at' => '18:00',
            'weekdays' => [1, 2, 3, 4, 5],
            'tolerance_minutes' => 15,
            'absence_after_minutes' => 30,
            'is_default' => true,
        ]);

        Area::query()->create(['name' => 'General']);

        $company->forceFill([
            'status' => $status,
            'trial_ends_at' => $status === CompanyStatus::Trial
                ? ($trialEndsAt ?? now()->addDays($company->plan->effectiveTrialDays()))
                : null,
            'activated_at' => now(),
        ])->save();
    }

    public function ensurePermissionsExist(): void{
        foreach (Permission::cases() as $permission) {
            PermissionModel::findOrCreate($permission->value, 'web');
        }
    }

    protected function activateCompanyCreateRoles(Company $company): void{
        $this->ensurePermissionsExist();

        foreach (Role::cases() as $role) {
            $roleModel = RoleModel::query()->firstOrCreate([
                'name' => $role->value,
                'guard_name' => 'web',
                'company_id' => $company->id,
            ]);

            $roleModel->syncPermissions(array_map(fn (Permission $p) => $p->value, Permission::defaultsFor($role)));
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Borrado definitivo, 30 días después de la solicitud. Se conserva solo el
     * registro de la baja (sin datos personales) y el cliente de Stripe.
     */
    public function purgeCompany(CompanyDeletion $deletion): void{
        $tenants = app(TenantManager::class);
        $company = Company::query()->find($deletion->company_id);

        if ($company) {
            if ($company->database) {
                $dedicated = $company->database === config('tenancy.database_prefix').'tenant_'.$company->id;

                if ($dedicated) {
                    $tenants->forget();
                    DB::connection('central')->statement("DROP DATABASE IF EXISTS `{$company->database}`");
                } else {
                    // Base compartida: solo las filas de esta empresa
                    $tenants->deleteCompanyRows($company);
                }
            }

            // Archivos de la empresa: fotos de checada, avatares, logotipo, fotos, adjuntos de solicitudes e imágenes de eventos
            foreach (['attendance', 'avatars', 'logos', 'photos', 'attachments', 'events'] as $folder) {
                Storage::disk('local')->deleteDirectory("{$folder}/{$company->id}");
            }

            $central = DB::connection('central');
            $userIds = User::query()->where('company_id', $company->id)->pluck('id');

            $central->transaction(function () use ($central, $company, $userIds) {
                $central->table('personal_access_tokens')
                    ->where('tokenable_type', (new User)->getMorphClass())
                    ->whereIn('tokenable_id', $userIds)
                    ->delete();
                $central->table('sessions')->whereIn('user_id', $userIds)->delete();
                $central->table('password_reset_tokens')
                    ->whereIn('email', User::query()->whereIn('id', $userIds)->pluck('email'))
                    ->delete();

                $central->table('model_has_permissions')->where('company_id', $company->id)->delete();
                $central->table('model_has_roles')->where('company_id', $company->id)->delete();
                $roleIds = $central->table('roles')->where('company_id', $company->id)->pluck('id');
                $central->table('role_has_permissions')->whereIn('role_id', $roleIds)->delete();
                $central->table('roles')->whereIn('id', $roleIds)->delete();

                $subscriptionIds = $central->table('subscriptions')->where('company_id', $company->id)->pluck('id');
                $central->table('subscription_items')->whereIn('subscription_id', $subscriptionIds)->delete();
                $central->table('subscriptions')->whereIn('id', $subscriptionIds)->delete();

                $central->table('users')->whereIn('id', $userIds)->delete();
                $central->table('companies')->where('id', $company->id)->delete();
            });
        }

        if ($deletion->export_path) {
            Storage::disk('local')->delete($deletion->export_path);
        }

        $email = $deletion->owner_email;
        $name = $deletion->owner_name;

        $deletion->forceFill([
            'purged_at' => now(),
            'feedback_token' => Str::random(48),
            // Sin datos personales a partir de aquí
            'owner_name' => null,
            'owner_email' => null,
            'export_path' => null,
            'export_token_hash' => null,
            'export_expires_at' => null,
        ])->save();

        if ($email) {
            // Ya no existe el usuario: se manda a la dirección guardada en la baja
            Mail::to(new Address($email, $name))->send(new mailDatosEliminados((object) [
                'deletion' => $deletion,
                'user' => null,
                'name' => $name,
            ]));
        }
    }

    /**
     * Exportación que recibe el dueño al pedir la baja: listas e histórico de
     * asistencia en CSV dentro de un zip. Queda hasta el borrado definitivo.
     *
     * @return string Ruta en el disco local
     */
    public function exportCompanyData(Company $company): string{
        $path = 'exports/'.$company->id.'-'.Str::random(24).'.zip';
        $disk = Storage::disk('local');
        $disk->makeDirectory('exports');

        $zip = new ZipArchive;
        if ($zip->open($disk->path($path), ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se pudo crear la exportación.');
        }

        $label = function (mixed $value): ?string {
            if ($value instanceof BackedEnum) {
                return method_exists($value, 'label') ? $value->label() : (string) $value->value;
            }

            return $value === null ? null : (string) $value;
        };

        $csv = function (string $name, array $headers, iterable $rows) use ($zip): void {
            $out = fopen('php://temp', 'w+');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);

            foreach ($rows as $row) {
                fputcsv($out, $this->csvSafeRow($row));
            }

            rewind($out);
            $zip->addFromString($name, stream_get_contents($out));
            fclose($out);
        };

        app(TenantManager::class)->run($company, function () use ($csv, $label) {
            $csv('empleados.csv', [
                'Código', 'Número', 'Nombre', 'Apellidos', 'Correo', 'Teléfono', 'Puesto', 'Área', 'Oficina', 'Turno',
                'Estado', 'Tipo de contrato', 'Modalidad', 'Fecha de ingreso', 'Fecha de baja',
            ], Employee::query()->withTrashed()->with('office:id,name', 'shift:id,name', 'area:id,name')->orderBy('id')->get()
                ->map(fn (Employee $e) => [
                    $e->employee_code, $e->employee_number, $e->first_name, $e->last_name, $e->email, $e->phone, $e->position,
                    $e->area?->name, $e->office?->name, $e->shift?->name,
                    $label($e->status), $label($e->employment_type), $label($e->work_mode),
                    $e->hired_on?->format('Y-m-d'), $e->terminated_on?->format('Y-m-d'),
                ]));

            $rows = [];
            AttendanceRecord::query()
                ->with('employee:id,employee_code,employee_number,first_name,last_name', 'office:id,name,timezone')
                ->orderBy('work_date')->orderBy('recorded_at')
                ->chunk(1000, function ($records) use (&$rows, $label) {
                    foreach ($records as $r) {
                        $at = $r->recorded_at->copy()->timezone($r->office?->timezone ?? 'America/Mexico_City');
                        $rows[] = [
                            $r->employee?->employee_code, $r->employee?->employee_number, $r->employee?->fullName(), $r->work_date->format('Y-m-d'),
                            $label($r->type), $at->format('H:i:s'), $label($r->status),
                            $r->minutes_late, $r->minutes_early, $r->is_justified ? 'Sí' : 'No',
                            $label($r->channel), $r->office?->name,
                        ];
                    }
                });
            $csv('asistencia.csv', [
                'Código', 'Número', 'Empleado', 'Fecha', 'Tipo', 'Hora', 'Estado', 'Minutos de retardo',
                'Minutos de salida anticipada', 'Justificada', 'Canal', 'Oficina',
            ], $rows);

            $csv('solicitudes.csv', [
                'Código', 'Número', 'Empleado', 'Tipo', 'Desde', 'Hasta', 'Motivo', 'Estado', 'Solicitada',
            ], EmployeeRequest::query()->with('employee:id,employee_code,employee_number,first_name,last_name')->orderBy('id')->get()
                ->map(fn (EmployeeRequest $r) => [
                    $r->employee?->employee_code, $r->employee?->employee_number, $r->employee?->fullName(), $label($r->type),
                    $r->starts_on?->format('Y-m-d'), $r->ends_on?->format('Y-m-d'), $r->reason,
                    $label($r->status), $r->created_at?->format('Y-m-d H:i'),
                ]));

            $csv('areas.csv', ['Área'], Area::query()->orderBy('name')->pluck('name')->map(fn ($name) => [$name]));

            $csv('oficinas.csv', ['Oficina', 'Dirección', 'Latitud', 'Longitud', 'Radio (m)', 'Zona horaria'],
                Office::query()->orderBy('name')->get()->map(fn (Office $o) => [
                    $o->name, $o->address, $o->latitude, $o->longitude, $o->geofence_radius, $o->timezone,
                ]));

            $csv('turnos.csv', ['Turno', 'Entrada', 'Salida', 'Días', 'Tolerancia (min)'],
                Shift::query()->orderBy('name')->get()->map(fn (Shift $s) => [
                    $s->name, $s->starts_at, $s->ends_at, implode(',', (array) $s->weekdays), $s->tolerance_minutes,
                ]));
        });

        $zip->addFromString('LEEME.txt', implode("\r\n", [
            "Exportación de datos de {$company->name} en AsistControl",
            'Generada el '.now()->timezone($company->timezone)->format('d/m/Y H:i'),
            '',
            'empleados.csv    Lista de empleados (incluye bajas).',
            'asistencia.csv   Histórico de entradas y salidas con su estado (a tiempo, retardo...).',
            'solicitudes.csv  Justificaciones, permisos y vacaciones.',
            'areas.csv, oficinas.csv, turnos.csv',
            '',
            'Los archivos usan UTF-8 y se abren con Excel.',
        ]));

        $zip->close();

        return $path;
    }

    // =====================================================================
    // Cobro (Stripe con Cashier). Sin secreto de Stripe y fuera de producción
    // la suscripción se da por hecha sin cobrar (modo demo).
    // =====================================================================

    public function billingIsDemo(): bool{
        return ! filled(config('cashier.secret')) && ! app()->isProduction();
    }

    /** Client secret de un SetupIntent para que Stripe.js guarde la tarjeta. */
    public function billingSetupIntent(Company $company): ?string{
        if ($this->billingIsDemo()) {
            return null;
        }

        $company->createOrGetStripeCustomer(['name' => $company->name]);

        return $company->createSetupIntent(['usage' => 'off_session'])->client_secret;
    }

    /**
     * Suscribe con la tarjeta guardada. Con $chargeOn, el primer cobro es en esa fecha (prueba).
     *
     * @param  'month'|'year'  $interval
     */
    public function billingSubscribe(Company $company, Plan $plan, string $interval, ?string $paymentMethod, ?Carbon $chargeOn, ?Coupon $coupon = null): void{
        if ($this->billingIsDemo()) {
            return;
        }

        $price = $plan->stripePriceFor($interval);

        if (! $price) {
            throw ValidationException::withMessages([
                'plan' => 'Este plan aún no tiene precio en Stripe. Avísanos a soporte.',
            ]);
        }

        // Creado sin Stripe configurado (modo demo): no existe allá
        if ($coupon && ! $coupon->stripe_promotion_code_id) {
            throw ValidationException::withMessages(['coupon' => 'Este cupón no se puede usar por ahora. Avísanos a soporte.']);
        }

        $company->createOrGetStripeCustomer(['name' => $company->name]);

        if ($paymentMethod) {
            $company->updateDefaultPaymentMethod($paymentMethod);
        } elseif (! $company->hasDefaultPaymentMethod()) {
            throw ValidationException::withMessages(['payment_method' => 'Registra tu tarjeta para continuar.']);
        }

        // Ya paga otro plan: se cambia el precio y se cobra la diferencia
        $current = $company->subscription('default');
        if ($current && $current->valid()) {
            if ($coupon) {
                $current->applyPromotionCode($coupon->stripe_promotion_code_id);
            }
            $current->swapAndInvoice($price);

            return;
        }

        $subscription = $company->newSubscription('default', $price);

        if ($chargeOn) {
            $subscription->trialUntil($chargeOn);
        }

        if ($coupon) {
            $subscription->withPromotionCode($coupon->stripe_promotion_code_id);
        }

        $subscription->create($paymentMethod ?? $company->defaultPaymentMethod()?->id);
    }

    /**
     * Crea el cupón y su código de promoción en Stripe (los planes restringidos
     * se limitan por producto). Sin Stripe configurado solo queda local.
     */
    public function billingCreateCoupon(Coupon $coupon): void{
        if ($this->billingIsDemo()) {
            return;
        }

        $stripe = Cashier::stripe();
        $products = empty($coupon->plan_ids) ? [] : Plan::query()->whereIn('id', $coupon->plan_ids)
            ->pluck('stripe_product_id')->filter()->values()->all();

        if (! empty($coupon->plan_ids) && count($products) !== count($coupon->plan_ids)) {
            throw ValidationException::withMessages([
                'plan_ids' => 'Algún plan elegido aún no existe en Stripe. Ejecuta plans:sync-stripe primero.',
            ]);
        }

        $stripeCoupon = $stripe->coupons->create(array_filter([
            'name' => Str::limit($coupon->name, 40, ''),
            'percent_off' => $coupon->discount_type === Coupon::PERCENT ? (float) $coupon->value : null,
            'amount_off' => $coupon->discount_type === Coupon::AMOUNT ? (int) round((float) $coupon->value * 100) : null,
            'currency' => $coupon->discount_type === Coupon::AMOUNT ? config('cashier.currency', 'mxn') : null,
            'duration' => $coupon->duration,
            'duration_in_months' => $coupon->duration === Coupon::REPEATING ? $coupon->duration_in_months : null,
            'applies_to' => $products ? ['products' => $products] : null,
            'metadata' => ['coupon_id' => (string) $coupon->id],
        ], fn ($value) => $value !== null));

        $promotion = $stripe->promotionCodes->create(array_filter([
            'promotion' => ['type' => 'coupon', 'coupon' => $stripeCoupon->id],
            'code' => $coupon->code,
            'max_redemptions' => $coupon->max_redemptions,
            'expires_at' => $coupon->expires_at?->getTimestamp(),
        ], fn ($value) => $value !== null));

        $coupon->forceFill([
            'stripe_coupon_id' => $stripeCoupon->id,
            'stripe_promotion_code_id' => $promotion->id,
        ])->save();
    }

    /** Activa o pausa el código en Stripe (lo demás de un cupón no se puede cambiar allá). */
    public function billingSyncCouponActive(Coupon $coupon): void{
        if ($this->billingIsDemo() || ! $coupon->stripe_promotion_code_id) {
            return;
        }

        Cashier::stripe()->promotionCodes->update($coupon->stripe_promotion_code_id, ['active' => $coupon->is_active]);
    }

    /**
     * Próximo cobro de la suscripción: el fin del periodo en Stripe (en prueba, el primer cobro).
     * Sin Stripe (modo demo) se calcula: el cobro de la prueba o un periodo desde hoy.
     */
    public function billingRenewsAt(Company $company, ?string $interval, ?Carbon $chargeOn = null): ?Carbon{
        if (! $interval) {
            return null;
        }
        if ($this->billingIsDemo()) {
            return $chargeOn ?? ($interval === 'year' ? now()->addYear() : now()->addMonth());
        }

        $subscription = $company->subscription('default');

        return $subscription && $subscription->valid()
            ? self::stripePeriodEnd($subscription->asStripeSubscription()->toArray())
            : null;
    }

    /** Fin del periodo de una suscripción de Stripe (las versiones nuevas del API lo traen por partida). */
    public static function stripePeriodEnd(array $subscription): ?Carbon{
        $end = $subscription['current_period_end'] ?? $subscription['items']['data'][0]['current_period_end'] ?? null;

        return $end ? Carbon::createFromTimestamp($end) : null;
    }

    /** Cancela la renovación: Stripe ya no cobra y la suscripción termina al final del periodo (o de la prueba). */
    public function billingCancelAtPeriodEnd(Company $company): void{
        if ($this->billingIsDemo()) {
            return;
        }

        $subscription = $company->subscription('default');
        if ($subscription && $subscription->valid() && ! $subscription->onGracePeriod()) {
            $subscription->cancel();
        }
    }

    /** Deshace la cancelación mientras el periodo sigue vigente. */
    public function billingResume(Company $company): void{
        if ($this->billingIsDemo()) {
            return;
        }

        $subscription = $company->subscription('default');
        if ($subscription && $subscription->onGracePeriod()) {
            $subscription->resume();
        }
    }

    /**
     * Pasa la empresa a Free (pago vencido o fin de un plan cancelado) y avisa al dueño.
     */
    public function downgradeToFree(Company $company, bool $canceled = false): void{
        $previous = $company->plan->name;
        $free = Plan::free();

        $this->billingCancelNow($company);

        $company->forceFill([
            'plan_id' => $free->id,
            'billing_interval' => null,
            'status' => CompanyStatus::Active,
            'past_due_since' => null,
            'trial_ends_at' => null,
            'renews_at' => null,
            'plan_ends_at' => null,
            'plan_end_reminder_sent_at' => null,
            'payroll_enabled' => false,
            'bonuses_enabled' => false,
        ])->save();
        $company->setRelation('plan', $free);

        if ($company->owner) {
            Mail::to($company->owner->email)->send(new mailPlanBajado((object) [
                'user' => $company->owner,
                'company' => $company,
                'previousPlan' => $previous,
                'canceled' => $canceled,
            ]));
        }
    }

    /** Cancela la suscripción de inmediato (baja o degradación a Free). */
    public function billingCancelNow(Company $company): void{
        if ($this->billingIsDemo()) {
            return;
        }

        $subscription = $company->subscription('default');

        if ($subscription && ! $subscription->ended()) {
            $subscription->cancelNow();
        }
    }

    // =====================================================================
    // Enlaces de los correos de cuenta
    // =====================================================================

    /**
     * Abre "Confirmar cuenta" en Angular, que valida la firma con Laravel (GET)
     * y confirma con reCAPTCHA (POST). Vence en 24 horas.
     */
    public function verificationUrl(User $user): string{
        // Firma relativa: sirve igual si la API se llama por el proxy de Angular
        $signed = URL::temporarySignedRoute(
            'web.publico.verification.verify',
            now()->addHours(24),
            [
                'id' => $user->getKey(),
                'hash' => sha1($user->getEmailForVerification()),
            ],
            absolute: false,
        );

        $query = parse_url($signed, PHP_URL_QUERY);
        $hash = sha1($user->getEmailForVerification());

        return rtrim(config('app.frontend_url'), '/')."/verificar-cuenta/{$user->getKey()}/{$hash}?{$query}";
    }

    /** "Olvidé mi contraseña": abre la página de Angular que pide la nueva. */
    public function passwordResetUrl(User $user, string $token): string{
        return rtrim(config('app.frontend_url'), '/').'/restablecer-contrasena?'.http_build_query([
            'token' => $token,
            'email' => $user->getEmailForPasswordReset(),
        ]);
    }

    // =====================================================================
    // Métricas del panel Super Admin (Filament). Recorre todas las bases de
    // empresa con una conexión de sondeo independiente de la empresa activa.
    // =====================================================================

    /** @return array<string, int> */
    public function platformMetricsCompaniesByStatus(): array{
        $counts = Company::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(CompanyStatus::cases())
            ->mapWithKeys(fn (CompanyStatus $status) => [$status->value => (int) ($counts[$status->value] ?? 0)])
            ->all();
    }

    /** Ingreso mensual estimado de las empresas que pagan (activas o con pago vencido). */
    public function platformMetricsMonthlyRevenue(): float{
        return $this->platformMetricsPayingCompanies()->sum(fn (Company $company) => $company->estimatedMonthlyPrice());
    }

    /** Lo que sumarían las pruebas en curso si todas se convirtieran. */
    public function platformMetricsTrialPipeline(): float{
        return Company::query()->with('plan')->where('status', CompanyStatus::Trial)->get()
            ->sum(fn (Company $company) => $company->estimatedMonthlyPrice());
    }

    /** @return array<string, float> nombre del plan => ingreso mensual */
    public function platformMetricsRevenueByPlan(): array{
        $byPlan = $this->platformMetricsPayingCompanies()->groupBy('plan_id');

        return Plan::query()->orderBy('sort_order')->get()
            ->mapWithKeys(fn (Plan $plan) => [
                $plan->name => round(($byPlan[$plan->id] ?? collect())->sum(fn (Company $c) => $c->estimatedMonthlyPrice()), 2),
            ])
            ->all();
    }

    /** @return array<string, int> "2026-09" => empresas registradas */
    public function platformMetricsRegistrationsByMonth(int $months = 12): array{
        $from = now()->startOfMonth()->subMonths($months - 1);
        $counts = Company::query()
            ->where('created_at', '>=', $from)
            ->get(['created_at'])
            ->countBy(fn (Company $company) => $company->created_at->format('Y-m'));

        return collect(range(0, $months - 1))
            ->mapWithKeys(fn (int $i) => [$key = $from->copy()->addMonths($i)->format('Y-m') => (int) ($counts[$key] ?? 0)])
            ->all();
    }

    public function platformMetricsTrialsEndingSoon(int $days = 7): int{
        return Company::query()->where('status', CompanyStatus::Trial)
            ->whereBetween('trial_ends_at', [now(), now()->addDays($days)])
            ->count();
    }

    /**
     * Estado de cada base: en línea, latencia, tamaño y empresas que aloja.
     *
     * @return list<array<string, mixed>>
     */
    public function platformMetricsDatabases(): array{
        return Cache::remember('platform.databases', 60, function () {
            $companies = Company::query()->with('plan')->whereNotNull('database')->get()->groupBy('database');

            $prefix = config('tenancy.database_prefix');
            $sizes = DB::connection('central')->table('information_schema.tables')
                ->where('table_schema', 'like', str_replace('_', '\_', $prefix).'%')
                ->groupBy('table_schema')
                ->selectRaw('table_schema as name, round(sum(data_length + index_length) / 1024 / 1024, 2) as size_mb, count(*) as tables')
                ->get()
                ->mapWithKeys(fn ($row) => [$row->name => ['size_mb' => (float) $row->size_mb, 'tables' => (int) $row->tables]])
                ->all();

            $rows = [[
                'name' => config('database.connections.central.database'),
                'tier' => 'Central',
                'companies' => Company::query()->count(),
            ]];

            foreach ($companies as $database => $group) {
                $rows[] = [
                    'name' => $database,
                    'tier' => $group->first()->plan->database_tier->label(),
                    'companies' => $group->count(),
                ];
            }

            return array_map(function (array $row) use ($sizes) {
                $started = microtime(true);

                try {
                    $this->platformMetricsOnTenant($row['name'], fn ($db) => $db->select('select 1'), rethrow: true);
                    $probe = ['online' => true, 'latency_ms' => round((microtime(true) - $started) * 1000, 1), 'error' => null];
                } catch (Throwable $e) {
                    $probe = ['online' => false, 'latency_ms' => null, 'error' => str($e->getMessage())->limit(120)->toString()];
                }

                return [
                    ...$row,
                    ...$probe,
                    'size_mb' => $sizes[$row['name']]['size_mb'] ?? 0,
                    'tables' => $sizes[$row['name']]['tables'] ?? 0,
                ];
            }, $rows);
        });
    }

    /** @return array{employees: int, punches_today: int} */
    public function platformMetricsTenantTotals(): array{
        return Cache::remember('platform.tenant-totals', 60, function () {
            $totals = ['employees' => 0, 'punches_today' => 0];

            foreach ($this->platformMetricsTenantDatabases() as $database) {
                $totals['employees'] += (int) $this->platformMetricsOnTenant($database, fn ($db) => $db->table('employees')
                    ->where('status', 'active')->whereNull('deleted_at')->count());
                $totals['punches_today'] += (int) $this->platformMetricsOnTenant($database, fn ($db) => $db->table('attendance_records')
                    ->where('recorded_at', '>=', now('America/Mexico_City')->startOfDay()->utc())->count());
            }

            return $totals;
        });
    }

    /** @return array<string, int> "2026-09-25" => checadas de todas las empresas */
    public function platformMetricsPunchesByDay(int $days = 30): array{
        return Cache::remember("platform.punches.{$days}", 60, function () use ($days) {
            $from = now('America/Mexico_City')->startOfDay()->subDays($days - 1);
            $offset = (int) $from->utcOffset();
            $totals = [];

            foreach ($this->platformMetricsTenantDatabases() as $database) {
                $rows = $this->platformMetricsOnTenant($database, fn ($db) => $db->table('attendance_records')
                    ->where('recorded_at', '>=', $from->copy()->utc())
                    ->selectRaw('DATE(DATE_ADD(recorded_at, INTERVAL ? MINUTE)) as day, count(*) as total', [$offset])
                    ->groupBy('day')
                    ->pluck('total', 'day')) ?? [];

                foreach ($rows as $day => $total) {
                    $totals[$day] = ($totals[$day] ?? 0) + $total;
                }
            }

            return collect(range(0, $days - 1))
                ->mapWithKeys(fn (int $i) => [$key = $from->copy()->addDays($i)->toDateString() => (int) ($totals[$key] ?? 0)])
                ->all();
        });
    }

    /** @return array<string, string> */
    public function platformMetricsSystemHealth(): array{
        $failedJobs = DB::connection('central')->table('failed_jobs')->count();
        $pendingJobs = DB::connection('central')->table('jobs')->count();
        $freeBytes = @disk_free_space(storage_path()) ?: 0;
        $totalBytes = @disk_total_space(storage_path()) ?: 1;

        return [
            'php' => PHP_VERSION,
            'laravel' => app()->version(),
            'mysql' => (string) DB::connection('central')->selectOne('select version() as v')->v,
            'queue' => config('queue.default'),
            'pending_jobs' => (string) $pendingJobs,
            'failed_jobs' => (string) $failedJobs,
            'disk_free' => round($freeBytes / 1024 ** 3, 1).' GB libres de '.round($totalBytes / 1024 ** 3).' GB',
            'disk_free_percent' => (string) round($freeBytes / $totalBytes * 100),
            'mail' => config('mail.default'),
            'stripe' => filled(config('cashier.secret')) ? 'configurado' : 'sin configurar',
        ];
    }

    /** @return array{total: int, owners: int, with_app: int, active_30d: int, blocked: int} */
    public function platformMetricsUserTotals(): array{
        return Cache::remember('platform.users', 60, fn () => [
            'total' => User::query()->count(),
            'owners' => User::query()->where('is_owner', true)->count(),
            'with_app' => User::query()->whereNotNull('employee_id')->where('app_access', true)->whereNull('blocked_at')->count(),
            'active_30d' => User::query()->where('last_login_at', '>=', now()->subDays(30))->count(),
            'blocked' => User::query()->whereNotNull('blocked_at')->count(),
        ]);
    }

    /** @return array{offices: int, areas: int, kiosks: int} */
    public function platformMetricsOrganizationTotals(): array{
        return Cache::remember('platform.organization', 60, function () {
            $totals = ['offices' => 0, 'areas' => 0, 'kiosks' => 0];

            foreach ($this->platformMetricsTenantDatabases() as $database) {
                foreach (['offices', 'areas', 'kiosks'] as $table) {
                    $totals[$table] += (int) $this->platformMetricsOnTenant($database, fn ($db) => $db->table($table)->count());
                }
            }

            return $totals;
        });
    }

    /** @return array<string, int> empresas que pueden operar, por plan */
    public function platformMetricsCompaniesByPlan(): array{
        $counts = Company::query()
            ->whereIn('status', [CompanyStatus::Trial, CompanyStatus::Active, CompanyStatus::PastDue])
            ->selectRaw('plan_id, count(*) as total')->groupBy('plan_id')->pluck('total', 'plan_id');

        return Plan::query()->orderBy('sort_order')->get()
            ->mapWithKeys(fn (Plan $plan) => [$plan->name => (int) ($counts[$plan->id] ?? 0)])
            ->all();
    }

    /** @return array<string, int> "2026-09" => usuarios creados */
    public function platformMetricsUsersByMonth(int $months = 12): array{
        $from = now()->startOfMonth()->subMonths($months - 1);
        $counts = User::query()->where('created_at', '>=', $from)->get(['created_at'])
            ->countBy(fn (User $user) => $user->created_at->format('Y-m'));

        return collect(range(0, $months - 1))
            ->mapWithKeys(fn (int $i) => [$key = $from->copy()->addMonths($i)->format('Y-m') => (int) ($counts[$key] ?? 0)])
            ->all();
    }

    /** Ingreso mensual de las empresas con pago vencido (en riesgo de bajar a Free). */
    public function platformMetricsRevenueAtRisk(): float{
        return Company::query()->with('plan')->where('status', CompanyStatus::PastDue)->get()
            ->sum(fn (Company $company) => $company->estimatedMonthlyPrice());
    }

    /** @return array{this_month: int, in_progress: int} */
    public function platformMetricsDeletions(): array{
        return [
            'this_month' => CompanyDeletion::query()->where('requested_at', '>=', now()->startOfMonth())->count(),
            'in_progress' => CompanyDeletion::query()->inProgress()->count(),
        ];
    }

    /** @return array{month: int, year: int} */
    public function platformMetricsBillingIntervals(): array{
        $counts = $this->platformMetricsPayingCompanies()
            ->reject(fn (Company $company) => $company->plan->isFree())
            ->countBy(fn (Company $company) => $company->billing_interval ?? 'month');

        return ['month' => (int) ($counts['month'] ?? 0), 'year' => (int) ($counts['year'] ?? 0)];
    }

    /** @return array<int, array{employees: int, offices: int}> */
    public function platformMetricsCountsByCompany(): array{
        return Cache::remember('platform.counts-by-company', 60, function () {
            $counts = [];

            foreach ($this->platformMetricsTenantDatabases() as $database) {
                $employees = $this->platformMetricsOnTenant($database, fn ($db) => $db->table('employees')->where('status', 'active')
                    ->whereNull('deleted_at')->selectRaw('company_id, count(*) as total')->groupBy('company_id')->pluck('total', 'company_id')) ?? [];
                $offices = $this->platformMetricsOnTenant($database, fn ($db) => $db->table('offices')
                    ->selectRaw('company_id, count(*) as total')->groupBy('company_id')->pluck('total', 'company_id')) ?? [];

                foreach ($employees as $companyId => $total) {
                    $counts[$companyId]['employees'] = (int) $total;
                }
                foreach ($offices as $companyId => $total) {
                    $counts[$companyId]['offices'] = (int) $total;
                }
            }

            return $counts;
        });
    }

    /** @return array{active: int, trial: int, ending: int, past_due: int, no_plan: int} */
    public function platformMetricsSubscriptionBuckets(): array{
        $companies = Company::query()->with('plan')->get(['id', 'plan_id', 'status']);

        return [
            'active' => $companies->filter(fn (Company $c) => $c->status === CompanyStatus::Active && ! $c->plan->isFree())->count(),
            'trial' => $companies->where('status', CompanyStatus::Trial)->count(),
            'ending' => $this->platformMetricsTrialsEndingSoon(),
            'past_due' => $companies->where('status', CompanyStatus::PastDue)->count(),
            // Free, o todavía sin elegir plan (sin verificar o eligiendo)
            'no_plan' => $companies->filter(fn (Company $c) => in_array($c->status, [CompanyStatus::Pending, CompanyStatus::Onboarding], true)
                || ($c->status === CompanyStatus::Active && $c->plan->isFree()))->count(),
        ];
    }

    /** @return Collection<int, Company> filas de "Detalle por empresa" */
    public function platformMetricsCompanyDetails(int $limit = 15): Collection{
        $counts = $this->platformMetricsCountsByCompany();

        return Company::query()->with('plan')->withCount('users')->latest()->limit($limit)->get()
            ->each(function (Company $company) use ($counts) {
                $company->setAttribute('employees_total', $counts[$company->id]['employees'] ?? 0);
                $company->setAttribute('offices_total', $counts[$company->id]['offices'] ?? 0);
            });
    }

    public function platformMetricsMonthLabel(string $yearMonth): string{
        return Carbon::createFromFormat('Y-m', $yearMonth)->locale('es')->translatedFormat('M y');
    }

    protected function platformMetricsPayingCompanies(): Collection{
        return Company::query()->with('plan')
            ->whereIn('status', [CompanyStatus::Active, CompanyStatus::PastDue])
            ->get();
    }

    /** @return list<string> */
    protected function platformMetricsTenantDatabases(): array{
        return Company::query()->whereNotNull('database')->distinct()->pluck('database')->all();
    }

    protected function platformMetricsOnTenant(string $database, callable $callback, bool $rethrow = false): mixed{
        config(['database.connections.probe' => [...config('database.connections.tenant'), 'database' => $database]]);
        DB::purge('probe');

        try {
            return $callback(DB::connection('probe'));
        } catch (Throwable $e) {
            if ($rethrow) {
                throw $e;
            }

            return null;
        } finally {
            DB::purge('probe');
        }
    }
}
