<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Enums\EmploymentType;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Carga masiva de empleados:
 * 1. import: nombre y apellidos, y opcionales sueldo, ingreso, puesto, correo,
 *    oficina, área, turno, tipo y fin de contrato. La fila completa entra
 *    organizada y activa; la incompleta queda "sin organizar" e inactiva.
 * 2. organize: a los incompletos se les asigna lo que falte (oficina, turno,
 *    área, tipo, ingreso, puesto) y, si se quiere, la app. Al completarse se activan.
 *
 * Lo que llega viene de un archivo del cliente: todo se valida aquí (no se confía
 * en la vista previa) y los textos no pueden empezar como fórmula de Excel.
 */
class employeeBulkController extends Controller{
    use functions;

    /** Filas por carga (un archivo más grande se sube en partes). */
    private const MAX_ROWS = 500;

    /** Nombres y apellidos: letras (con acentos), espacios, punto, apóstrofo y guion. Nada de fórmulas ni etiquetas. */
    private const NAME_RULE = "regex:/^[\\p{L}\\p{M}][\\p{L}\\p{M} .'\\-]*$/u";

    /** Texto libre (puesto): sin caracteres de control y sin empezar como fórmula de Excel (=, +, -, @). */
    private const SAFE_TEXT_RULES = ['not_regex:/[\\x00-\\x1F\\x7F]/', 'not_regex:/^[=+\\-@]/'];

    public function import(Request $request): JsonResponse{
        $today = now()->toDateString();
        $data = $request->validate([
            'rows' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'rows.*' => ['array'],
            'rows.*.first_name' => ['required', 'string', 'max:80', self::NAME_RULE],
            'rows.*.last_name' => ['required', 'string', 'max:80', self::NAME_RULE],
            'rows.*.salary' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'rows.*.salary_period' => ['nullable', 'required_with:rows.*.salary', 'in:daily,weekly,biweekly,monthly'],
            // Antigüedad real (empleado que ya trabajaba antes del sistema)
            'rows.*.hired_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1950-01-01', "before_or_equal:{$today}"],
            'rows.*.position' => ['nullable', 'string', 'max:120', ...self::SAFE_TEXT_RULES],
            'rows.*.email' => ['nullable', 'string', 'email:rfc', 'max:190', 'distinct:ignore_case'],
            'rows.*.office_id' => ['nullable', 'integer', $this->tenantExists('offices')],
            'rows.*.shift_id' => ['nullable', 'integer', $this->tenantExists('shifts')],
            'rows.*.area_id' => ['nullable', 'integer', $this->tenantExists('areas')],
            'rows.*.employment_type' => ['nullable', Rule::enum(EmploymentType::class)],
            'rows.*.contract_ends_on' => ['nullable', 'date_format:Y-m-d', 'required_if:rows.*.employment_type,temporary'],
            // Dar la app a quienes traigan correo (se les manda su acceso al terminar)
            'app_access' => ['sometimes', 'boolean'],
        ], [
            'rows.*.first_name.required' => 'Fila :position: falta el nombre.',
            'rows.*.last_name.required' => 'Fila :position: faltan los apellidos.',
            'rows.*.first_name.regex' => 'Fila :position: el nombre solo puede tener letras, espacios, punto, apóstrofo o guion.',
            'rows.*.last_name.regex' => 'Fila :position: los apellidos solo pueden tener letras, espacios, punto, apóstrofo o guion.',
            'rows.*.salary.numeric' => 'Fila :position: el sueldo debe ser un número.',
            'rows.*.hired_on.date_format' => 'Fila :position: la fecha de ingreso no es válida.',
            'rows.*.hired_on.before_or_equal' => 'Fila :position: la fecha de ingreso no puede ser futura.',
            'rows.*.position.not_regex' => 'Fila :position: el puesto tiene caracteres no permitidos.',
            'rows.*.email.email' => 'Fila :position: el correo no es válido.',
            'rows.*.email.distinct' => 'Fila :position: el correo está repetido en el archivo.',
            'rows.*.contract_ends_on.required_if' => 'Fila :position: los temporales necesitan fecha de fin de contrato.',
        ]);
        $rows = $data['rows'];

        $company = app(TenantManager::class)->currentOrFail();
        // Los pendientes de organizar entran inactivos, pero ya apartan su lugar en el plan
        $active = Employee::query()->where('status', EmployeeStatus::Active)->count();
        $pending = Employee::query()->pendingSetup()->where('status', EmployeeStatus::Inactive)->count();
        $room = max(0, $company->employeeLimit() - $active - $pending);

        if (count($rows) > $room) {
            throw ValidationException::withMessages([
                'rows' => "Tu plan permite {$company->employeeLimit()} empleados activos y ya tienes {$active} activos"
                    .($pending ? " y {$pending} por organizar" : '')
                    .": puedes importar {$room}. ".$company->upgradeHint('employees'),
            ]);
        }

        $this->ensureImportConsistent($rows);

