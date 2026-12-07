<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Enums\Permission;
use App\Enums\WorkMode;
use App\Jobs\GenerateBadgeSheets;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\RemoteWorkPeriod;
use App\Models\User;
use App\Support\BadgeSheets;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class employeeController extends Controller{
    use functions;

    public function index(Request $request): JsonResponse{
        $employees = $this->visibilityEmployees($request->user())
            ->with('office:id,name', 'shift:id,name,starts_at,ends_at,day_schedules', 'area:id,name,color')
            ->when($request->string('search')->toString(), fn ($query, $search) => $query->where(fn ($q) => $q
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('employee_code', 'like', "%{$search}%")))
            ->when($request->string('status')->toString(), fn ($query, $status) => $query->where('status', $status))
            ->when($request->integer('area_id'), fn ($query, $areaId) => $query->where('area_id', $areaId))
            ->orderBy('first_name')
            ->paginate(min(1000, max(1, $request->integer('per_page', 25))));

        $users = User::query()->where('company_id', $request->user()->company_id)
            ->whereIn('employee_id', $employees->pluck('id'))
            ->get()
            ->keyBy('employee_id');

        // Fuera del límite del plan: se listan, pero bloqueados
        $locked = $this->planSeatsLockedEmployeeIds($request->user()->company);

        $employees->getCollection()->each(fn (Employee $employee) => $employee
            ->setAttribute('user_id', $users->get($employee->id)?->id)
            ->setAttribute('app_status', User::appStatusOf($users->get($employee->id)))
            ->setAttribute('locked_by_plan', in_array($employee->id, $locked, true))
            ->setAttribute('needs_setup', $employee->needsSetup()));

        return response()->json([
            ...$employees->toArray(),
            // Activos sin fecha de ingreso: si ya trabajaban antes del sistema, RH debe capturarla (vacaciones)
            'without_hired_on' => Employee::query()->where('status', EmployeeStatus::Active)->whereNull('hired_on')->count(),
        ]);
    }

    public function show(Request $request, Employee $employee): JsonResponse{
        abort_unless($this->visibilityCanSeeEmployee($request->user(), $employee->id), 404);

        $employee->load('office', 'shift', 'area', 'managedAreas:id,name', 'remoteWorkPeriods', 'devices');

        if ($request->user()->can(Permission::PayrollManage->value)) {
            $employee->makeVisible('salary');
        }

        $user = User::query()->where('company_id', $employee->company_id)->where('employee_id', $employee->id)->first();

        return response()->json([
            ...$employee->toArray(),
            'locked_by_plan' => $employee->isActive() && $this->planSeatsIsLocked($request->user()->company, $employee->id),
            'needs_setup' => $employee->needsSetup(),
            'vacation' => $this->vacationBalance($employee),
            'photo_url' => $this->photoUrl($employee),
            'badge_issued_at' => $employee->badge_issued_at,
            'badge_expires_on' => $employee->badge_expires_on,
            // QR del frente de la credencial, para previsualizarla en pantalla.
            'badge_qr' => $employee->badge_token ? BadgeSheets::qr($employee->badge_token) : null,
            'user' => $this->userSummary($user),
        ]);
    }

    /**
     * Alta. Con "Acceso a la app" encendido basta su correo: se le crea el
     * usuario y recibe el código de empresa y una contraseña temporal.
     * Sin app, checa en el kiosko con su PIN o credencial.
     */
    public function store(Request $request): JsonResponse{
        $company = app(TenantManager::class)->currentOrFail();

        if (Employee::query()->where('status', EmployeeStatus::Active)->count() >= $company->employeeLimit()) {
            throw ValidationException::withMessages([
                'employee' => $company->limitReachedMessage('employees'),
            ]);
        }

        $data = $this->validated($request);

        $employee = new Employee($data);

        // Con app, el empleado crea su propio PIN en su primer acceso
        if (! empty($data['pin'])) {
            $employee->setPin($data['pin']);
        }

        $employee->save();
        $employee->issueBadge();

        if ($request->boolean('app_access')) {
            $this->enableAppAccess($employee, $data['email']);
        }

        return response()->json([
            ...$employee->load('office', 'shift', 'area')->toArray(),
            'app_access' => $request->boolean('app_access'),
        ], 201);
    }

    /**
     * Interruptor "Acceso a la app" en la ficha del empleado.
     */
    public function appAccess(Request $request, Employee $employee): JsonResponse{
        $data = $request->validate([
            'enabled' => ['required', 'boolean'],
            'email' => ['required_if:enabled,true', 'nullable', 'email', 'max:190'],
        ], [
            'email.required_if' => 'Escribe el correo del empleado para darle acceso a la app.',
        ]);

        if ($data['enabled']) {
            if (! $employee->isActive()) {
                throw ValidationException::withMessages(['enabled' => 'Solo los empleados activos pueden tener la app.']);
            }
            $this->enableAppAccess($employee, $data['email']);
            $employee->forceFill(['email' => $data['email']])->save();
        } else {
            $this->disableAppAccess($employee);
        }

        return response()->json(['user' => $this->userSummary($this->appAccessUserOf($employee))]);
    }

    public function resendAccess(Employee $employee): JsonResponse{
        $this->resendAppAccess($employee);

        return response()->json(['message' => 'Enviamos al empleado una nueva contraseña temporal.']);
    }

    public function update(Request $request, Employee $employee): JsonResponse{
        $data = $this->validated($request, $employee);

        $today = now($employee->office?->timezone ?? config('app.timezone'))->toDateString();

        // Baja: RH elige el día (renunció el 15 y lo captura el 20); hasta ahí se paga y se cuenta
        if (($data['status'] ?? null) === EmployeeStatus::Terminated->value && $employee->terminated_on === null) {
            $data['terminated_on'] ??= $today;
        }

        $wasActive = $employee->status === EmployeeStatus::Active;
        $wasTerminated = $employee->status === EmployeeStatus::Terminated;
        $rehiredOn = $data['rehired_on'] ?? $today;
        unset($data['rehired_on']);
        // La fecha de baja solo aplica a quien está (o queda) dado de baja
        if (($data['status'] ?? $employee->status->value) !== EmployeeStatus::Terminated->value) {
            unset($data['terminated_on']);
        }
        $employee->fill($data);

        if ($employee->status === EmployeeStatus::Active && $employee->needsSetup()) {
            throw ValidationException::withMessages(['status' => 'Completa oficina, turno, área y tipo antes de activarlo.']);
        }

        // Activar o reactivar ocupa un lugar del plan: sin revisarlo, el reactivado
        // (id más antiguo) le quitaría su lugar a otro activo (planSeatsLockedEmployeeIds)
        if ($employee->status === EmployeeStatus::Active && ! $wasActive) {
            $company = app(TenantManager::class)->currentOrFail();
            if (Employee::query()->where('status', EmployeeStatus::Active)->count() >= $company->employeeLimit()) {
                throw ValidationException::withMessages(['status' => $company->limitReachedMessage('employees')]);
            }
            // Reingreso: sus datos cuentan desde ese día; el hueco desde la baja no son faltas
            if ($wasTerminated) {
                if ($employee->terminated_on && $rehiredOn <= $employee->terminated_on->toDateString()) {
                    throw ValidationException::withMessages(['rehired_on' => 'El reingreso debe ser después de su baja ('.$employee->terminated_on->format('d/m/Y').').']);
                }
                $employee->tracking_starts_on = $rehiredOn;
            }
            $employee->terminated_on = null;
        }

        if (isset($data['pin'])) {
            $employee->setPin($data['pin']);
        }

        $employee->save();

        // Al dar de baja, también se bloquea su acceso a la app / web
        if ($employee->status === EmployeeStatus::Terminated) {
            User::query()->where('company_id', $employee->company_id)->where('employee_id', $employee->id)
                ->whereNull('blocked_at')->each(function (User $user) {
                    $user->forceFill(['blocked_at' => now()])->save();
                    $user->tokens()->delete();
                });
        }

        return response()->json($employee->load('office', 'shift', 'area'));
    }

    public function destroy(Employee $employee): JsonResponse{
        $employee->update(['status' => EmployeeStatus::Terminated, 'terminated_on' => now()->toDateString()]);
        $employee->delete();

        return response()->json(status: 204);
    }

    /**
     * Invalida la credencial anterior y genera un QR nuevo (credencial perdida).
     */
    public function reissueBadge(Employee $employee): JsonResponse{
        $employee->issueBadge();

        return response()->json(['message' => 'Credencial regenerada. La anterior ya no funciona.']);
    }

    public function badge(Request $request, Employee $employee): Response{
        if (! $employee->badgeIsValid()) {
            $employee->issueBadge();
        }

        $this->logActivity('downloaded', $employee, "Descargó la credencial de {$employee->fullName()}");

        return app(BadgeSheets::class)->pdf([$employee->load('area', 'office')], app(TenantManager::class)->currentOrFail(), $request->query('orientation'))
            ->download("credencial-{$employee->employee_code}.pdf");
    }

    /**
     * Credencial tal como se ve en pantalla: el navegador captura el frente y
     * el reverso del preview y se pegan al PDF, idénticos al que se imprimió.
     */
    public function badgeCapture(Request $request, Employee $employee): Response{
        $data = $request->validate([
            'front' => ['required', 'string', 'max:4000000'],
            'back' => ['required', 'string', 'max:4000000'],
            'orientation' => ['nullable', 'string'],
        ]);

        $this->logActivity('downloaded', $employee, "Descargó la credencial de {$employee->fullName()}");

        // Hoja Carta: frente y reverso unidos en una pieza para recortar y doblar
        return Pdf::loadView('pdf.badge-capture', [
            'sheets' => [['employee' => $employee, 'front' => $data['front'], 'back' => $data['back']]],
            'orientation' => BadgeSheets::orientation($data['orientation'] ?? null),
            'company' => app(TenantManager::class)->currentOrFail(),
        ])->setPaper('letter')
            ->download("credencial-{$employee->employee_code}.pdf");
    }

    /** Impresión masiva: se arma en la cola; el panel consulta badgesStatus y descarga con badgesDownload. */
    public function badges(Request $request): JsonResponse{
        $data = $request->validate([
            'employee_ids' => ['required', 'array', 'max:200'],
            'employee_ids.*' => ['integer'],
            'orientation' => ['nullable', 'string'],
        ]);

        $ids = Employee::query()->whereIn('id', $data['employee_ids'])->pluck('id')->all();
        $company = app(TenantManager::class)->currentOrFail();
        $token = (string) Str::uuid();

        Cache::put(GenerateBadgeSheets::cacheKey($token), [
            'status' => 'pending',
            'company_id' => $company->id,
            'user_id' => $request->user()->id,
        ], now()->addHour());
        GenerateBadgeSheets::dispatch($company->id, $token, $ids, BadgeSheets::orientation($data['orientation'] ?? null));

        $this->logActivity('downloaded', description: 'Descargó '.count($ids).' credenciales para imprimir');

        return response()->json(['token' => $token, 'count' => count($ids)], 202);
    }

    public function badgesStatus(Request $request, string $token): JsonResponse{
        $state = $this->badgesState($request, $token);

        return response()->json(['status' => $state['status']]);
    }

    public function badgesDownload(Request $request, string $token): BinaryFileResponse{
        abort_unless($this->badgesState($request, $token)['status'] === 'ready', 404);
        $path = GenerateBadgeSheets::path($token);
        abort_unless(Storage::disk('local')->exists($path), 404);

        // Se descarga una vez y se borra; los que nadie descarga los limpia el siguiente GenerateBadgeSheets
        Cache::forget(GenerateBadgeSheets::cacheKey($token));

        return response()->download(Storage::disk('local')->path($path), 'credenciales.pdf')->deleteFileAfterSend();
    }

    /** Solo quien lo pidió, en su empresa. */
    private function badgesState(Request $request, string $token): array{
        $state = Cache::get(GenerateBadgeSheets::cacheKey($token));
        abort_unless(
            $state
                && $state['company_id'] === app(TenantManager::class)->currentOrFail()->id
                && $state['user_id'] === $request->user()->id,
            404,
        );

        return $state;
    }

    public function storeRemotePeriod(Request $request, Employee $employee): JsonResponse{
        $data = $request->validate([
            'starts_on' => ['required', 'date'],
            'ends_on' => ['nullable', 'date', 'after_or_equal:starts_on'],
            'weekdays' => ['nullable', 'array'],
            'weekdays.*' => ['integer', 'between:1,7'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        return response()->json($employee->remoteWorkPeriods()->create($data), 201);
    }

    public function destroyRemotePeriod(Employee $employee, RemoteWorkPeriod $period): JsonResponse{
        abort_unless($period->employee_id === $employee->id, 404);
        $period->delete();

        return response()->json(status: 204);
    }

    /**
     * Foto del empleado: se ve en su ficha y en la credencial. El gerente
     * solo la ve si puede ver al empleado y solo su equipo puede cambiarla.
     */
    public function photo(Request $request, Employee $employee): \Symfony\Component\HttpFoundation\Response{
        abort_unless($this->visibilityCanSeeEmployee($request->user(), $employee->id), 404);

        $response = $this->imageResponse($employee->photo_path);

        abort_if($response === null, 404);

        return $response;
    }

    public function updatePhoto(Request $request, Employee $employee): JsonResponse{
        abort_unless($this->visibilityCanSeeEmployee($request->user(), $employee->id), 404);

        $data = $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ], [
            'photo.required' => 'Selecciona una imagen.',
            'photo.image' => 'La foto debe ser una imagen.',
            'photo.mimes' => 'Usa una imagen JPG, PNG o WebP.',
            'photo.max' => 'La foto no puede pesar más de 2 MB.',
        ]);

        $employee->forceFill([
            'photo_path' => $this->storeImage($data['photo'], $employee->company_id, 'photos', $employee->photo_path),
        ])->save();

        $this->logActivity('updated', $employee, 'Cambió la foto de '.$employee->fullName());

        return response()->json([
            'message' => 'Foto actualizada.',
            'photo_url' => $this->photoUrl($employee),
        ]);
    }

    public function destroyPhoto(Request $request, Employee $employee): JsonResponse{
        abort_unless($this->visibilityCanSeeEmployee($request->user(), $employee->id), 404);

        $this->deleteImage($employee->photo_path);
        $employee->forceFill(['photo_path' => null])->save();

        $this->logActivity('updated', $employee, 'Quitó la foto de '.$employee->fullName());

        return response()->json([
            'message' => 'Foto eliminada.',
            'photo_url' => null,
        ]);
    }

    private function photoUrl(Employee $employee): ?string{
        return $this->imageUrl('web.empleados.foto.ver', $employee->photo_path, ['employee' => $employee]);
    }

    private function userSummary(?User $user): ?array{
        return $user ? [
            'id' => $user->id,
            'email' => $user->email,
            'role' => $user->primaryRole()->value,
            'role_label' => $user->primaryRole()->label(),
            'app_access' => $user->app_access,
            'web_access' => $user->web_access,
            'must_change_password' => $user->must_change_password,
            'app_status' => User::appStatusOf($user),
            'blocked_at' => $user->blocked_at,
            'last_login_at' => $user->last_login_at,
        ] : null;
    }
    private function validated(Request $request, ?Employee $employee = null): array{
        $required = $employee ? 'sometimes' : 'required';

        // El sueldo solo lo toca quien administra sueldos
        if (! $request->user()->can(Permission::PayrollManage->value)) {
            $request->request->remove('salary');
            $request->request->remove('salary_period');
            $request->json()?->remove('salary');
            $request->json()?->remove('salary_period');
        }

        // Ingreso e inicio de registro no pueden quedar después de su primera checada (la ocultarían).
        // Tras un reingreso solo cuentan las checadas desde su inicio de registro actual.
        $records = $employee ? AttendanceRecord::query()->where('employee_id', $employee->id)
            ->when($employee->tracking_starts_on, fn ($q) => $q->whereDate('work_date', '>=', $employee->tracking_starts_on)) : null;
        $firstRecord = $records ? (clone $records)->min('work_date') : null;
        $firstRecord = $firstRecord ? substr((string) $firstRecord, 0, 10) : null;
        // La baja no puede ser antes de su última checada ni futura
        $lastRecord = $records ? $records->max('work_date') : null;
        $lastRecord = $lastRecord ? substr((string) $lastRecord, 0, 10) : null;
        $today = now($employee?->office?->timezone ?? config('app.timezone'))->toDateString();

        return $request->validate([
            'first_name' => [$required, 'string', 'max:80'],
            'last_name' => [$required, 'string', 'max:80'],
            'phone' => ['nullable', 'string', 'max:30'],
            'position' => ['nullable', 'string', 'max:120'],
            'office_id' => [$required, $this->tenantExists('offices')],
            'shift_id' => [$required, $this->tenantExists('shifts')->where('office_id', $request->input('office_id', $employee?->office_id))],
            'area_id' => [$required, $this->tenantExists('areas')],
            'status' => ['sometimes', Rule::enum(EmployeeStatus::class)],
            'employment_type' => [$required, Rule::enum(EmploymentType::class)],
            'work_mode' => [$required, Rule::enum(WorkMode::class)],
            // Días de home office que puede pedir al mes desde la app (0 = ninguno)
            'home_office_days_per_month' => ['sometimes', 'integer', 'min:0', 'max:31'],
            // Antigüedad (vacaciones, sueldo); vacío = se llena con su primera checada
            'hired_on' => ['nullable', 'date', ...($firstRecord ? ["before_or_equal:{$firstRecord}"] : [])],
            'terminated_on' => ['sometimes', 'nullable', 'date', "before_or_equal:{$today}", ...($lastRecord ? ["after_or_equal:{$lastRecord}"] : [])],
            'rehired_on' => ['sometimes', 'date', "before_or_equal:{$today}"],
            // Desde cuándo se cuentan asistencias y faltas; vacío = se llena con su primera checada
            'tracking_starts_on' => ['sometimes', $firstRecord ? 'required' : 'nullable', 'date', ...($firstRecord ? ["before_or_equal:{$firstRecord}"] : [])],
            'contract_ends_on' => ['nullable', 'date', 'required_if:employment_type,temporary'],
            'badge_expires_on' => ['nullable', 'date'],
            'app_access' => ['sometimes', 'boolean'],
            // Con app, el correo es su usuario
            'email' => [Rule::requiredIf(! $employee && $request->boolean('app_access')), 'nullable', 'email', 'max:190'],
            // PIN para el kiosko: obligatorio en el alta si no tendrá app (con app lo crea él)
            'pin' => [$employee ? 'sometimes' : Rule::requiredIf(! $request->boolean('app_access')), 'nullable', 'digits:6'],
            'salary' => ['nullable', 'numeric', 'min:0'],
            // daily: sueldo diario (el más común en México)
            'salary_period' => ['nullable', 'in:daily,weekly,biweekly,monthly'],
        ], [
            'shift_id.exists' => 'El turno debe pertenecer a la oficina seleccionada.',
            'contract_ends_on.required_if' => 'Los empleados temporales necesitan fecha de fin de contrato.',
            'email.required' => 'Escribe el correo del empleado para darle acceso a la app.',
            'pin.required' => 'Asigna un PIN de 6 dígitos para que pueda checar en el kiosko.',
            'pin.digits' => 'El PIN debe tener 6 dígitos.',
            'hired_on.before_or_equal' => 'Su primera checada es del '.($firstRecord ? date('d/m/Y', strtotime($firstRecord)) : '').': el ingreso no puede ser posterior.',
            'terminated_on.before_or_equal' => 'La baja no puede ser una fecha futura.',
            'terminated_on.after_or_equal' => 'Tiene checadas hasta el '.($lastRecord ? date('d/m/Y', strtotime($lastRecord)) : '').': la baja no puede ser antes.',
            'rehired_on.before_or_equal' => 'El reingreso no puede ser una fecha futura.',
            'tracking_starts_on.required' => 'Ya tiene checadas: el inicio de registro no puede quedar vacío.',
            'tracking_starts_on.before_or_equal' => 'Su primera checada es del '.($firstRecord ? date('d/m/Y', strtotime($firstRecord)) : '').': el inicio de registro no puede ser posterior.',
        ]);
    }
}
