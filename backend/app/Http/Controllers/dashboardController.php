<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceStatus;
use App\Enums\AttendanceType;
use App\Enums\EmployeeStatus;
use App\Enums\Permission;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Datos del inicio del panel, limitados a los empleados que ve cada rol.
 * Las fechas son las de la zona horaria de la empresa (y de cada oficina
 * para el estado de hoy).
 */
class dashboardController extends Controller{
    use functions;

    /** Estado del día => etiqueta, en el orden de la gráfica. */
    private const TEAM_STATES = [
        'on_time' => 'A tiempo',
        'late' => 'Con retardo',
        // Ya pasó su tolerancia pero no su límite para falta: todavía llega con retardo
        'overdue' => 'Retardo, sin entrada',
        'missing' => 'Falta',
        'vacation' => 'Vacaciones',
        'leave' => 'Permiso',
        'upcoming' => 'Aún no es su hora',
        'rest' => 'Descanso',
        'holiday' => 'Festivo',
        'no_shift' => 'Sin turno',
        // Nunca ha checado y RH no capturó su inicio de registro: aún no se cuentan sus faltas
        'not_started' => 'Sin iniciar registro',
    ];

    /**
     * Gráficas de la app para dueño, RH y gerentes (solo los empleados de sus
     * áreas): por oficina, entradas a tiempo, retardos y faltas del rango, y su % de puntualidad.
     */
    public function offices(Request $request): JsonResponse{
        $user = $request->user();
        // El rol Empleado nunca tiene permisos: solo su propio mes, en otra pantalla
        abort_unless($user->is_owner || $user->can(Permission::ReportsView->value), 403);

        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);
        $timezone = $user->company->timezone ?? config('app.timezone');
        $to = isset($data['to']) ? Carbon::parse($data['to']) : now($timezone)->startOfDay();
        $from = isset($data['from']) ? Carbon::parse($data['from']) : $to->copy()->startOfMonth();

        $employees = $this->visibilityEmployees($user)->where('status', EmployeeStatus::Active)
            ->with(['shift', 'office'])->get();
        $metrics = $this->summaryForEmployees($employees, $from, $to);

        $offices = $employees->groupBy('office_id')->map(function (Collection $group) use ($metrics) {
            $sum = fn (string $key) => $group->sum(fn (Employee $e) => $metrics[$e->id][$key] ?? 0);
            $onTime = $sum('on_time');
            $worked = $sum('worked_days');

            return [
                'office_id' => $group->first()->office_id,
                'name' => $group->first()->office?->name ?? 'Sin oficina',
                'employees' => $group->count(),
                'on_time' => $onTime,
                'lates' => $sum('lates'),
                'absences' => $sum('unjustified_absences'),
                'excused' => $sum('excused_days'),
                'punctuality' => $worked > 0 ? round($onTime / $worked * 100, 1) : null,
            ];
        })->sortBy('name')->values();

