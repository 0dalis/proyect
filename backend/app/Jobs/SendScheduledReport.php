<?php

namespace App\Jobs;

use App\Enums\PlanModule;
use App\Mail\notificacion\mailReporteProgramado;
use App\Models\ScheduledReport;
use App\Models\User;
use App\Support\ScheduledReportBuilder;
use App\Traits\functions;
use App\Tenancy\TenantManager;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Genera un reporte programado y lo envía.
 * - auto:   lo lanza reports:send-scheduled a la hora configurada.
 * - manual: "Enviar ahora" (con fecha de corte elegida).
 * - test:   "Enviar prueba": solo al correo de quien la pidió.
 * Todo envío queda en la bitácora de la empresa.
 */
class SendScheduledReport implements ShouldQueue
{
    use Queueable, functions;

    public int $tries = 2;

    public array $backoff = [300];

    public function __construct(
        public int $reportId,
        public string $cutoff,
        public string $mode = 'auto',
        public ?int $userId = null,
    ) {}

    public function handle(TenantManager $tenants): void
    {
        $report = ScheduledReport::query()->with('company.plan')->find($this->reportId);
        $company = $report?->company;

        if (! $report || ! $company) {
            return;
        }

        // Bajó de plan: no se envía (la tarea queda guardada)
        if (! $company->moduleAvailable(PlanModule::ScheduledReports)) {
            $report->forceFill(['last_status' => 'skipped', 'last_error' => 'Tu plan ya no incluye reportes programados.'])->save();

            return;
        }

        $user = $this->userId ? User::query()->find($this->userId) : null;
        $recipients = $this->mode === 'test' ? array_filter([$user?->email]) : $report->recipients;

        $tenants->run($company, function () use ($report, $company, $user, $recipients) {
            $file = app(ScheduledReportBuilder::class)->build($report, $company, Carbon::parse($this->cutoff));

            Mail::to($recipients)->send(new mailReporteProgramado((object) [
                'company' => $company->name,
                'title' => $report->name,
                'from' => $file['from'],
                'to' => $file['to'],
                'partial' => $file['partial'],
                'summary' => $file['summary'],
                'includesPayroll' => $report->include_payroll,
                'test' => $this->mode === 'test',
                'file' => $file,
            ]));

            // Solo el envío que alguien pidió fuera del calendario; el automático y la prueba no se registran
            if ($this->mode === 'manual') {
                $this->logActivity('exported', description: sprintf(
                    'Envió manualmente el reporte programado «%s» (%s al %s, %s) a %s',
                    $report->name, $file['from']->format('d/m/Y'), $file['to']->format('d/m/Y'),
                    strtoupper($report->format === 'pdf' ? 'pdf' : 'excel'), implode(', ', $recipients),
                ), actor: $user);
            }
        });

        if ($this->mode !== 'test') {
            $report->forceFill(['last_sent_at' => now(), 'last_status' => 'sent', 'last_error' => null])->save();
        }
    }

    public function failed(\Throwable $th): void
    {
        Log::warning('Reporte programado: no se pudo enviar', ['report' => $this->reportId, 'mode' => $this->mode, 'error' => $th->getMessage()]);

        if ($this->mode !== 'test') {
            ScheduledReport::query()->whereKey($this->reportId)->update([
                'last_status' => 'failed',
                'last_error' => mb_substr($th->getMessage(), 0, 250),
            ]);
        }
    }
}
