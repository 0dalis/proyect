<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Enums\PlanModule;
use App\Jobs\SendScheduledReport;
use App\Models\Area;
use App\Models\BonusRule;
use App\Models\Employee;
use App\Models\ScheduledReport;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Reportes programados (Plus y Premium): hasta 4 por empresa. Los manejan el
 * dueño y los administradores con permiso de reportes; incluir pre-nómina o
 * bonos pide además esos permisos. Todo cambio y envío va a la bitácora.
 */
class scheduledReportController extends Controller{
    use functions;

    public function index(Request $request){
        $company = app(TenantManager::class)->currentOrFail();
        $user = $request->user();

        return response()->json([
            'data' => ScheduledReport::query()->where('company_id', $company->id)->orderBy('id')->get()
                ->map(fn (ScheduledReport $report) => $this->present($report)),
            'max' => ScheduledReport::MAX_PER_COMPANY,
            'options' => [
                'areas' => Area::query()->orderBy('name')->get(['id', 'name']),
                'employees' => Employee::query()->where('status', EmployeeStatus::Active)->orderBy('first_name')
                    ->get(['id', 'first_name', 'last_name', 'employee_code'])
                    ->map(fn (Employee $e) => ['id' => $e->id, 'name' => $e->fullName(), 'code' => $e->employee_code]),
                'can_payroll' => $this->canPayroll($request),
                // Solo se pregunta si la empresa creó reglas de bonos
                'can_bonuses' => $this->canBonuses($request),
                'timezone' => $company->timezone,
                // Sin oficina, turno o área (carga masiva): no salen en los reportes hasta organizarlos
                'pending_setup' => Employee::query()->pendingSetup()->count(),
            ],
        ]);
    }

    public function store(Request $request){
        $company = app(TenantManager::class)->currentOrFail();

        if (ScheduledReport::query()->where('company_id', $company->id)->count() >= ScheduledReport::MAX_PER_COMPANY) {
            throw ValidationException::withMessages(['report' => 'Puedes tener hasta '.ScheduledReport::MAX_PER_COMPANY.' reportes programados.']);
        }

        $report = new ScheduledReport([...$this->validated($request), 'company_id' => $company->id, 'created_by' => $request->user()->id, 'is_active' => true]);
        $report->setRelation('company', $company);
        $report->save();
        $report->refreshNextRun();

        $this->logActivity('created', description: "Programó el reporte «{$report->name}» ({$report->scheduleLabel()}) para ".implode(', ', $report->recipients));

        return response()->json($this->present($report), 201);
    }

    public function update(Request $request, int $id){
        $report = $this->find($id);
        $data = $this->validated($request, $report);
        $before = $report->only(array_keys($data));

        $report->fill($data)->save();
        $report->refreshNextRun();

        $changes = collect($data)->filter(fn ($value, $field) => $before[$field] != $value)
            ->map(fn ($value, $field) => ['old' => $before[$field], 'new' => $value])->except('payroll_acknowledged_at')->all();
        if ($changes) {
            $description = isset($changes['recipients'])
                ? "Cambió los destinatarios del reporte «{$report->name}»: ".implode(', ', $before['recipients'] ?? []).' → '.implode(', ', $report->recipients)
                : "Modificó el reporte programado «{$report->name}»";
            $this->logActivity('updated', description: $description, changes: $changes);
        }

        return response()->json($this->present($report));
    }

    public function destroy(int $id){
        $report = $this->find($id);
        $report->delete();
        $this->logActivity('deleted', description: "Eliminó el reporte programado «{$report->name}»");

        return response()->json(status: 204);
    }

    // Pausar o reanudar
    public function toggle(int $id){
        $report = $this->find($id);
        $report->forceFill(['is_active' => ! $report->is_active, 'skip_next_run' => false])->save();
        $report->refreshNextRun();
        $this->logActivity('updated', description: ($report->is_active ? 'Reanudó' : 'Pausó')." el reporte programado «{$report->name}»");

        return response()->json($this->present($report));
    }

    /** "Enviar ahora": a los destinatarios, con fecha de corte; puede omitir el próximo automático. */
    public function sendNow(Request $request, int $id){
        $report = $this->find($id);
        $tz = $report->timezone();
        $data = $request->validate([
            'cutoff' => ['required', 'date', 'before_or_equal:'.now($tz)->toDateString()],
            'skip_next' => ['sometimes', 'boolean'],
        ], ['cutoff.before_or_equal' => 'La fecha de corte no puede ser futura.']);

        if ($request->boolean('skip_next')) {
            $report->forceFill(['skip_next_run' => true])->save();
        }

        SendScheduledReport::dispatch($report->id, Carbon::parse($data['cutoff'])->toDateString(), 'manual', $request->user()->id);

        return response()->json(['message' => 'El reporte se está enviando.', 'report' => $this->present($report->refresh())], 202);
    }

    /** "Enviar prueba": solo al correo de quien la pide, con corte de ayer. */
    public function test(Request $request, int $id){
        $report = $this->find($id);
        SendScheduledReport::dispatch($report->id, now($report->timezone())->subDay()->toDateString(), 'test', $request->user()->id);

        return response()->json(['message' => "Enviamos la prueba a {$request->user()->email}."], 202);
    }

    private function find(int $id): ScheduledReport{
        return ScheduledReport::query()->with('company')
            ->where('company_id', app(TenantManager::class)->currentOrFail()->id)->findOrFail($id);
    }

