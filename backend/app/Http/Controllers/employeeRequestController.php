<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Models\AttendanceRecord;
use App\Models\RemoteWorkPeriod;
use App\Tenancy\TenantManager;
use App\Models\EmployeeRequest;
use App\Models\PayrollPeriod;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class employeeRequestController extends Controller{
    use functions;

    public function index(Request $request): JsonResponse{
        $user = $request->user();

        $requests = EmployeeRequest::query()
            ->whereIn('employee_id', $this->visibilityEmployees($user)->select('id'))
            ->with('employee:id,first_name,last_name,area_id', 'attendanceRecord')
            ->when($request->string('status')->toString(), fn ($query, $status) => $query->where('status', $status))
            ->when($request->string('type')->toString(), fn ($query, $type) => $query->where('type', $type))
            ->latest()
            ->paginate($request->integer('per_page', 25));

        $requests->getCollection()->each(fn (EmployeeRequest $item) => $item
            ->setAttribute('can_review', $this->canReview($request, $item))
            ->setAttribute('attachment_url', $this->imageUrl('web.solicitudes.adjunto', $item->attachment_path, ['employeeRequest' => $item->id])));

        return response()->json($requests);
    }

    public function store(Request $request): JsonResponse{
        $employee = $request->user()->employee();

        if (! $employee) {
            throw ValidationException::withMessages(['request' => 'Tu usuario no está ligado a un empleado.']);
        }

        $data = $request->validate([
            'type' => ['required', Rule::enum(RequestType::class)],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on', 'required_if:type,vacation'],
            // Receta, comprobante...: foto o PDF de hasta 5 MB
            'attachment' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120'],
            'expected_time' => ['nullable', 'date_format:H:i', 'required_if:type,late_arrival', 'required_if:type,early_departure'],
            'reason' => ['required', 'string', 'max:1000'],
            'attendance_record_id' => ['nullable', $this->tenantExists('attendance_records')->where('employee_id', $employee->id)],
        ]);

        PayrollPeriod::ensureOpen($data['starts_on'], $data['ends_on'] ?? null, 'starts_on');

        // Días pasados solo desde su inicio de registro: antes no hay datos ni nada que justificar.
        // A futuro (vacaciones, home office...) sí puede pedir aunque aún no haya checado.
        $since = $employee->trackedSince();
        $today = now($employee->office?->timezone ?? config('app.timezone'))->toDateString();
        if ($data['starts_on'] < $today && ($since === null || $data['starts_on'] < $since->toDateString())) {
            throw ValidationException::withMessages(['starts_on' => $since
                ? 'Solo puedes solicitar días desde tu inicio de registro ('.$since->format('d/m/Y').').'
                : 'Aún no tienes días registrados: tu registro empieza con tu primera checada.']);
        }

        // Vacaciones: los días laborables pedidos no pueden pasar de los disponibles
        // del año de servicio (los pendientes de aprobar ya están apartados)
        if ($data['type'] === RequestType::Vacation->value) {
            $from = Carbon::parse($data['starts_on']);
            $to = Carbon::parse($data['ends_on']);
            $balance = $this->vacationBalance($employee, $from);
            $requested = $this->vacationWorkingDays($employee, $from, $to);

            if ($requested === 0) {
                throw ValidationException::withMessages(['ends_on' => 'En esas fechas no tienes días laborables (descansos o festivos).']);
            }

            if ($balance['entitled'] === 0) {
                $since = $balance['next_entitlement_on'] ? ' Tendrás vacaciones a partir del '.Carbon::parse($balance['next_entitlement_on'])->format('d/m/Y').'.' : '';

                throw ValidationException::withMessages(['ends_on' => 'Aún no cumples un año de antigüedad.'.$since]);
            }

            if ($requested > $balance['available']) {
                throw ValidationException::withMessages([
                    'ends_on' => "Pediste {$requested} días laborables y te quedan {$balance['available']} de {$balance['entitled']} en este año de servicio.",
                ]);
            }
        }

        if ($data['type'] === RequestType::HomeOffice->value) {
            $this->ensureHomeOfficeQuota($employee, Carbon::parse($data['starts_on']), Carbon::parse($data['ends_on'] ?? $data['starts_on']));
        }

        unset($data['attachment']);
        $employeeRequest = EmployeeRequest::query()->create([...$data, 'employee_id' => $employee->id]);
        $employeeRequest->forceFill([
            'status' => RequestStatus::Pending,
            'attachment_path' => $request->hasFile('attachment')
                ? $this->storeImage($request->file('attachment'), app(TenantManager::class)->currentOrFail()->id, 'attachments')
                : null,
        ])->save();
        $this->notifyRequestSubmitted($employeeRequest);

        return response()->json($employeeRequest, 201);
    }

    public function review(Request $request, EmployeeRequest $employeeRequest): JsonResponse{
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            // Rechazar pide motivo (el empleado lo ve); el dueño puede omitirlo
            'notes' => [$request->user()->is_owner ? 'nullable' : 'required_if:decision,rejected', 'nullable', 'string', 'max:1000'],
        ], [
            'notes.required_if' => 'Escribe el motivo del rechazo; el empleado lo verá.',
        ]);

        abort_unless($this->canReview($request, $employeeRequest), 403, $employeeRequest->type === RequestType::Vacation
            ? 'Solo el dueño o un administrador pueden autorizar vacaciones.'
            : 'No puedes autorizar esta solicitud.');

        if ($employeeRequest->status !== RequestStatus::Pending) {
            throw ValidationException::withMessages(['decision' => 'Esta solicitud ya fue revisada.']);
        }

        if ($data['decision'] === 'approved') {
            PayrollPeriod::ensureOpen($employeeRequest->starts_on, $employeeRequest->ends_on, 'decision');
        }

        $employeeRequest->forceFill([
            'status' => RequestStatus::from($data['decision']),
            'reviewed_by_user_id' => $request->user()->id,
            'reviewed_at' => now(),
            'review_notes' => $data['notes'] ?? null,
        ])->save();

        // Una justificación aprobada hace que el retardo/falta no cuente para bonos
        if ($employeeRequest->status === RequestStatus::Approved) {
            $query = AttendanceRecord::query()->where('employee_id', $employeeRequest->employee_id);

            if ($employeeRequest->attendance_record_id) {
                $query->whereKey($employeeRequest->attendance_record_id)->update(['is_justified' => true]);
            } elseif (in_array($employeeRequest->type, [RequestType::Justification, RequestType::LateArrival, RequestType::EarlyDeparture], true)) {
                $query->whereDate('work_date', '>=', $employeeRequest->starts_on)
                    ->whereDate('work_date', '<=', $employeeRequest->ends_on ?? $employeeRequest->starts_on)
                    ->update(['is_justified' => true]);
            }
        }

        // Home office aprobado: esos días no piden geocerca
        if ($employeeRequest->status === RequestStatus::Approved && $employeeRequest->type === RequestType::HomeOffice) {
            RemoteWorkPeriod::query()->create([
                'employee_id' => $employeeRequest->employee_id,
                'starts_on' => $employeeRequest->starts_on,
                'ends_on' => $employeeRequest->ends_on ?? $employeeRequest->starts_on,
                'reason' => 'Solicitud de home office #'.$employeeRequest->id,
            ]);
        }

        $employeeRequest->loadMissing('employee');
        $this->notifyRequestReviewed($employeeRequest, $request->user());
        $this->logActivity(
            $data['decision'],
            $employeeRequest,
            sprintf(
                '%s %s de %s',
                $data['decision'] === 'approved' ? 'Aprobó' : 'Rechazó',
                mb_strtolower($employeeRequest->type->label()),
                $employeeRequest->employee?->fullName(),
            ).($data['notes'] ?? null ? ": {$data['notes']}" : ''),
        );

        return response()->json($employeeRequest);
    }

    /** Adjunto de la solicitud: lo ve el empleado que la hizo y quien puede revisarla. */
    public function attachment(Request $request, EmployeeRequest $employeeRequest){
        $user = $request->user();
        abort_unless(
            $employeeRequest->employee_id === $user->employee_id || $this->visibilityCanSeeEmployee($user, $employeeRequest->employee_id),
            404,
        );

        return $this->imageResponse($employeeRequest->attachment_path) ?? abort(404);
    }

    /**
     * Días laborables de home office del mes (aprobados + pendientes) más los
     * pedidos no pueden pasar del cupo mensual que asignó RH.
     */
    private function ensureHomeOfficeQuota($employee, Carbon $from, Carbon $to): void{
        if (! $from->isSameMonth($to)) {
            throw ValidationException::withMessages(['ends_on' => 'Pide los días de home office de un mes a la vez.']);
        }

        $quota = (int) $employee->home_office_days_per_month;
        if ($quota === 0) {
            throw ValidationException::withMessages(['type' => 'No tienes días de home office asignados. Pregunta a RH.']);
        }

        $requested = $this->vacationWorkingDays($employee, $from, $to);
        if ($requested === 0) {
            throw ValidationException::withMessages(['ends_on' => 'En esas fechas no tienes días laborables.']);
        }

        $used = $this->homeOfficeDaysUsed($employee, $from);
        if ($used + $requested > $quota) {
            throw ValidationException::withMessages([
                'ends_on' => "Pediste {$requested} días y te quedan ".max(0, $quota - $used)." de {$quota} este mes.",
            ]);
        }
    }

    private function canReview(Request $request, EmployeeRequest $employeeRequest): bool{
        $user = $request->user();

        if ($employeeRequest->employee_id === $user->employee_id) {
            return false;
        }

        $permission = $employeeRequest->type === RequestType::Vacation ? Permission::VacationsApprove : Permission::RequestsApprove;

        return $user->can($permission->value) && $this->visibilityCanSeeEmployee($user, $employeeRequest->employee_id);
    }
}
