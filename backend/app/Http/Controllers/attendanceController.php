<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceChannel;
use App\Enums\AttendanceType;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\PayrollPeriod;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

class attendanceController extends Controller{
    use functions;

    public function index(Request $request): JsonResponse{
        $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $visible = $this->visibilityEmployees($request->user())->select('id');

        $records = AttendanceRecord::query()
            ->whereIn('employee_id', $visible)
            ->with('employee:id,first_name,last_name,employee_code,area_id', 'office:id,name,latitude,longitude,geofence_radius,timezone')
            ->whereDate('work_date', '>=', $request->date('from') ?? now()->startOfMonth())
            ->whereDate('work_date', '<=', $request->date('to') ?? now())
            ->when($request->integer('employee_id'), fn ($query, $id) => $query->where('employee_id', $id))
            ->when($request->string('status')->toString(), fn ($query, $status) => $query->where('status', $status))
            ->latest('recorded_at')
            ->paginate(min(1000, max(1, $request->integer('per_page', 50))))
            ->through(fn (AttendanceRecord $record) => $record->setAttribute('photo_url', $this->imageUrl('web.asistencia.foto', $record->photo_path, ['record' => $record->id])));

        return response()->json($records);
    }

    /** Foto del lugar de trabajo que tomó el empleado al checar: la ve él y quien ve a ese empleado. */
    public function photo(Request $request, AttendanceRecord $record){
        $user = $request->user();
        abort_unless($record->employee_id === $user->employee_id || $this->visibilityCanSeeEmployee($user, $record->employee_id), 404);

        return $this->imageResponse($record->photo_path) ?? abort(404);
    }

