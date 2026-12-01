<?php

namespace App\Support;

use App\Enums\EmployeeStatus;
use App\Models\BonusRule;
use App\Models\Company;
use App\Models\Employee;
use App\Models\ScheduledReport;
use App\Traits\functions;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Arma el archivo de un reporte programado (PDF o Excel) con los mismos
 * cálculos del sistema: métricas del reporte de asistencia (summaryForEmployees),
 * día por día (summaryDailyStatuses) y pre-nómina/bonos (payrollCalculate).
 * Así el reporte nunca difiere de lo que se ve en el panel.
 * Corre dentro de la base de la empresa (TenantManager::run).
 */
class ScheduledReportBuilder
{
    use functions;

    public const DISCLAIMER = 'La pre-nómina es solo informativa: es una guía y por ningún motivo sustituye el cálculo de un contador. Revísala con tu contador antes de pagar.';

    private const STATUS_LABELS = [
        'on_time' => 'A tiempo',
        'late' => 'Retardo',
        'absent' => 'Falta',
        'excused' => 'Justificado',
        'holiday' => 'Festivo',
        'rest' => 'Descanso',
        'pending' => 'Pendiente',
        'not_employed' => '—',
    ];

    private const EXCUSED_LABELS = [
        'vacation' => 'Vacaciones',
        'leave' => 'Permiso con goce',
        'leave_unpaid' => 'Permiso sin goce',
        'justification' => 'Justificante',
    ];

    /**
     * @return array{filename: string, content: string, mime: string, summary: array<string, mixed>, partial: bool, from: Carbon, to: Carbon}
     */
    public function build(ScheduledReport $report, Company $company, Carbon $cutoff): array
    {
        [$from, $to] = $report->periodFor($cutoff);
        // El periodo donde empezó la empresa cuenta desde ese día (como en la pre-nómina)
        $from = $from->max($company->startedOn());
        $data = $this->data($report, $company, $from, $to);
        // El nombre de la tarea ya va en el asunto y dentro del archivo
        $base = "reporte-{$from->toDateString()}-al-{$to->toDateString()}";

        $content = $report->format === 'pdf' ? $this->pdf($data) : $this->xlsx($data);

        return [
            'filename' => $base.($report->format === 'pdf' ? '.pdf' : '.xlsx'),
            'content' => $content,
            'mime' => $report->format === 'pdf' ? 'application/pdf' : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'summary' => $data['summary'],
            'partial' => $data['partial'],
            'from' => $from,
            'to' => $to,
        ];
    }

    /** @return array<string, mixed> */
    public function data(ScheduledReport $report, Company $company, Carbon $from, Carbon $to): array
    {
        $employees = $this->employees($report, $from, $to);
        $metrics = $this->summaryForEmployees($employees, $from, $to);
        $detailed = $report->detail === 'detailed';

        $rows = $employees->map(function (Employee $employee) use ($metrics, $from, $to, $detailed) {
            $m = $metrics[$employee->id];
            $days = $detailed ? $this->summaryDailyStatuses($employee, $from, $to) : [];

            return [
                'code' => $employee->employee_code,
                'name' => $employee->fullName(),
                'area' => $employee->area?->name,
                'note' => $this->employmentNote($employee, $from, $to),
                'scheduled' => $m['scheduled_days'],
                'worked' => $m['worked_days'],
                'on_time' => $m['on_time'],
                'lates' => $m['lates'],
                'unjustified_lates' => $m['unjustified_lates'],
                'unjustified_absences' => $m['unjustified_absences'],
                // Llegó tarde pero justificado o día cubierto por justificante
                'justified_absences' => ($m['absences'] - $m['unjustified_absences']) + $m['justified_days'],
                'paid_leave' => $m['paid_leave_days'],
                'unpaid_leave' => $m['unpaid_leave_days'],
                'vacations' => $m['vacation_days'],
                'holidays_worked' => $m['holidays_worked'],
                // Mismo dato que la pre-nómina: minutos guardados en cada salida (bloques del sistema)
                'overtime_hours' => round($m['overtime_minutes'] / 60, 1),
                'home_office' => $detailed ? $this->homeOfficeDays($employee, $days) : null,
                'days' => array_values(array_filter($days, fn ($d) => $d['status'] !== 'not_employed')),
            ];
        })->values()->all();

        $payroll = [];
        $bonusRules = collect();
        if ($report->include_payroll || $report->include_bonuses) {
            $bonusRules = $report->include_bonuses && $company->moduleAvailable('bonuses')
                ? BonusRule::query()->where('is_active', true)->get()
                : collect();
            $withSalary = $report->include_payroll && $company->moduleAvailable('payroll');
            $payroll = $this->payrollCalculate($employees, $from, $to, $bonusRules, $withSalary);
        }

        return [
            'company' => $company->name,
            'title' => $report->name,
            'from' => $from,
            'to' => $to,
            'partial' => $this->isPartial($report, $to),
            'detailed' => $detailed,
            'rows' => $rows,
            'payroll' => $report->include_payroll ? $payroll : [],
            'bonuses' => $report->include_bonuses ? $payroll : [],
            'summary' => $this->summary($rows),
        ];
    }

