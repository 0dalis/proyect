<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Employee;
use App\Models\User;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;

/**
 * Detalle de un empleado: gráficas por periodo, historial y reporte PDF.
 */
class employeeProfileController extends Controller{
    use functions;

    public function stats(Request $request, Employee $employee): JsonResponse{
        abort_unless($this->visibilityCanSeeEmployee($request->user(), $employee->id), 404);

        return $this->statsFor($request, $employee);
    }

    /** Historial de la app: el empleado ve sus propias estadísticas (semana, mes o año). */
    public function myStats(Request $request): JsonResponse{
        return $this->statsFor($request, $request->user()->employee() ?? abort(404));
    }

    /** Reporte PDF de la app: el del propio empleado. */
    public function myReport(Request $request): Response{
        return $this->reportFor($request, $request->user()->employee() ?? abort(404));
    }

    private function statsFor(Request $request, Employee $employee): JsonResponse{
        [$period, $from, $to] = $this->period($request);

        $days = $this->summaryDailyStatuses($employee, $from, $to);

        if ($period === 'year') {
            // Una barra por mes
            $months = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
            $buckets = [];

            foreach ($days as $day) {
                $month = (int) substr($day['date'], 5, 2);
                $buckets[$month] ??= ['key' => substr($day['date'], 0, 7), 'label' => $months[$month - 1], 'on_time' => 0, 'late' => 0, 'absent' => 0, 'excused' => 0, 'minutes_late' => 0];

                if (in_array($day['status'], ['on_time', 'late', 'absent', 'excused'], true)) {
                    $buckets[$month][$day['status']]++;
                }
                $buckets[$month]['minutes_late'] += $day['minutes_late'];
            }

            $buckets = array_values($buckets);
        } else {
            $buckets = array_map(fn (array $day) => [
                'key' => $day['date'],
                'label' => Carbon::parse($day['date'])->locale('es')->translatedFormat('D d'),
                'on_time' => (int) ($day['status'] === 'on_time'),
                'late' => (int) ($day['status'] === 'late'),
                'absent' => (int) ($day['status'] === 'absent'),
                'excused' => (int) ($day['status'] === 'excused'),
                'minutes_late' => $day['minutes_late'],
            ], $days);
        }

        return response()->json([
            'period' => ['type' => $period, 'from' => $from->toDateString(), 'to' => $to->toDateString()],
            'buckets' => $buckets,
            'metrics' => $this->summaryForEmployees(collect([$employee->loadMissing('shift')]), $from, $to)[$employee->id],
            'days' => $period === 'year' ? [] : $days,
            // Antes no hay datos: la app no deja retroceder más allá (null = aún no checa)
            'tracked_since' => $employee->trackedSince()?->toDateString(),
        ]);
    }

    /**
     * Lo que le pasó al empleado (cambios, justificaciones) y lo que él hizo.
     */
    public function activity(Request $request, Employee $employee): JsonResponse{
        abort_unless($this->visibilityCanSeeEmployee($request->user(), $employee->id), 404);

        $userId = User::query()->where('company_id', $employee->company_id)->where('employee_id', $employee->id)->value('id');

        $logs = ActivityLog::query()
            ->where(fn ($query) => $query->where('employee_id', $employee->id)
                ->when($userId, fn ($q) => $q->orWhere('user_id', $userId)))
            ->latest('created_at')
            ->latest('id')
            ->paginate($request->integer('per_page', 20));

        return response()->json([...$logs->toArray(), 'actions' => activityController::ACTIONS]);
    }

    public function report(Request $request, Employee $employee): Response{
        abort_unless($this->visibilityCanSeeEmployee($request->user(), $employee->id), 404);

        return $this->reportFor($request, $employee);
    }

    private function reportFor(Request $request, Employee $employee): Response{
        [, $from, $to] = $this->period($request);

        $employee->loadMissing('shift', 'office', 'area');
        $days = $this->summaryDailyStatuses($employee, $from, $to);
        $metrics = $this->summaryForEmployees(collect([$employee]), $from, $to)[$employee->id];

        // Captura del calendario que manda el panel (data URI en PNG). Si algo
        // viene raro se ignora: el reporte sale igual, sin la imagen.
        $capture = $request->input('calendar_capture');
        $calendarCapture = null;
        if (is_string($capture) && preg_match('/^data:image\/png;base64,([A-Za-z0-9+\/=]+)$/', $capture, $matches)
            && strlen($matches[1]) <= 4_000_000 && base64_decode($matches[1], true) !== false) {
            $calendarCapture = "data:image/png;base64,{$matches[1]}";
        }

        $this->logActivity('downloaded', $employee, "Descargó el reporte de asistencia de {$employee->fullName()} ({$from->format('d/m/Y')} – {$to->format('d/m/Y')})");

        return Pdf::loadView('pdf.employee-report', [
            'company' => app(TenantManager::class)->currentOrFail(),
            'employee' => $employee,
            'from' => $from,
            'to' => $to,
            'metrics' => $metrics,
            'metricLabels' => self::SUMMARY_METRICS,
            'days' => array_values(array_filter($days, fn ($day) => ! in_array($day['status'], ['not_employed'], true))),
            'calendarCapture' => $calendarCapture,
            'generatedBy' => $request->user()->name,
        ])->setPaper('letter')->download("reporte-{$employee->employee_code}-{$from->toDateString()}.pdf");
    }

    /**
     * @return array{0: string, 1: Carbon, 2: Carbon}
     */
    private function period(Request $request): array{
        $request->validate([
            'period' => ['nullable', 'in:week,month,year'],
            'date' => ['nullable', 'date'],
        ]);

        $period = $request->input('period', 'month');
        $date = $request->date('date') ?? now();

        return match ($period) {
            'week' => [$period, $date->copy()->startOfWeek(), $date->copy()->endOfWeek()],
            'year' => [$period, $date->copy()->startOfYear(), $date->copy()->endOfYear()],
            default => [$period, $date->copy()->startOfMonth(), $date->copy()->endOfMonth()],
        };
    }
}
