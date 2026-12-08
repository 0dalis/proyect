<?php

namespace Tests\Feature;

use App\Enums\AttendanceChannel;
use App\Enums\Role;
use App\Mail\notificacion\mailReporteProgramado;
use App\Models\ActivityLog;
use App\Models\Company;
use App\Models\Employee;
use App\Models\ScheduledReport;
use App\Support\ScheduledReportBuilder;
use App\Tenancy\TenantManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Reportes programados por correo: cuándo se envían, qué periodo cubren,
 * quién los maneja y que sus números sean los mismos del sistema.
 */
class ScheduledReportTest extends TestCase
{
    private Company $company;

    private Employee $employee;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->createCompany('plus', ['payroll_enabled' => true, 'bonuses_enabled' => true]);
        $this->employee = $this->createEmployee($this->company, ['hired_on' => '2026-01-01', 'salary' => 7500, 'salary_period' => 'biweekly']);

        // Lunes 21 a viernes 25 de septiembre de 2026; el jueves no vino, el viernes se quedó 1 h 40 min de más
        $this->travelTo(Carbon::parse('2026-09-26 12:00', 'America/Mexico_City'));
        foreach (['21', '22', '23'] as $day) {
            $this->punch("2026-09-{$day} 08:58");
            $this->punch("2026-09-{$day} 18:00");
        }
        $this->punch('2026-09-25 09:20');
        $this->punch('2026-09-25 19:40');
    }

    private function punch(string $time): void
    {
        app(TenantManager::class)->connect($this->company);
        $this->registerAttendance($this->employee->refresh(), AttendanceChannel::KioskPin, [], Carbon::parse($time, 'America/Mexico_City'));
    }

    private function payload(array $overrides = []): array
    {
        return [
            'name' => 'Semana para el contador', 'frequency' => 'weekly', 'weekday' => 1, 'send_time' => '06:00',
            'employees_scope' => 'all', 'format' => 'xlsx', 'detail' => 'detailed',
            'recipients' => ['contador@despacho.mx'], ...$overrides,
        ];
    }

    public function test_send_dates_and_periods(): void
    {
        $report = new ScheduledReport(['frequency' => 'biweekly', 'month_days' => [13, 27], 'send_time' => '09:00']);
        $report->setRelation('company', $this->company);

        // Ahora: sábado 26 sep, 12:00 (CDMX) → domingo 27 a las 9:00 CDMX = 15:00 UTC
        $this->assertSame('2026-09-27 15:00', $report->nextRunAfter(now())->format('Y-m-d H:i'));
        // Corte el 12 → quincena parcial del 1 al 12; corte el 26 → del 16 al 26
        $this->assertSame(['2026-09-01', '2026-09-12'], array_map(fn ($d) => $d->toDateString(), $report->periodFor(Carbon::parse('2026-09-12'))));
        $this->assertSame(['2026-09-16', '2026-09-26'], array_map(fn ($d) => $d->toDateString(), $report->periodFor(Carbon::parse('2026-09-26'))));

        $report->fill(['frequency' => 'weekly', 'weekday' => 1, 'send_time' => '06:00', 'month_days' => null]);
        $this->assertSame('2026-09-28 12:00', $report->nextRunAfter(now())->format('Y-m-d H:i'));
        $this->assertSame(['2026-09-21', '2026-09-27'], array_map(fn ($d) => $d->toDateString(), $report->periodFor(Carbon::parse('2026-09-27'))));

        // Mensual el último día: en febrero cae el 28
        $report->fill(['frequency' => 'monthly', 'weekday' => null, 'month_days' => [0], 'send_time' => '18:30']);
        $this->assertSame('2027-02-28 18:30', $report->nextRunAfter(Carbon::parse('2027-02-01 12:00', 'America/Mexico_City'))->setTimezone('America/Mexico_City')->format('Y-m-d H:i'));
        $this->assertSame('Último día · 18:30', $report->scheduleLabel());
    }

    public function test_only_plus_and_premium_owners_or_admins_manage_them(): void
    {
        $owner = $this->ownerOf($this->company);
        $this->as($owner)->postJson('/api/reports/scheduled', $this->payload())->assertCreated()
            ->assertJsonPath('schedule_label', 'Lunes · 06:00');

        // Gerentes tienen "Reportes" pero no son administradores
        $manager = $this->createUserFor($this->company, $this->createEmployee($this->company), [Role::Manager]);
        $this->as($manager)->getJson('/api/reports/scheduled')->assertForbidden();

        $basico = $this->createCompany('basico');
        $this->as($this->ownerOf($basico))->getJson('/api/reports/scheduled')->assertForbidden()->assertJsonPath('code', 'module_not_in_plan');
    }

    public function test_limits_and_validation(): void
    {
        $owner = $this->ownerOf($this->company);

        $this->as($owner)->postJson('/api/reports/scheduled', $this->payload(['frequency' => 'biweekly', 'month_days' => [13]]))
            ->assertUnprocessable()->assertJsonPath('errors.month_days.0', 'Elige dos días del mes.');
        $this->as($owner)->postJson('/api/reports/scheduled', $this->payload(['send_time' => '06:15']))
            ->assertUnprocessable()->assertJsonValidationErrors('send_time');
        $this->as($owner)->postJson('/api/reports/scheduled', $this->payload(['recipients' => ['a@x.mx', 'b@x.mx', 'c@x.mx', 'd@x.mx']]))
            ->assertUnprocessable()->assertJsonPath('errors.recipients.0', 'Puedes enviarlo a máximo 3 correos.');
        // La pre-nómina pide aceptar el aviso
        $this->as($owner)->postJson('/api/reports/scheduled', $this->payload(['include_payroll' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors('payroll_acknowledged');

        foreach (range(1, 4) as $i) {
            $this->as($owner)->postJson('/api/reports/scheduled', $this->payload(['name' => "Reporte {$i}"]))->assertCreated();
        }
        $this->as($owner)->postJson('/api/reports/scheduled', $this->payload())
            ->assertUnprocessable()->assertJsonPath('errors.report.0', 'Puedes tener hasta 4 reportes programados.');
    }

    public function test_report_numbers_match_the_attendance_report_and_payroll(): void
    {
        $owner = $this->ownerOf($this->company);
        $id = $this->as($owner)->postJson('/api/reports/scheduled', $this->payload(['include_payroll' => true, 'payroll_acknowledged' => true]))
            ->assertCreated()->json('id');
        $report = ScheduledReport::query()->with('company')->findOrFail($id);

        app(TenantManager::class)->connect($this->company);
        $builder = app(ScheduledReportBuilder::class);
        $data = $builder->data($report, $this->company, ...$report->periodFor(Carbon::parse('2026-09-27')));
        $row = $data['rows'][0];
        $payroll = $data['payroll'][0];

        $this->assertSame(5, $row['scheduled']);
        $this->assertSame(4, $row['worked']);
        $this->assertSame(1, $row['lates']);
        $this->assertSame(1, $row['unjustified_absences']);
        // Horas extra: las mismas que paga la pre-nómina (1 h 40 min → bloques de 30 min = 1.5 h)
        $this->assertSame(1.5, $row['overtime_hours']);
        $this->assertSame($row['overtime_hours'], $payroll['overtime']['double_hours'] + $payroll['overtime']['triple_hours']);
        // Mismas métricas que /api/reports/attendance
        $api = $this->as($owner)->getJson('/api/reports/attendance?from=2026-09-21&to=2026-09-27')->json('rows.0.metrics');
        $this->assertSame([$api['worked_days'], $api['unjustified_lates'], $api['unjustified_absences']], [$row['worked'], $row['unjustified_lates'], $row['unjustified_absences']]);

        // Archivos válidos
        $this->assertStringStartsWith('PK', $builder->build($report, $this->company, Carbon::parse('2026-09-27'))['content']);
        $report->format = 'pdf';
        $this->assertStringStartsWith('%PDF', $builder->build($report, $this->company, Carbon::parse('2026-09-27'))['content']);
    }

    public function test_due_reports_are_sent_once_and_logged(): void
    {
        Mail::fake();
        $owner = $this->ownerOf($this->company);
        $id = $this->as($owner)->postJson('/api/reports/scheduled', $this->payload(['recipients' => ['contador@despacho.mx', 'rh@empresa.mx']]))->json('id');

        // Lunes 28 a las 6:00 CDMX: le toca
        $this->travelTo(Carbon::parse('2026-09-28 06:00', 'America/Mexico_City'));
        $this->artisan('reports:send-scheduled')->assertSuccessful();
        $this->artisan('reports:send-scheduled')->assertSuccessful();

        Mail::assertSent(mailReporteProgramado::class, 1);
        Mail::assertSent(mailReporteProgramado::class, fn ($mail) => $mail->hasTo('contador@despacho.mx') && $mail->hasTo('rh@empresa.mx')
            && $mail->object->from->toDateString() === '2026-09-21' && $mail->object->to->toDateString() === '2026-09-27');

        $report = ScheduledReport::query()->findOrFail($id);
        $this->assertSame('sent', $report->last_status);
        $this->assertSame('2026-10-05 06:00', $report->next_run_at->setTimezone('America/Mexico_City')->format('Y-m-d H:i'));
    }

    public function test_send_now_can_skip_the_next_automatic_one_and_test_goes_only_to_the_requester(): void
    {
        Mail::fake();
        $owner = $this->ownerOf($this->company);
        $id = $this->as($owner)->postJson('/api/reports/scheduled', $this->payload())->json('id');

        $this->as($owner)->postJson("/api/reports/scheduled/{$id}/send", ['cutoff' => '2026-09-25', 'skip_next' => true])->assertStatus(202);
        Mail::assertSent(mailReporteProgramado::class, fn ($mail) => $mail->hasTo('contador@despacho.mx') && $mail->object->to->toDateString() === '2026-09-25');

        // El automático del lunes se omite una vez
        $this->travelTo(Carbon::parse('2026-09-28 06:05', 'America/Mexico_City'));
        $this->artisan('reports:send-scheduled')->assertSuccessful();
        Mail::assertSent(mailReporteProgramado::class, 1);
        $this->assertFalse(ScheduledReport::query()->findOrFail($id)->skip_next_run);

        $this->as($owner)->postJson("/api/reports/scheduled/{$id}/test")->assertStatus(202);
        Mail::assertSent(mailReporteProgramado::class, fn ($mail) => $mail->object->test && $mail->hasTo($owner->email) && ! $mail->hasTo('contador@despacho.mx'));

        // Solo el envío manual queda en la bitácora; el automático y la prueba no
        app(TenantManager::class)->connect($this->company);
        $this->assertSame(1, ActivityLog::query()->where('action', 'exported')->count());
        $this->assertTrue(ActivityLog::query()->where('description', 'like', 'Envió manualmente el reporte programado%')->where('user_id', $owner->id)->exists());
    }

    public function test_changing_recipients_is_logged(): void
    {
        $owner = $this->ownerOf($this->company);
        $id = $this->as($owner)->postJson('/api/reports/scheduled', $this->payload())->json('id');

        $this->as($owner)->putJson("/api/reports/scheduled/{$id}", $this->payload(['recipients' => ['nuevo@despacho.mx']]))->assertOk();

        app(TenantManager::class)->connect($this->company);
        $this->assertTrue(ActivityLog::query()->where('description', 'Cambió los destinatarios del reporte «Semana para el contador»: contador@despacho.mx → nuevo@despacho.mx')->exists());
    }
}