    /** @return Collection<int, Employee> */
    private function employees(ScheduledReport $report, Carbon $from, Carbon $to): Collection
    {
        return Employee::query()
            ->with('shift', 'office', 'area:id,name')
            // Activos, o dados de baja dentro del periodo (aparecen hasta su baja)
            ->where(fn ($q) => $q->where('status', EmployeeStatus::Active)->orWhereDate('terminated_on', '>=', $from))
            ->where(fn ($q) => $q->whereNull('hired_on')->orWhereDate('hired_on', '<=', $to))
            ->when($report->employees_scope === 'areas', fn ($q) => $q->whereIn('area_id', $report->area_ids ?? []))
            ->when($report->employees_scope === 'employees', fn ($q) => $q->whereIn('id', $report->employee_ids ?? []))
            ->orderBy('first_name')->orderBy('last_name')
            ->get();
    }

    private function employmentNote(Employee $employee, Carbon $from, Carbon $to): ?string
    {
        $notes = [];
        if ($employee->hired_on?->betweenIncluded($from, $to)) {
            $notes[] = 'Alta '.$employee->hired_on->translatedFormat('j M');
        }
        if ($employee->terminated_on?->betweenIncluded($from, $to)) {
            $notes[] = 'Baja '.$employee->terminated_on->translatedFormat('j M');
        }

        return $notes ? implode(' · ', $notes) : null;
    }

    /** Días que checó trabajando desde casa (home office permanente, periodo aprobado o día especial). */
    private function homeOfficeDays(Employee $employee, array $days): int
    {
        return collect($days)
            ->filter(fn ($d) => in_array($d['status'], ['on_time', 'late'], true))
            ->filter(fn ($d) => $employee->worksRemotelyOn(Carbon::parse($d['date'])))
            ->count();
    }

    /** Quincena o mes cortados antes de su último día. */
    private function isPartial(ScheduledReport $report, Carbon $to): bool
    {
        return match ($report->frequency) {
            ScheduledReport::BIWEEKLY => $to->day !== ($to->day <= 15 ? 15 : $to->daysInMonth),
            ScheduledReport::MONTHLY => ! $to->isLastOfMonth(),
            default => false,
        };
    }

    /** Lo que va en el cuerpo del correo. */
    private function summary(array $rows): array
    {
        $sum = fn (string $key) => array_sum(array_column($rows, $key));
        $scheduled = $sum('scheduled');

        return [
            'employees' => count($rows),
            'attendance' => $scheduled > 0 ? round($sum('worked') / $scheduled * 100) : null,
            'lates' => $sum('lates'),
            'absences' => $sum('unjustified_absences'),
        ];
    }

    private function pdf(array $data): string
    {
        return Pdf::loadView('pdf.scheduled-report', [
            ...$data,
            'statusLabels' => self::STATUS_LABELS,
            'excusedLabels' => self::EXCUSED_LABELS,
            'disclaimer' => self::DISCLAIMER,
        ])->setPaper('letter', 'landscape')->output();
    }

