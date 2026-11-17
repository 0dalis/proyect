<?php

namespace App\Http\Controllers;

use App\Enums\RequestStatus;
use App\Enums\RequestType;
use App\Enums\WorkMode;
use App\Models\CompanyDay;
use App\Models\EmployeeRequest;
use App\Models\Holiday;
use App\Models\PayrollPeriod;
use App\Models\RemoteWorkPeriod;
use App\Traits\functions;
use Carbon\CarbonPeriod;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Home office: el calendario del empleado en la app (me/home-office) y los
 * días especiales de la empresa que define RH (company-days).
 */
class homeOfficeController extends Controller{
    use functions;

    /**
     * Mes de home office del empleado. mode:
     * - onsite: presencial; ve los días que pidió y su cupo.
     * - hybrid: presencial con días fijos en casa; ve cuáles son de oficina y cuáles de casa.
     * - remote: 100 % en casa; solo importan los días en que la empresa lo cita en oficina.
     */
    public function mine(Request $request): JsonResponse{
        $employee = $request->user()->employee() ?? abort(404);
        $employee->loadMissing('shift', 'office');

        $month = $request->date('month') ?? now($employee->office?->timezone ?? config('app.timezone'));
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();

        $periods = $employee->remoteWorkPeriods()
            ->whereDate('starts_on', '<=', $to)
            ->where(fn ($query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', $from))
            ->get();
        $recurring = $periods->contains(fn (RemoteWorkPeriod $p) => $p->weekdays !== null);
        $mode = match (true) {
            $employee->work_mode === WorkMode::Remote => 'remote',
            $recurring => 'hybrid',
            default => 'onsite',
        };

        $requests = EmployeeRequest::query()
            ->where('employee_id', $employee->id)
            ->where('type', RequestType::HomeOffice)
            ->whereDate('starts_on', '<=', $to)
            ->where(fn ($query) => $query->whereDate('starts_on', '>=', $from)->orWhereDate('ends_on', '>=', $from))
            ->latest()
            ->get();
        $pendingDays = [];
        foreach ($requests->where('status', RequestStatus::Pending) as $pending) {
            foreach (CarbonPeriod::create($pending->starts_on, $pending->ends_on ?? $pending->starts_on) as $day) {
                $pendingDays[$day->toDateString()] = true;
            }
        }

        $holidays = Holiday::between($from, $to);
        $specials = CompanyDay::query()
            ->whereDate('date', '>=', $from)
            ->whereDate('date', '<=', $to)
            ->latest('id')
            ->get()
            ->filter(fn (CompanyDay $day) => $day->appliesToOffice($employee->office_id))
            ->unique(fn (CompanyDay $day) => $day->date->toDateString())
            ->keyBy(fn (CompanyDay $day) => $day->date->toDateString())
            ->sortKeys();

        $days = [];
        foreach (CarbonPeriod::create($from, $to) as $day) {
            $date = $day->toDateString();
            $special = $specials[$date] ?? null;
            $works = $employee->shift?->isActiveOn($day->dayOfWeekIso) ?? false;

            $place = match (true) {
                isset($holidays[$date]) => 'holiday',
                ! $works => 'rest',
                $special !== null => $special->mode === CompanyDay::REMOTE ? 'home' : 'office',
                $employee->work_mode === WorkMode::Remote => 'home',
                $periods->contains(fn (RemoteWorkPeriod $p) => $p->starts_on->lte($day) && ($p->ends_on === null || $p->ends_on->gte($day))
                    && ($p->weekdays === null || in_array($day->dayOfWeekIso, array_map('intval', $p->weekdays), true))) => 'home',
                default => 'office',
            };

            $days[] = [
                'date' => $date,
                'place' => $place,
                'requested' => isset($pendingDays[$date]),
                'special' => $special ? ['mode' => $special->mode, 'reason' => $special->reason] : null,
            ];
        }

        $quota = (int) $employee->home_office_days_per_month;
        $used = $this->homeOfficeDaysUsed($employee, $from);

        return response()->json([
            'mode' => $mode,
            'month' => $from->format('Y-m'),
            'quota' => $quota,
            'used' => $used,
            'available' => max(0, $quota - $used),
            // Días fijos en casa del esquema dual (ISO 1 = lunes)
            'weekdays' => $periods->whereNotNull('weekdays')->flatMap(fn (RemoteWorkPeriod $p) => $p->weekdays)->map(fn ($d) => (int) $d)->unique()->sort()->values(),
            'days' => $days,
            'specials' => $specials->values()->map(fn (CompanyDay $d) => [
                'date' => $d->date->toDateString(), 'mode' => $d->mode, 'reason' => $d->reason,
            ]),
            'requests' => $requests->map(fn (EmployeeRequest $r) => [
                'id' => $r->id,
                'starts_on' => $r->starts_on->toDateString(),
                'ends_on' => ($r->ends_on ?? $r->starts_on)->toDateString(),
                'status' => $r->status->value,
                'reason' => $r->reason,
                'days' => $this->vacationWorkingDays($employee, $r->starts_on, $r->ends_on ?? $r->starts_on),
            ]),
        ]);
    }

    // ---------- Días especiales (RH, permiso organization.manage) ----------

    public function index(Request $request): JsonResponse{
        return response()->json(
            CompanyDay::query()
                ->whereDate('date', '>=', $request->date('from') ?? now()->subMonths(1)->startOfMonth())
                ->orderBy('date')
                ->get()
        );
    }

    public function store(Request $request): JsonResponse{
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'mode' => ['required', 'in:'.CompanyDay::REMOTE.','.CompanyDay::OFFICE],
            'reason' => ['required', 'string', 'max:200'],
            'office_ids' => ['nullable', 'array'],
            'office_ids.*' => ['integer', $this->tenantExists('offices')],
        ], [
            'reason.required' => 'Escribe el motivo (p. ej. "Manifestación en el centro").',
        ]);

        PayrollPeriod::ensureOpen($data['date']);

        $day = CompanyDay::query()->create([
            ...$data,
            'office_ids' => ($data['office_ids'] ?? []) === [] ? null : array_values(array_map('intval', $data['office_ids'])),
            'created_by' => $request->user()->id,
        ]);

        $this->logActivity('created', $day, sprintf(
            'Declaró el %s como día de %s: %s',
            Carbon::parse($data['date'])->format('d/m/Y'),
            $data['mode'] === CompanyDay::REMOTE ? 'home office' : 'oficina',
            $data['reason'],
        ));

        return response()->json($day, 201);
    }

    public function destroy(Request $request, CompanyDay $companyDay): JsonResponse{
        PayrollPeriod::ensureOpen($companyDay->date);
        $companyDay->delete();

        return response()->json(status: 204);
    }
}
