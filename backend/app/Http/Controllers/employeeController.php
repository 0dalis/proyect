<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Enums\Permission;
use App\Enums\WorkMode;
use App\Models\Company;
use App\Models\Employee;
use App\Models\RemoteWorkPeriod;
use App\Models\User;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class employeeController extends Controller{
    use functions;

    /** Credencial CR80 (85.6 x 54 mm) medida en puntos. */
    private const BADGE_SIZES = [
        'horizontal' => [242.65, 153.07],
        'vertical' => [153.07, 242.65],
    ];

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
            ->paginate($request->integer('per_page', 25));

        $userIds = User::query()->where('company_id', $request->user()->company_id)
            ->whereIn('employee_id', $employees->pluck('id'))
            ->pluck('id', 'employee_id');

        // Fuera del límite del plan: se listan, pero bloqueados
        $locked = $this->planSeatsLockedEmployeeIds($request->user()->company);

        $employees->getCollection()->each(fn (Employee $employee) => $employee
            ->setAttribute('user_id', $userIds[$employee->id] ?? null)
            ->setAttribute('locked_by_plan', in_array($employee->id, $locked, true))
            ->setAttribute('needs_setup', $employee->needsSetup()));

        return response()->json($employees);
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
            'badge_qr' => $employee->badge_token ? $this->badgeQr($employee->badge_token) : null,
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
                'employee' => "Tu plan permite {$company->employeeLimit()} empleados activos. Agrega un bloque de empleados para continuar.",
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

        if (($data['status'] ?? null) === EmployeeStatus::Terminated->value && $employee->terminated_on === null) {
            $data['terminated_on'] = now()->toDateString();
        }

        $employee->fill($data);

        if ($employee->status === EmployeeStatus::Active && $employee->needsSetup()) {
            throw ValidationException::withMessages(['status' => 'Completa oficina, turno, área y tipo antes de activarlo.']);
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

        return $this->badgePdf([$employee->load('area', 'office')], app(TenantManager::class)->currentOrFail(), $this->badgeOrientation($request->query('orientation')))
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

        [$width, $height] = self::BADGE_SIZES[$this->badgeOrientation($data['orientation'] ?? null)];

        return Pdf::loadView('pdf.badge-capture', [
            'front' => $data['front'],
            'back' => $data['back'],
            'width' => $width,
            'height' => $height,
        ])->setPaper([0, 0, $width, $height])
            ->download("credencial-{$employee->employee_code}.pdf");
    }

    public function badges(Request $request): Response{
        $request->validate([
            'employee_ids' => ['required', 'array', 'max:200'],
            'orientation' => ['nullable', 'string'],
        ]);

        $employees = Employee::query()->with('area', 'office')->whereIn('id', $request->input('employee_ids'))->get()
            ->each(fn (Employee $employee) => $employee->badgeIsValid() || $employee->issueBadge());

        $this->logActivity('downloaded', description: "Descargó {$employees->count()} credenciales para imprimir");

        return $this->badgePdf($employees->all(), app(TenantManager::class)->currentOrFail(), $this->badgeOrientation($request->input('orientation')))
            ->download('credenciales.pdf');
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
            'blocked_at' => $user->blocked_at,
            'last_login_at' => $user->last_login_at,
        ] : null;
    }

    /**
     * El QR solo contiene el token de la credencial; el kiosko ya sabe de qué
     * empresa es, y regenerar el token invalida la credencial perdida.
     */
    private function badgeQr(string $content, int $size = 300): string{
        $writer = new Writer(new ImageRenderer(new RendererStyle($size, 1), new SvgImageBackEnd));

        return 'data:image/svg+xml;base64,'.base64_encode($writer->writeString($content));
    }

    /** Cualquier orientación desconocida va horizontal. */
    private function badgeOrientation(?string $value): string{
        return array_key_exists($value ?? '', self::BADGE_SIZES) ? (string) $value : 'horizontal';
    }

    /**
     * PDF impreso: una cara por página (frente y reverso de cada empleado).
     *
     * @param  list<Employee>  $employees
     */
    private function badgePdf(array $employees, Company $company, string $orientation): DomPdf{
        $orientation = $this->badgeOrientation($orientation);
        // Ruta absoluta de una imagen privada si ya existe en disco
        $image = function (?string $path): ?string {
            $absolute = $this->imageAbsolutePath($path);

            return $absolute && file_exists($absolute) ? $absolute : null;
        };
        $logo = $image($company->logo_path);

        $badges = array_map(fn (Employee $employee) => [
            'employee' => $employee,
            'qr' => $this->badgeQr($employee->badge_token ?? ''),
            'photo' => $image($employee->photo_path),
            'logo' => $logo,
        ], $employees);

        [$width, $height] = self::BADGE_SIZES[$orientation];

        return Pdf::loadView('pdf.badges', compact('badges', 'company', 'orientation'))
            ->setPaper([0, 0, $width, $height]);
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
            'hired_on' => ['nullable', 'date'],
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
        ]);
    }
}