        return response()->json([
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'offices' => $offices,
        ]);
    }

    public function index(Request $request): JsonResponse{
        $days = 14;
        $user = $request->user();
        $timezone = $user->company->timezone ?? config('app.timezone');
        $today = now($timezone)->startOfDay();
        $visible = $this->visibilityEmployees($user)->select('id');
        $active = $this->visibilityEmployees($user)->where('status', EmployeeStatus::Active)
            ->with(['shift', 'office', 'area'])->get();

        // Cómo va el día de cada empleado activo, en la hora local de su oficina
        // No les tocaba trabajar hoy: no cuentan en "X de Y registraron asistencia"
        $notScheduled = ['rest', 'holiday', 'no_shift', 'not_started'];
        $count = function (Collection $rows): array {
            $counts = $rows->countBy('state');

            return collect(self::TEAM_STATES)->map(fn ($label, string $state) => (int) ($counts[$state] ?? 0))->all();
        };
        $person = fn (array $row) => collect($row)->only(['id', 'public_id', 'name', 'office', 'shift', 'area', 'state', 'starts_at', 'check_in', 'minutes_late', 'until', 'in_office', 'photo_url'])->all();

        $rows = collect();
        if ($active->isNotEmpty()) {
            $ids = $active->pluck('id');
            $localDates = $active->mapWithKeys(fn (Employee $employee) => [
                $employee->id => now($employee->office?->timezone ?? $timezone),
            ]);
            $teamFrom = Carbon::parse($localDates->min(fn (Carbon $date) => $date->toDateString()));
            $teamTo = Carbon::parse($localDates->max(fn (Carbon $date) => $date->toDateString()));

            $holidays = Holiday::between($teamFrom, $teamTo);
            $records = AttendanceRecord::query()
                ->whereIn('employee_id', $ids)
                ->whereDate('work_date', '>=', $teamFrom)
                ->whereDate('work_date', '<=', $teamTo)
                ->get()
                ->groupBy('employee_id');
            $away = EmployeeRequest::query()
                ->whereIn('employee_id', $ids)
                ->where('status', RequestStatus::Approved)
                ->whereIn('type', [RequestType::Vacation, RequestType::Leave, RequestType::LeaveUnpaid, RequestType::Justification])
                ->whereDate('starts_on', '<=', $teamTo)
                ->where(fn ($query) => $query->whereDate('ends_on', '>=', $teamFrom)->orWhere(fn ($q) => $q->whereNull('ends_on')->whereDate('starts_on', '>=', $teamFrom)))
                ->get()
                ->groupBy('employee_id');

            $rows = $active->map(function (Employee $employee) use ($localDates, $holidays, $records, $away) {
                $now = $localDates[$employee->id];
                $date = $now->toDateString();
                $dayRecords = ($records[$employee->id] ?? collect())->filter(fn (AttendanceRecord $r) => $r->work_date->toDateString() === $date);
                $checkIn = $dayRecords->first(fn (AttendanceRecord $r) => $r->type === AttendanceType::CheckIn);
                $checkOut = $dayRecords->first(fn (AttendanceRecord $r) => $r->type === AttendanceType::CheckOut);
                $request = ($away[$employee->id] ?? collect())->first(fn (EmployeeRequest $r) => $r->starts_on->toDateString() <= $date
                    && ($r->ends_on ?? $r->starts_on)->toDateString() >= $date);
                $shift = $employee->shift;
                $schedule = $shift?->scheduleFor($now->dayOfWeekIso);
                $startsAt = $schedule ? Carbon::parse("{$date} {$schedule['starts_at']}", $now->getTimezone()) : null;

                $state = match (true) {
                    $checkIn !== null => match ($checkIn->status) {
                        AttendanceStatus::OnTime => 'on_time',
                        AttendanceStatus::Late => 'late',
                        default => 'missing',
                    },
                    $employee->trackedSince() === null || $employee->trackedSince()->toDateString() > $date => 'not_started',
                    isset($holidays[$date]) => 'holiday',
                    $shift === null => 'no_shift',
                    ! $shift->isActiveOn($now->dayOfWeekIso) => 'rest',
                    $request?->type === RequestType::Vacation => 'vacation',
                    $request !== null => 'leave',
                    $now->lt($startsAt->copy()->addMinutes($shift->tolerance_minutes ?? 0)) => 'upcoming',
                    $now->lt($startsAt->copy()->addMinutes($shift->absence_after_minutes ?? 60)) => 'overdue',
                    default => 'missing',
                };

                return [
                    'id' => $employee->id,
                    'public_id' => $employee->getRouteKey(),
                    'name' => $employee->fullName(),
                    'office_id' => $employee->office_id,
                    'office' => $employee->office?->name ?? 'Sin oficina',
                    'shift_id' => $employee->shift_id,
                    'shift' => $shift?->name ?? 'Sin turno',
                    'area' => $employee->area?->name,
                    'state' => $state,
                    'starts_at' => $schedule['starts_at'] ?? null,
                    'check_in' => $checkIn?->recorded_at->setTimezone($now->getTimezone())->format('H:i'),
                    'minutes_late' => (int) ($checkIn?->minutes_late ?? 0),
                    'in_office' => $checkIn !== null && $checkOut === null && $checkIn->status !== AttendanceStatus::Absent,
                    'photo_url' => $this->imageUrl('web.empleados.foto.ver', $employee->photo_path, ['employee' => $employee]),
                    'until' => $request ? ($request->ends_on ?? $request->starts_on)->toDateString() : null,
                ];
            })->values();
        }

        // Por oficina o turno. Solo si hay más de uno (si no, repite el total)
        $groupBy = function (string $key, string $label) use ($rows, $count, $notScheduled): array {
            $groups = $rows->groupBy(fn (array $row) => $row[$key] ?? 0);

            if ($groups->count() < 2) {
                return [];
            }

            return $groups->map(function (Collection $group) use ($label, $count, $notScheduled) {
                $counts = $count($group);

                return [
                    'name' => $group->first()[$label],
                    'total' => $group->count(),
                    'scheduled' => $group->reject(fn (array $row) => in_array($row['state'], $notScheduled, true))->count(),
                    'registered' => $counts['on_time'] + $counts['late'],
                    'counts' => $counts,
                ];
            })->sortByDesc('total')->values()->all();
        };

        $counts = $count($rows);

        // Últimos 14 días según el horario de cada uno (como el calendario): un día laborable
        // sin entrada es falta aunque nadie haya cerrado el día. Hoy: los que ya debieron entrar.
        $from = $today->copy()->subDays($days - 1);
        $perDay = [];
        if ($active->isNotEmpty()) {
            $this->summaryForEmployees($active, $from, $today->copy(), $perDay);
        }
        $series = collect(range(0, $days - 1))->map(function (int $offset) use ($from, $perDay, $today, $counts) {
            $day = $from->copy()->addDays($offset)->toDateString();
            $tally = $perDay[$day] ?? [];
            // Hoy, lo mismo que "Así va el día" (sin registro = ya pasó su hora y no checó)
            if ($day === $today->toDateString()) {
                $tally = ['on_time' => $counts['on_time'], 'late' => $counts['late'] + $counts['overdue'], 'absent' => $counts['missing'], 'excused' => $counts['vacation'] + $counts['leave']];
            }

            return [
                'day' => $day,
                'on_time' => $tally['on_time'] ?? 0,
                'late' => $tally['late'] ?? 0,
                'absent' => $tally['absent'] ?? 0,
                'excused' => $tally['excused'] ?? 0,
            ];
        });

        $team = [
            'total' => $rows->count(),
            'scheduled' => $rows->reject(fn (array $row) => in_array($row['state'], $notScheduled, true))->count(),
            'registered' => $counts['on_time'] + $counts['late'],
            'in_office_now' => $rows->where('in_office', true)->count(),
            'counts' => $counts,
            'labels' => self::TEAM_STATES,
            'by_office' => $groupBy('office_id', 'office'),
            'by_shift' => $groupBy('shift_id', 'shift'),
            // Ficha de cada empleado, en el orden de la gráfica
            'people' => $rows->sortBy(fn (array $row) => array_search($row['state'], array_keys(self::TEAM_STATES), true))->map($person)->values(),
        ];

        // Totales del mes en curso y los empleados con más retardos
        $metrics = $active->isEmpty() ? [] : $this->summaryForEmployees($active, $today->copy()->startOfMonth(), $today->copy());
        $sum = fn (string $key) => array_sum(array_column($metrics, $key));
        $names = $active->keyBy('id');
        $month = [
            'worked_days' => $sum('worked_days'),
            'scheduled_days' => $sum('scheduled_days'),
            'lates' => $sum('lates'),
            'absences' => $sum('unjustified_absences'),
            'excused_days' => $sum('excused_days'),
            'overtime_hours' => round($sum('overtime_minutes') / 60, 1),
            'attendance_rate' => $sum('scheduled_days') > 0
                ? round($sum('worked_days') / max(1, $sum('scheduled_days') - $sum('excused_days')) * 100)
                : null,
            'top_lates' => collect($metrics)
                ->filter(fn (array $m) => $m['lates'] > 0)
                ->sortByDesc('lates')
                ->take(5)
                ->map(fn (array $m, int $id) => [
                    'id' => $id,
                    'public_id' => $names[$id]->getRouteKey(),
                    'name' => $names[$id]->fullName(),
                    'lates' => $m['lates'],
                    'minutes_late' => $m['minutes_late'],
                ])
                ->values(),
        ];

        // Puntualidad de los últimos 30 días contra los 30 anteriores
        $rate = function (Carbon $from, Carbon $to) use ($visible): ?int {
            $counts = AttendanceRecord::query()
                ->whereIn('employee_id', $visible)
                ->where('type', AttendanceType::CheckIn)
                ->whereDate('work_date', '>=', $from->toDateString())
                ->whereDate('work_date', '<=', $to->toDateString())
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');
            $onTime = (int) ($counts['on_time'] ?? 0);
            $total = $onTime + (int) ($counts['late'] ?? 0);

            return $total > 0 ? (int) round($onTime / $total * 100) : null;
        };

        // Vacaciones aprobadas en curso o que empiezan en los próximos 14 días
        $upcomingVacations = EmployeeRequest::query()
            ->whereIn('employee_id', $visible)
            ->where('status', RequestStatus::Approved)
            ->where('type', RequestType::Vacation)
            ->whereDate('ends_on', '>=', $today->toDateString())
            ->whereDate('starts_on', '<=', $today->copy()->addDays(14)->toDateString())
            ->with('employee:id,first_name,last_name')
            ->orderBy('starts_on')
            ->limit(8)
            ->get()
            ->map(fn (EmployeeRequest $vacation) => [
                'id' => $vacation->id,
                'name' => $vacation->employee?->fullName(),
                'starts_on' => $vacation->starts_on->toDateString(),
                'ends_on' => $vacation->ends_on->toDateString(),
                'ongoing' => $vacation->starts_on->lte($today),
            ]);

        return response()->json([
            // Compatibilidad: tarjetas del inicio
            'today' => [
                ...$series->last(),
                'active_employees' => $active->count(),
                'checked_in' => $team['registered'],
            ],
            'team' => $team,
            'series' => $series->values(),
            'month' => $month,
            'punctuality' => [
                'current' => $rate($today->copy()->subDays(29), $today),
                'previous' => $rate($today->copy()->subDays(59), $today->copy()->subDays(30)),
            ],
            'upcoming_vacations' => $upcomingVacations,
            'pending_requests' => EmployeeRequest::query()->whereIn('employee_id', $visible)
                ->where('status', RequestStatus::Pending)->count(),
            'pending_by_type' => EmployeeRequest::query()->whereIn('employee_id', $visible)
                ->where('status', RequestStatus::Pending)
                ->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type'),
        ]);
    }
}