    /**
     * Registro manual (olvidó checar, falla del kiosko). Aplica las mismas reglas de turno.
     */
    public function storeManual(Request $request): JsonResponse{
        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'recorded_at' => ['required', 'date', 'before_or_equal:now'],
            'reason' => $this->reasonRule($request),
        ]);

        abort_unless($this->visibilityCanSeeEmployee($request->user(), $data['employee_id']), 404);

        $employee = Employee::query()->with('office')->findOrFail($data['employee_id']);
        // La hora que escribe RH es la de la oficina del empleado. Sin oficina (carga masiva sin
        // organizar) se usa la de la empresa, y registerAttendance responde que falta organizarlo.
        $timezone = $employee->office?->timezone ?? app(TenantManager::class)->currentOrFail()->timezone;
        $at = Carbon::parse($data['recorded_at'], $timezone);
        PayrollPeriod::ensureOpen($at->toDateString(), field: 'recorded_at');

        $record = $this->registerAttendance($employee, AttendanceChannel::Manual, [], $at);

        if ($record->wasRecentlyCreated) {
            $this->logActivity('manual_punch', $record, sprintf(
                'Registró manualmente %s de %s a las %s',
                mb_strtolower($record->type->label()),
                $employee->fullName(),
                $at->format('d/m/Y H:i'),
            ).$this->reasonSuffix($data));
        }

        return response()->json($this->presentPunch($record), $record->wasRecentlyCreated ? 201 : 200);
    }

    public function justify(Request $request, AttendanceRecord $record): JsonResponse{
        abort_unless($this->visibilityCanSeeEmployee($request->user(), $record->employee_id), 404);
        PayrollPeriod::ensureOpen($record->work_date, field: 'is_justified');

        $data = $request->validate(['is_justified' => ['required', 'boolean'], 'reason' => $this->reasonRule($request)]);
        $record->update(['is_justified' => $data['is_justified']]);
        $record->loadMissing('employee');

        $this->logActivity(
            $record->is_justified ? 'justified' : 'unjustified',
            $record,
            ($record->is_justified ? 'Justificó ' : 'Quitó la justificación de ')
                .mb_strtolower($record->status->label()).' de '.$record->employee?->fullName().' del '.$record->work_date->format('d/m/Y')
                .$this->reasonSuffix($data),
        );

        return response()->json($this->presentPunch($record));
    }

    /**
     * Corrige la hora de una checada y recalcula retardo, salida anticipada y
     * tiempo extra (p. ej. RH pone la salida a las 22:00 → 4 h extra).
     */
    public function update(Request $request, AttendanceRecord $record): JsonResponse{
        abort_unless($this->visibilityCanSeeEmployee($request->user(), $record->employee_id), 404);
        PayrollPeriod::ensureOpen($record->work_date, field: 'time');

        $data = $request->validate([
            'time' => ['required', 'date_format:H:i'],
            'reason' => $this->reasonRule($request),
        ]);

        $record->loadMissing('employee.shift', 'office', 'shift');
        $shift = $record->shift ?? $record->employee->shift;
        $timezone = $record->office?->timezone ?? config('app.timezone');
        $workDate = Carbon::parse($record->work_date->toDateString(), $timezone);
        [$start, $end] = $this->shiftBoundsFor($shift, $workDate);

        $at = $workDate->copy()->setTimeFromTimeString($data['time']);
        // Salida de un turno nocturno: la hora cae al día siguiente
        if ($record->type === AttendanceType::CheckOut && ! $end->isSameDay($start) && $at->lt($start)) {
            $at->addDay();
        }
        if ($at->isFuture()) {
            throw ValidationException::withMessages(['time' => 'La hora no puede ser posterior a este momento.']);
        }

        $before = $record->recorded_at->copy()->setTimezone($timezone)->format('H:i');
        $record->update([
            'recorded_at' => $at->copy()->utc(),
            ...$this->punchMetrics($shift, $record->type, $start, $end, $at),
        ]);

        $this->logActivity('manual_punch', $record, sprintf(
            'Corrigió %s de %s del %s: %s → %s',
            mb_strtolower($record->type->label()),
            $record->employee->fullName(),
            $record->work_date->format('d/m/Y'),
            $before,
            $data['time'],
        ).$this->reasonSuffix($data));

        return response()->json($this->presentPunch($record));
    }

    public function destroy(Request $request, AttendanceRecord $record): JsonResponse{
        abort_unless($this->visibilityCanSeeEmployee($request->user(), $record->employee_id), 404);
        PayrollPeriod::ensureOpen($record->work_date, field: 'reason');

        $data = $request->validate(['reason' => $this->reasonRule($request)]);
        $record->loadMissing('employee', 'office');
        $time = $record->recorded_at->copy()->setTimezone($record->office?->timezone ?? config('app.timezone'))->format('H:i');

        $this->logActivity('manual_punch', $record, sprintf(
            'Eliminó %s de %s del %s (%s)',
            mb_strtolower($record->type->label()),
            $record->employee->fullName(),
            $record->work_date->format('d/m/Y'),
            $time,
        ).$this->reasonSuffix($data), employeeId: $record->employee_id);

        $record->delete();

        return response()->json(status: 204);
    }

    /** Justifica una falta sin checada: permiso de justificación ya aprobado para ese día. */
    public function justifyDay(Request $request): JsonResponse{
        $data = $request->validate([
            'employee_id' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'reason' => $this->reasonRule($request),
        ]);

        abort_unless($this->visibilityCanSeeEmployee($request->user(), $data['employee_id']), 404);
        PayrollPeriod::ensureOpen($data['date'], field: 'date');
        $employee = Employee::query()->findOrFail($data['employee_id']);
        // RH justificando un día es lo primero que pasó: desde ahí se cuenta su registro
        $employee->startTrackingOn($data['date']);

        $justification = new EmployeeRequest([
            'employee_id' => $employee->id,
            'type' => RequestType::Justification,
            'starts_on' => $data['date'],
            'ends_on' => $data['date'],
            'reason' => $data['reason'] ?? 'Justificado por RH',
        ]);
        $justification->forceFill([
            'status' => RequestStatus::Approved,
            'reviewed_by_user_id' => $request->user()->id,
            'reviewed_at' => now(),
        ])->save();

        $this->logActivity('justified', $justification, sprintf(
            'Justificó la falta de %s del %s',
            $employee->fullName(),
            Carbon::parse($data['date'])->format('d/m/Y'),
        ).$this->reasonSuffix($data), employeeId: $employee->id);

        return response()->json(['id' => $justification->id], 201);
    }

    public function unjustifyDay(Request $request, EmployeeRequest $employeeRequest): JsonResponse{
        abort_unless($this->visibilityCanSeeEmployee($request->user(), $employeeRequest->employee_id), 404);
        abort_unless(
            $employeeRequest->type === RequestType::Justification
                && ($employeeRequest->ends_on === null || $employeeRequest->ends_on->isSameDay($employeeRequest->starts_on)),
            404,
        );
        PayrollPeriod::ensureOpen($employeeRequest->starts_on, field: 'reason');

        $data = $request->validate(['reason' => $this->reasonRule($request)]);
        $employeeRequest->loadMissing('employee');

        $this->logActivity('unjustified', $employeeRequest, sprintf(
            'Quitó la justificación de %s del %s',
            $employeeRequest->employee?->fullName(),
            $employeeRequest->starts_on->format('d/m/Y'),
        ).$this->reasonSuffix($data), employeeId: $employeeRequest->employee_id);

        $employeeRequest->delete();

        return response()->json(status: 204);
    }

    /** Motivo de una corrección: obligatorio para RH/admin, opcional para el dueño. */
    private function reasonRule(Request $request): array{
        return [$request->user()->is_owner ? 'nullable' : 'required', 'string', 'max:300'];
    }

    private function reasonSuffix(array $data): string{
        return filled($data['reason'] ?? null) ? ' · Motivo: '.trim($data['reason']) : '';
    }
}