    private function validated(Request $request, ?ScheduledReport $report = null): array{
        $frequency = $request->input('frequency', $report?->frequency);
        $scope = $request->input('employees_scope', $report?->employees_scope);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'frequency' => ['required', Rule::in(ScheduledReport::FREQUENCIES)],
            'weekday' => [Rule::requiredIf($frequency === ScheduledReport::WEEKLY), 'nullable', 'integer', 'between:1,7'],
            // Quincenal: dos días distintos · mensual: uno. 0 = último día del mes
            'month_days' => [Rule::requiredIf($frequency !== ScheduledReport::WEEKLY), 'nullable', 'array',
                'size:'.($frequency === ScheduledReport::BIWEEKLY ? 2 : 1)],
            'month_days.*' => ['integer', 'between:0,28', 'distinct'],
            'send_time' => ['required', 'regex:/^([01]\d|2[0-3]):(00|30)$/'],
            'employees_scope' => ['required', Rule::in(['all', 'areas', 'employees'])],
            'area_ids' => [Rule::requiredIf($scope === 'areas'), 'nullable', 'array', 'min:1'],
            'area_ids.*' => ['integer', $this->tenantExists('areas')],
            'employee_ids' => [Rule::requiredIf($scope === 'employees'), 'nullable', 'array', 'min:1'],
            'employee_ids.*' => ['integer', $this->tenantExists('employees')],
            'format' => ['required', Rule::in(['pdf', 'xlsx'])],
            'detail' => ['required', Rule::in(['summary', 'detailed'])],
            'recipients' => ['required', 'array', 'min:1', 'max:'.ScheduledReport::MAX_RECIPIENTS],
            'recipients.*' => ['required', 'email:rfc', 'max:150', 'distinct:ignore_case'],
            'include_payroll' => ['sometimes', 'boolean'],
            'payroll_acknowledged' => ['sometimes', 'boolean'],
            'include_bonuses' => ['sometimes', 'boolean'],
        ], [
            'month_days.size' => $frequency === ScheduledReport::BIWEEKLY ? 'Elige dos días del mes.' : 'Elige un día del mes.',
            'month_days.*.distinct' => 'Los dos días deben ser distintos.',
            'send_time.regex' => 'Elige una hora en punto o y media (por ejemplo 06:00 o 18:30).',
            'recipients.max' => 'Puedes enviarlo a máximo '.ScheduledReport::MAX_RECIPIENTS.' correos.',
            'recipients.*.email' => 'Escribe correos válidos.',
            'recipients.*.distinct' => 'No repitas correos.',
            'area_ids.required' => 'Elige al menos un área.',
            'employee_ids.required' => 'Elige al menos un empleado.',
        ]);

        $data['include_payroll'] = (bool) ($data['include_payroll'] ?? false);
        $data['include_bonuses'] = (bool) ($data['include_bonuses'] ?? false);

        if ($data['include_payroll']) {
            if (! $this->canPayroll($request)) {
                throw ValidationException::withMessages(['include_payroll' => 'No tienes permiso para incluir la pre-nómina o tu plan no la incluye.']);
            }
            if (! ($data['payroll_acknowledged'] ?? false) && ! $report?->payroll_acknowledged_at) {
                throw ValidationException::withMessages(['payroll_acknowledged' => 'Confirma que entiendes que la pre-nómina es solo una guía.']);
            }
            $data['payroll_acknowledged_at'] = $report?->payroll_acknowledged_at ?? now();
        }
        if ($data['include_bonuses'] && ! $this->canBonuses($request)) {
            throw ValidationException::withMessages(['include_bonuses' => 'No tienes permiso para incluir bonos o no hay reglas de bonos.']);
        }

        // Solo se guarda lo que aplica a la frecuencia y al alcance elegidos
        $data['weekday'] = $frequency === ScheduledReport::WEEKLY ? (int) $data['weekday'] : null;
        $data['month_days'] = $frequency === ScheduledReport::WEEKLY ? null : array_map('intval', $data['month_days']);
        $data['area_ids'] = $scope === 'areas' ? array_map('intval', $data['area_ids']) : null;
        $data['employee_ids'] = $scope === 'employees' ? array_map('intval', $data['employee_ids']) : null;
        $data['recipients'] = array_values(array_map('mb_strtolower', $data['recipients']));
        unset($data['payroll_acknowledged']);

        return $data;
    }

    private function canPayroll(Request $request): bool{
        $company = app(TenantManager::class)->currentOrFail();

        return $company->moduleAvailable(PlanModule::Payroll) && $company->payroll_enabled && $request->user()->can('payroll.manage');
    }

    private function canBonuses(Request $request): bool{
        $company = app(TenantManager::class)->currentOrFail();

        return $company->moduleAvailable(PlanModule::Bonuses) && $company->bonuses_enabled && $request->user()->can('bonuses.manage')
            && BonusRule::query()->exists();
    }

    private function present(ScheduledReport $report): array{
        return [
            ...$report->only([
                'id', 'name', 'frequency', 'weekday', 'month_days', 'send_time', 'employees_scope', 'area_ids', 'employee_ids',
                'format', 'detail', 'recipients', 'include_payroll', 'include_bonuses', 'is_active', 'skip_next_run',
                'next_run_at', 'last_sent_at', 'last_status', 'last_error',
            ]),
            'schedule_label' => $report->scheduleLabel(),
            'payroll_acknowledged' => $report->payroll_acknowledged_at !== null,
        ];
    }
}