        DB::connection('tenant')->beginTransaction();
        try {
            $created = collect();

            foreach ($rows as $row) {
                $isTemporary = ($row['employment_type'] ?? null) === EmploymentType::Temporary->value;
                $employee = new Employee([
                    'first_name' => trim($row['first_name']),
                    'last_name' => trim($row['last_name']),
                    'salary' => $row['salary'] ?? null,
                    'salary_period' => isset($row['salary']) ? $row['salary_period'] : null,
                    'hired_on' => $row['hired_on'] ?? null,
                    'position' => isset($row['position']) ? trim($row['position']) : null,
                    'email' => isset($row['email']) ? mb_strtolower(trim($row['email'])) : null,
                    'status' => EmployeeStatus::Inactive,
                ]);
                // Lo que no venga queda por organizar (paso 2)
                $employee->forceFill([
                    'office_id' => $row['office_id'] ?? null,
                    'shift_id' => $row['shift_id'] ?? null,
                    'area_id' => $row['area_id'] ?? null,
                    'employment_type' => $row['employment_type'] ?? null,
                    'contract_ends_on' => $isTemporary ? $row['contract_ends_on'] : null,
                ]);
                // Fila completa: ya está organizada, entra activa
                if (! $employee->needsSetup()) {
                    $employee->status = EmployeeStatus::Active;
                }
                $employee->save();
                $employee->issueBadge();
                $created->push($employee);
            }

            DB::connection('tenant')->commit();
        } catch (\Throwable $th) {
            DB::connection('tenant')->rollBack();
            throw $th;
        }

        // La app manda correo: va después de guardar, solo a quienes ya están organizados
        $withApp = 0;
        if ($data['app_access'] ?? false) {
            foreach ($created as $employee) {
                if ($employee->email && $employee->status === EmployeeStatus::Active) {
                    $this->enableAppAccess($employee, $employee->email);
                    $withApp++;
                }
            }
        }

        $activated = $created->where('status', EmployeeStatus::Active)->count();
        $this->logActivity('created', description: "Importó {$created->count()} empleados (carga masiva, {$activated} ya organizados)");

