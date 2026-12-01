<?php

namespace App\Http\Controllers;

use App\Enums\EmployeeStatus;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class reportController extends Controller{
    use functions;

    /**
     * Resumen de asistencia por empleado. ?format=csv descarga el archivo.
     */
    public function attendance(Request $request): JsonResponse|StreamedResponse{
        $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'area_id' => ['nullable', 'integer'],
        ]);

        $from = $request->date('from')->startOfDay();
        $to = $request->date('to')->endOfDay();

        $employees = $this->visibilityEmployees($request->user())
            ->with('shift', 'area:id,name,color')
            ->where(fn ($query) => $query->where('status', EmployeeStatus::Active)->orWhereDate('terminated_on', '>=', $from))
            ->when($request->integer('area_id'), fn ($query, $areaId) => $query->where('area_id', $areaId))
            ->orderBy('first_name')
            ->get();

        $metrics = $this->summaryForEmployees($employees, $from, $to);

        $rows = $employees->map(fn ($employee) => [
            'employee' => [
                'id' => $employee->id,
                'employee_code' => $employee->employee_code,
                'name' => $employee->fullName(),
                'area' => $employee->area?->name,
                'area_color' => $employee->area?->color,
            ],
            'metrics' => $metrics[$employee->id],
        ]);

        if ($request->query('format') === 'csv') {
            $this->logActivity('exported', description: "Exportó el reporte de asistencia del {$from->format('d/m/Y')} al {$to->format('d/m/Y')}");

            return $this->csvDownload(
                "asistencia-{$from->toDateString()}-{$to->toDateString()}.csv",
                ['No.', 'Empleado', 'Área', ...array_values(self::SUMMARY_METRICS)],
                $rows->map(fn ($row) => [
                    $row['employee']['employee_code'], $row['employee']['name'], $row['employee']['area'],
                    // Por nombre: las métricas traen además el desglose de días justificados
                    ...array_map(fn ($key) => $row['metrics'][$key], array_keys(self::SUMMARY_METRICS)),
                ]),
            );
        }

        return response()->json([
            'metrics' => self::SUMMARY_METRICS,
            'rows' => $rows,
        ]);
    }
}