    private function xlsx(array $data): string
    {
        if (! class_exists(\ZipArchive::class)) {
            throw new \RuntimeException('Para generar Excel el servidor necesita la extensión zip de PHP. Mientras tanto, elige PDF.');
        }

        $path = tempnam(sys_get_temp_dir(), 'rep');
        $bold = (new Style)->setFontBold();
        $writer = new Writer;
        $writer->openToFile($path);

        try {
            $sheet = $writer->getCurrentSheet();
            $sheet->setName('Resumen');
            $writer->addRow(Row::fromValues([$data['company'].' · '.$data['title']], $bold));
            $writer->addRow(Row::fromValues(['Periodo: '.$data['from']->format('d/m/Y').' al '.$data['to']->format('d/m/Y').($data['partial'] ? ' (parcial)' : '')]));
            $writer->addRow(Row::fromValues([]));

            $headers = ['No.', 'Empleado', 'Área', 'Nota', 'Días laborables', 'Asistencias', 'A tiempo', 'Retardos', 'Retardos sin justificar',
                'Faltas sin justificar', 'Faltas justificadas', 'Permisos con goce', 'Permisos sin goce', 'Vacaciones', 'Festivos trabajados', 'Horas extra'];
            if ($data['detailed']) {
                $headers[] = 'Home office';
            }
            $writer->addRow(Row::fromValues($headers, $bold));
            foreach ($data['rows'] as $r) {
                $values = [$r['code'], $r['name'], $r['area'], $r['note'], $r['scheduled'], $r['worked'], $r['on_time'], $r['lates'], $r['unjustified_lates'],
                    $r['unjustified_absences'], $r['justified_absences'], $r['paid_leave'], $r['unpaid_leave'], $r['vacations'], $r['holidays_worked'], $r['overtime_hours']];
                if ($data['detailed']) {
                    $values[] = $r['home_office'];
                }
                $writer->addRow(Row::fromValues($values));
            }

            if ($data['detailed']) {
                $writer->addNewSheetAndMakeItCurrent()->setName('Día por día');
                $writer->addRow(Row::fromValues(['No.', 'Empleado', 'Fecha', 'Estado', 'Entrada', 'Salida', 'Justificado', 'Festivo'], $bold));
                foreach ($data['rows'] as $r) {
                    foreach ($r['days'] as $d) {
                        $writer->addRow(Row::fromValues([
                            $r['code'], $r['name'], Carbon::parse($d['date'])->format('d/m/Y'),
                            $this->dayLabel($d), $d['check_in'], $d['check_out'],
                            $d['justified'] ? 'Sí' : '', $d['holiday'] ? 'Sí' : '',
                        ]));
                    }
                }
            }

            if ($data['payroll']) {
                $writer->addNewSheetAndMakeItCurrent()->setName('Pre-nómina');
                $writer->addRow(Row::fromValues([self::DISCLAIMER], $bold));
                $writer->addRow(Row::fromValues(['No.', 'Empleado', 'Área', 'Días trabajados', 'Faltas sin justificar', 'Retardos sin justificar',
                    'Horas extra dobles', 'Horas extra triples', 'Festivos trabajados', 'Sueldo del periodo', 'Descuentos', 'Tiempo extra',
                    'Festivos', 'Bonos', 'Prestaciones', 'Total'], $bold));
                foreach ($data['payroll'] as $p) {
                    $writer->addRow(Row::fromValues([
                        $p['employee']['employee_code'], $p['employee']['name'], $p['employee']['area'],
                        $p['metrics']['worked_days'], $p['metrics']['unjustified_absences'], $p['metrics']['unjustified_lates'],
                        $p['overtime']['double_hours'], $p['overtime']['triple_hours'], $p['metrics']['holidays_worked'],
                        $p['base'], $p['deductions'], $p['overtime']['amount'], $p['holiday_pay'], $p['bonus_total'], $p['benefit_total'], $p['total'],
                    ]));
                }
            }

            if ($data['bonuses']) {
                $writer->addNewSheetAndMakeItCurrent()->setName('Bonos');
                if ($data['partial']) {
                    $writer->addRow(Row::fromValues(['Periodo parcial: los bonos están en curso y pueden cambiar al cerrar el periodo.'], $bold));
                }
                $writer->addRow(Row::fromValues(['No.', 'Empleado', 'Bono o prestación', 'Monto'], $bold));
                foreach ($data['bonuses'] as $p) {
                    foreach ([...$p['bonuses'], ...$p['benefits']] as $bonus) {
                        $writer->addRow(Row::fromValues([$p['employee']['employee_code'], $p['employee']['name'], $bonus['name'], $bonus['amount']]));
                    }
                }
            }

            $writer->close();

            return (string) file_get_contents($path);
        } finally {
            @unlink($path);
        }
    }

    public function dayLabel(array $day): string
    {
        $label = self::STATUS_LABELS[$day['status']] ?? $day['status'];

        return $day['status'] === 'excused' && $day['excused_type']
            ? (self::EXCUSED_LABELS[$day['excused_type']] ?? $label)
            : $label;
    }
}