        return response()->json([
            'created' => $created->count(),
            'activated' => $activated,
            'with_app' => $withApp,
            'pending' => Employee::query()->pendingSetup()->count(),
        ], 201);
    }

    /**
     * Reglas entre columnas y contra lo que ya existe: turno de la oficina elegida,
     * sin duplicados (mismo nombre o correo) y correos libres para la app.
     *
     * @param  list<array<string, mixed>>  $rows
     */
    private function ensureImportConsistent(array $rows): void{
        $errors = [];
        $shiftOffices = Shift::query()->whereIn('id', array_filter(array_column($rows, 'shift_id')))->pluck('office_id', 'id');
        $key = fn (string $first, string $last) => mb_strtolower(Str::ascii(trim($first).' '.trim($last)));
        $existingNames = Employee::query()->get(['first_name', 'last_name'])
            ->mapWithKeys(fn (Employee $e) => [$key($e->first_name, $e->last_name) => true]);
        $emails = array_values(array_filter(array_map(fn ($row) => isset($row['email']) ? mb_strtolower(trim($row['email'])) : null, $rows)));
        $takenEmails = $emails === [] ? collect() : Employee::query()->whereIn('email', $emails)->pluck('email')
            ->merge(User::query()->whereIn('email', $emails)->pluck('email'))
            ->map(fn ($email) => mb_strtolower($email))->flip();
        $seen = [];

        foreach ($rows as $index => $row) {
            $line = $index + 1;
            $name = $key($row['first_name'], $row['last_name']);

            if (isset($existingNames[$name])) {
                $errors["rows.{$index}.first_name"] = "Fila {$line}: ya existe un empleado llamado {$row['first_name']} {$row['last_name']}.";
            } elseif (isset($seen[$name])) {
                $errors["rows.{$index}.first_name"] = "Fila {$line}: {$row['first_name']} {$row['last_name']} está repetido en el archivo.";
            }
            $seen[$name] = true;

            if (! empty($row['shift_id']) && (int) ($shiftOffices[$row['shift_id']] ?? 0) !== (int) ($row['office_id'] ?? 0)) {
                $errors["rows.{$index}.shift_id"] = "Fila {$line}: el turno debe ser de la oficina elegida.";
            }

            if (! empty($row['email']) && isset($takenEmails[mb_strtolower(trim($row['email']))])) {
                $errors["rows.{$index}.email"] = "Fila {$line}: el correo {$row['email']} ya está en uso.";
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Empleados que falta organizar (sin oficina, turno, área o tipo).
     */
    public function pending(): JsonResponse{
        $employees = Employee::query()
            ->pendingSetup()
            ->orderBy('first_name')
            ->get(['id', 'employee_code', 'first_name', 'last_name', 'email', 'position', 'hired_on', 'office_id', 'shift_id', 'area_id', 'employment_type', 'contract_ends_on']);

        return response()->json(['count' => $employees->count(), 'employees' => $employees]);
    }

    public function organize(Request $request): JsonResponse{
        $data = $request->validate([
            'employees' => ['required', 'array', 'min:1', 'max:'.self::MAX_ROWS],
            'employees.*.id' => ['required', 'integer', 'distinct', $this->tenantExists('employees')],
            'employees.*.office_id' => ['required', $this->tenantExists('offices')],
            'employees.*.shift_id' => ['required', $this->tenantExists('shifts')],
            'employees.*.area_id' => ['required', $this->tenantExists('areas')],
            'employees.*.employment_type' => ['required', Rule::enum(EmploymentType::class)],
            'employees.*.contract_ends_on' => ['nullable', 'date', 'required_if:employees.*.employment_type,temporary'],
            'employees.*.app_access' => ['boolean'],
            'employees.*.email' => ['nullable', 'email', 'max:190', 'required_if:employees.*.app_access,true', 'distinct'],
            // Opcionales: antigüedad real y puesto (cada quien el suyo)
            'employees.*.hired_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:1950-01-01', 'before_or_equal:'.now()->toDateString()],
            'employees.*.position' => ['nullable', 'string', 'max:120', ...self::SAFE_TEXT_RULES],
        ], [
            'employees.*.hired_on.before_or_equal' => 'La fecha de ingreso no puede ser futura.',
            'employees.*.position.not_regex' => 'El puesto tiene caracteres no permitidos.',
            'employees.*.office_id.required' => 'Elige la oficina de todos los seleccionados.',
            'employees.*.shift_id.required' => 'Elige el turno de todos los seleccionados.',
            'employees.*.area_id.required' => 'Elige el área de todos los seleccionados.',
            'employees.*.employment_type.required' => 'Elige si son de planta o temporales.',
            'employees.*.contract_ends_on.required_if' => 'Los temporales necesitan fecha de fin de contrato.',
            'employees.*.email.required_if' => 'Escribe el correo de quienes tendrán la app.',
            'employees.*.email.distinct' => 'Hay correos repetidos.',
        ]);

        // El turno debe ser de la oficina elegida
        $shiftOffices = Shift::query()->whereIn('id', array_column($data['employees'], 'shift_id'))->pluck('office_id', 'id');
        foreach ($data['employees'] as $index => $row) {
            if ((int) ($shiftOffices[$row['shift_id']] ?? 0) !== (int) $row['office_id']) {
                throw ValidationException::withMessages(["employees.{$index}.shift_id" => 'El turno debe ser de la oficina elegida.']);
            }
        }

        // Los inactivos se activan al organizarlos: deben caber en el plan
        $company = app(TenantManager::class)->currentOrFail();
        $active = Employee::query()->where('status', EmployeeStatus::Active)->count();
        $activating = Employee::query()->whereIn('id', array_column($data['employees'], 'id'))
            ->where('status', EmployeeStatus::Inactive)->count();
        if ($active + $activating > $company->employeeLimit()) {
            $room = max(0, $company->employeeLimit() - $active);
            throw ValidationException::withMessages([
                'employees' => "Tu plan permite {$company->employeeLimit()} empleados activos: puedes organizar {$room} ahora. "
                    .$company->upgradeHint('employees'),
            ]);
        }

        DB::connection('tenant')->beginTransaction();
        try {
            foreach ($data['employees'] as $row) {
                $employee = Employee::query()->findOrFail($row['id']);
                $employee->fill([
                    'office_id' => $row['office_id'],
                    'shift_id' => $row['shift_id'],
                    'area_id' => $row['area_id'],
                    'employment_type' => $row['employment_type'],
                    'contract_ends_on' => $row['employment_type'] === EmploymentType::Temporary->value ? $row['contract_ends_on'] : null,
                    // Solo si los mandan: no borra lo que vino en la carga
                    ...array_key_exists('hired_on', $row) ? ['hired_on' => $row['hired_on']] : [],
                    ...array_key_exists('position', $row) ? ['position' => $row['position'] !== null ? trim($row['position']) : null] : [],
                ])->save();
            }

            DB::connection('tenant')->commit();
        } catch (\Throwable $th) {
            DB::connection('tenant')->rollBack();
            throw $th;
        }

        // El acceso a la app manda correo: va después de guardar
        $withApp = 0;
        foreach ($data['employees'] as $row) {
            if (! empty($row['app_access']) && ! empty($row['email'])) {
                $employee = Employee::query()->findOrFail($row['id']);
                $this->enableAppAccess($employee, $row['email']);
                $employee->forceFill(['email' => $row['email']])->save();
                $withApp++;
            }
        }

        $this->logActivity('updated', description: 'Organizó '.count($data['employees']).' empleados (carga masiva)');

        return response()->json([
            'organized' => count($data['employees']),
            'with_app' => $withApp,
            'pending' => Employee::query()->pendingSetup()->count(),
        ]);
    }
}
