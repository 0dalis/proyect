<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Enums\Role;
use App\Mail\notificacion\mailNotificacionPanel;
use App\Models\Area;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Models\EmployeeRequest;
use App\Models\Office;
use App\Models\PanelNotification;
use App\Models\Shift;
use App\Models\User;
use App\Tenancy\TenantManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Inicio de la empresa (estado de hoy, por oficina y turno, métricas del mes)
 * y la campana de notificaciones del panel.
 */
class DashboardAndNotificationsTest extends TestCase
{
    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        // Los empleados también usan el panel web (y su campana)
        $this->company = $this->createCompany('plus', ['employees_can_use_web' => true]);
        $this->owner = $this->ownerOf($this->company);
        // Lunes 28/09/2026, 10:30 en CDMX
        $this->travelTo(Carbon::parse('2026-09-28 10:30', 'America/Mexico_City'));
    }

    private function checkIn(Employee $employee, string $status, int $minutesLate = 0): void
    {
        app(TenantManager::class)->connect($this->company);

        AttendanceRecord::query()->create([
            'employee_id' => $employee->id,
            'office_id' => $employee->office_id,
            'shift_id' => $employee->shift_id,
            'work_date' => '2026-09-28',
            'type' => 'check_in',
            'recorded_at' => Carbon::parse('2026-09-28 09:05', 'America/Mexico_City')->addMinutes($minutesLate),
            'channel' => 'app_pin',
            'status' => $status,
            'minutes_late' => $minutesLate,
        ]);
    }

    private function approved(Employee $employee, string $type, string $from, string $to): void
    {
        app(TenantManager::class)->connect($this->company);

        EmployeeRequest::query()->create([
            'employee_id' => $employee->id, 'type' => $type, 'starts_on' => $from, 'ends_on' => $to, 'reason' => 'Motivo',
        ])->forceFill(['status' => RequestStatus::Approved])->save();
    }

    public function test_today_shows_who_registered_attendance_and_who_did_not(): void
    {
        $onTime = $this->createEmployee($this->company, ['first_name' => 'Ana', 'last_name' => 'Puntual']);
        $late = $this->createEmployee($this->company, ['first_name' => 'Beto', 'last_name' => 'Tarde']);
        $this->createEmployee($this->company, ['first_name' => 'Carla', 'last_name' => 'Ausente']);
        $vacation = $this->createEmployee($this->company, ['first_name' => 'Dora', 'last_name' => 'Playa']);
        $leave = $this->createEmployee($this->company);

        // Segunda oficina con turno de tarde y un turno de fin de semana
        $north = Office::query()->create(['name' => 'Sucursal Norte', 'timezone' => 'America/Mexico_City']);
        $evening = Shift::query()->create([
            'office_id' => $north->id, 'name' => 'Tarde', 'starts_at' => '14:00', 'ends_at' => '22:00',
            'break_minutes' => 0, 'weekdays' => [1, 2, 3, 4, 5], 'tolerance_minutes' => 10, 'absence_after_minutes' => 30,
        ]);
        $weekend = Shift::query()->create([
            'office_id' => $north->id, 'name' => 'Fin de semana', 'starts_at' => '08:00', 'ends_at' => '16:00',
            'break_minutes' => 0, 'weekdays' => [6, 7], 'tolerance_minutes' => 10, 'absence_after_minutes' => 30,
        ]);
        $this->createEmployee($this->company, ['office_id' => $north->id, 'shift_id' => $evening->id]);
        $this->createEmployee($this->company, ['office_id' => $north->id, 'shift_id' => $weekend->id]);

        $this->checkIn($onTime, 'on_time');
        $this->checkIn($late, 'late', 25);
        $this->approved($vacation, 'vacation', '2026-09-28', '2026-10-02');
        $this->approved($leave, 'leave', '2026-09-28', '2026-09-28');

        $response = $this->as($this->owner)->getJson('/api/dashboard')->assertOk();
        $this->assertSame(2, collect($response->json('team.people'))->where('in_office', true)->count());

        $response
            ->assertJsonPath('team.total', 7)
            // El de fin de semana descansa hoy: no cuenta
            ->assertJsonPath('team.scheduled', 6)
            ->assertJsonPath('team.registered', 2)
            ->assertJsonPath('team.in_office_now', 2)
            ->assertJsonPath('team.counts.on_time', 1)
            ->assertJsonPath('team.counts.late', 1)
            ->assertJsonPath('team.counts.missing', 1)
            ->assertJsonPath('team.counts.vacation', 1)
            ->assertJsonPath('team.counts.leave', 1)
            ->assertJsonPath('team.counts.upcoming', 1)
            ->assertJsonPath('team.counts.rest', 1)
            ->assertJsonCount(7, 'team.people')
            // Los avatares de "En la oficina ahora" salen de estas fichas
            ->assertJsonPath('team.people.0.photo_url', null)
            ->assertJsonPath('team.people.1.state', 'late')
            ->assertJsonPath('team.people.1.minutes_late', 25)
            ->assertJsonPath('team.people.2.name', 'Carla Ausente')
            ->assertJsonPath('today.checked_in', 2)
            ->assertJsonPath('month.top_lates.0.name', 'Beto Tarde')
            ->assertJsonPath('punctuality.current', 50)
            ->assertJsonPath('upcoming_vacations.0.name', 'Dora Playa')
            ->assertJsonPath('upcoming_vacations.0.ongoing', true);

        // La gráfica de 14 días: hoy cuadra con "Así va el día" y un día hábil sin entradas es falta
        $series = collect($response->json('series'))->keyBy('day');
        $this->assertSame(['day' => '2026-09-28', 'on_time' => 1, 'late' => 1, 'absent' => 1, 'excused' => 2], $series['2026-09-28']);
        $this->assertGreaterThan(0, $series['2026-09-25']['absent']);

        $offices = collect($response->json('team.by_office'))->keyBy('name');
        $this->assertSame(2, $offices['Sucursal Norte']['total']);
        $this->assertSame(1, $offices['Sucursal Norte']['counts']['upcoming']);
        $this->assertCount(3, $response->json('team.by_shift'));
    }

    public function test_without_check_in_it_is_a_late_until_the_absence_limit(): void
    {
        $employee = $this->createEmployee($this->company);
        $shift = $employee->shift;
        $state = function (string $time) use ($employee): string {
            $this->travelTo(Carbon::parse("2026-09-28 {$time}", 'America/Mexico_City'));

            return collect($this->as($this->owner)->getJson('/api/dashboard')->assertOk()->json('team.people'))
                ->firstWhere('id', $employee->id)['state'];
        };
        $at = fn (int $minutes) => Carbon::parse("2026-09-28 {$shift->starts_at}")->addMinutes($minutes)->format('H:i');

        $this->assertSame('overdue', $state($at($shift->tolerance_minutes + 1)));
        $this->assertSame('missing', $state($at($shift->absence_after_minutes + 1)));
    }

    public function test_by_office_is_empty_with_a_single_office(): void
    {
        $this->createEmployee($this->company);

        $this->as($this->owner)->getJson('/api/dashboard')
            ->assertJsonPath('team.by_office', [])
            ->assertJsonPath('team.by_shift', []);
    }

    public function test_requests_notify_reviewers_and_decisions_notify_the_requester(): void
    {
        Mail::fake();
        app(TenantManager::class)->connect($this->company);
        $sales = Area::query()->create(['name' => 'Ventas']);
        $warehouse = Area::query()->create(['name' => 'Almacén']);
        $admin = $this->createUserFor($this->company, $this->createEmployee($this->company), [Role::Admin]);
        $managerEmployee = $this->createEmployee($this->company, ['area_id' => $sales->id]);
        $sales->managers()->attach($managerEmployee->id);
        $manager = $this->createUserFor($this->company, $managerEmployee, [Role::Manager, Role::Employee]);
        $otherManagerEmployee = $this->createEmployee($this->company, ['area_id' => $warehouse->id]);
        $warehouse->managers()->attach($otherManagerEmployee->id);
        $otherManager = $this->createUserFor($this->company, $otherManagerEmployee, [Role::Manager, Role::Employee]);
        $seller = $this->createUserFor($this->company, $this->createEmployee($this->company, ['first_name' => 'Luis', 'last_name' => 'Vega', 'area_id' => $sales->id]));

        $id = $this->as($seller, 'app')->postJson('/api/requests', [
            'type' => 'leave', 'starts_on' => '2026-09-30', 'reason' => 'Cita médica',
        ])->assertCreated()->json('id');

        // Revisan: dueño, administrador y el gerente de Ventas; no el de Almacén ni el propio empleado
        foreach ([$this->owner, $admin, $manager] as $reviewer) {
            $this->as($reviewer)->getJson('/api/panel-notifications')
                ->assertJsonPath('unread', 1)
                ->assertJsonPath('data.0.type', 'request_submitted')
                ->assertJsonPath('data.0.title', 'Luis Vega pidió permiso con goce')
                ->assertJsonPath('data.0.link', '/panel/solicitudes');
        }
        $this->as($otherManager)->getJson('/api/panel-notifications/unread')->assertJsonPath('unread', 0);
        $this->as($seller)->getJson('/api/panel-notifications/unread')->assertJsonPath('unread', 0);

        // La misma notificación llega por correo a cada revisor
        foreach ([$this->owner, $admin, $manager] as $reviewer) {
            Mail::assertSent(mailNotificacionPanel::class, fn ($mail) => $mail->hasTo($reviewer->email)
                && $mail->object->title === 'Luis Vega pidió permiso con goce');
        }
        Mail::assertNotSent(mailNotificacionPanel::class, fn ($mail) => $mail->hasTo($otherManager->email));

        // Rechazar sin motivo solo lo puede el dueño; RH y gerentes deben escribirlo
        $this->as($admin)->postJson("/api/requests/{$id}/review", ['decision' => 'rejected'])
            ->assertUnprocessable()->assertJsonValidationErrors('notes');
        $this->as($admin)->postJson("/api/requests/{$id}/review", ['decision' => 'rejected', 'notes' => 'Hay inventario ese día'])->assertOk();

        $this->as($seller)->getJson('/api/panel-notifications')
            ->assertJsonPath('unread', 1)
            ->assertJsonPath('data.0.type', 'request_rejected')
            ->assertJsonPath('data.0.title', 'Rechazaron tu permiso con goce');
        $this->assertStringContainsString('Hay inventario ese día', $this->as($seller)->getJson('/api/panel-notifications')->json('data.0.body'));
        Mail::assertSent(mailNotificacionPanel::class, fn ($mail) => $mail->hasTo($seller->email)
            && $mail->object->title === 'Rechazaron tu permiso con goce'
            && str_contains($mail->object->body, 'Hay inventario ese día'));

        // Ya revisada: deja de estar pendiente en la campana de los demás
        $this->as($this->owner)->getJson('/api/panel-notifications/unread')->assertJsonPath('unread', 0);
    }

    public function test_announcements_reach_every_recipient_except_the_author(): void
    {
        $admin = $this->createUserFor($this->company, $this->createEmployee($this->company), [Role::Admin]);
        $employee = $this->createUserFor($this->company, $this->createEmployee($this->company));

        $this->as($this->owner)->postJson('/api/announcements', [
            'title' => 'Junta general', 'body' => 'El viernes a las 10', 'audience_type' => 'all',
        ])->assertCreated();

        // "A todos" es a todos: también al admin de RH, que es empleado
        $this->as($employee)->getJson('/api/panel-notifications')
            ->assertJsonPath('data.0.type', 'announcement')
            ->assertJsonPath('data.0.title', 'Junta general');
        $this->as($admin)->getJson('/api/panel-notifications')
            ->assertJsonPath('data.0.type', 'announcement')
            ->assertJsonPath('data.0.title', 'Junta general');
        // Quien lo publicó no se notifica a sí mismo
        $this->as($this->owner)->getJson('/api/panel-notifications/unread')->assertJsonPath('unread', 0);

        // Si lo publica el admin, él no lo recibe y los demás sí
        $this->as($admin)->postJson('/api/announcements', [
            'title' => 'Posada', 'body' => 'El 20 de diciembre', 'audience_type' => 'all',
        ])->assertCreated();
        $this->as($admin)->getJson('/api/panel-notifications')->assertJsonPath('data.0.title', 'Junta general');
        $this->as($employee)->getJson('/api/panel-notifications')->assertJsonPath('data.0.title', 'Posada');

        // Leerlo en la campana también lo marca leído en "Avisos"
        $notification = $this->as($employee)->getJson('/api/panel-notifications')->json('data.0.id');
        // Tiene dos avisos (Junta y Posada): al leer la Posada queda uno pendiente
        $this->as($employee)->postJson("/api/panel-notifications/{$notification}/read")->assertOk()->assertJsonPath('unread', 1);
        $posada = collect($this->as($employee)->getJson('/api/notifications')->json('data'))->firstWhere('title', 'Posada');
        $this->assertNotNull($posada['pivot']['read_at']);
    }

    public function test_announcements_and_events_filter_by_date_in_the_company_timezone(): void
    {
        $tz = $this->company->timezone ?: config('app.timezone');
        $this->travelTo(Carbon::parse('2026-11-01 10:00', $tz));
        $this->as($this->owner)->postJson('/api/announcements', ['title' => 'Viejo', 'body' => 'x', 'audience_type' => 'all'])->assertCreated();
        // 23:30 del día 20 en la empresa ya es el 21 en UTC: cuenta como del 20
        $this->travelTo(Carbon::parse('2026-11-20 23:30', $tz));
        $this->as($this->owner)->postJson('/api/announcements', ['title' => 'Nuevo', 'body' => 'x', 'audience_type' => 'all'])->assertCreated();
        $this->as($this->owner)->postJson('/api/announcements', ['title' => 'Programado', 'body' => 'x', 'audience_type' => 'all', 'publish_at' => now()->addWeek()->toIso8601String()])->assertCreated();

        $this->as($this->owner)->getJson('/api/announcements?from=2026-11-20&to=2026-11-20')
            ->assertOk()->assertJsonCount(2, 'data')
            ->assertJsonPath('stats.scheduled', 1)
            ->assertJsonPath('stats.sent_this_month', 2); // los KPIs no dependen del filtro
        $this->as($this->owner)->getJson('/api/announcements?from=2026-11-01&to=2026-11-01')->assertJsonCount(1, 'data')->assertJsonPath('data.0.title', 'Viejo');
        $this->as($this->owner)->getJson('/api/announcements?from=2026-11-21')->assertJsonCount(0, 'data');
        $this->as($this->owner)->getJson('/api/announcements?from=2026-11-20&to=2026-11-01')->assertJsonValidationErrors('to');
        $this->as($this->owner)->getJson('/api/announcements?from=ayer')->assertJsonValidationErrors('from');

        // En diciembre, los de noviembre ya cuentan como "mes pasado" (el programado ya salió el 27)
        $this->travelTo(Carbon::parse('2026-12-05 10:00', $tz));
        $this->as($this->owner)->getJson('/api/announcements')
            ->assertJsonPath('stats.sent_this_month', 0)
            ->assertJsonPath('stats.sent_last_month', 3);

        $this->as($this->owner)->postJson('/api/events', ['title' => 'Capacitación', 'starts_at' => '2026-12-15T09:00', 'audience_type' => 'all'])->assertCreated();
        // Por la fecha del evento, no por cuándo se creó; sin "to" entran los próximos
        $this->as($this->owner)->getJson('/api/events?from=2026-12-15&to=2026-12-15')->assertJsonCount(1, 'data');
        $this->as($this->owner)->getJson('/api/events?from=2026-11-20&to=2026-11-30')->assertJsonCount(0, 'data');
        $this->as($this->owner)->getJson('/api/events?from=2026-11-07')->assertJsonCount(1, 'data');
    }

    public function test_read_trend_shows_the_last_announcements_oldest_first_without_the_last_day(): void
    {
        $employees = [
            $this->createUserFor($this->company, $this->createEmployee($this->company)),
            $this->createUserFor($this->company, $this->createEmployee($this->company)),
        ];
        $post = fn (string $title) => $this->as($this->owner)->postJson('/api/announcements', ['title' => $title, 'body' => 'x', 'audience_type' => 'all'])->assertCreated()->json('id');

        $this->travelTo(now()->subDays(3));
        $both = $post('Lo leyeron los dos');
        $this->travel(1)->days();
        $post('Nadie lo leyó');
        $this->travelBack();
        $recent = $post('Recién enviado');
        foreach ($employees as $employee) {
            $this->as($employee, 'app')->postJson("/api/notifications/{$both}/read")->assertOk();
            $this->as($employee, 'app')->postJson("/api/notifications/{$recent}/read")->assertOk();
        }

        // Del más viejo al más nuevo; el de hoy todavía no cuenta
        $this->as($this->owner)->getJson('/api/announcements')->assertJsonPath('stats.read_trend', [100, 0]);
    }

    public function test_tapping_the_push_opens_only_my_announcement_and_marks_it_read(): void
    {
        $employee = $this->createUserFor($this->company, $this->createEmployee($this->company));
        $area = Area::query()->create(['name' => 'Otra área']);
        $outsider = $this->createUserFor($this->company, $this->createEmployee($this->company, ['area_id' => $area->id]));

        $id = $this->as($this->owner)->postJson('/api/announcements', [
            'title' => 'Junta', 'body' => 'El viernes a las 10', 'link_url' => 'https://example.com/agenda',
            'audience_type' => 'employees', 'audience_ids' => [$employee->employee_id],
        ])->assertCreated()->json('id');
        $scheduled = $this->as($this->owner)->postJson('/api/announcements', [
            'title' => 'Después', 'body' => 'x', 'audience_type' => 'all', 'publish_at' => now()->addDay()->toIso8601String(),
        ])->assertCreated()->json('id');

        $this->as($employee, 'app')->getJson("/api/notifications/{$id}")->assertOk()
            ->assertJsonPath('title', 'Junta')
            ->assertJsonPath('link_url', 'https://example.com/agenda')
            ->assertJsonPath('read_at', null);
        // A quien no le llegó, programado aún o inexistente: 404
        $this->as($outsider, 'app')->getJson("/api/notifications/{$id}")->assertNotFound();
        $this->as($employee, 'app')->getJson("/api/notifications/{$scheduled}")->assertNotFound();
        $this->as($employee, 'app')->getJson('/api/notifications/999999')->assertNotFound();

        // Leerlo en la app lo quita también de la campana
        // (en pruebas la cola es síncrona: el programado también ya está en la campana)
        $before = $this->as($employee, 'app')->getJson('/api/panel-notifications/unread')->json('unread');
        $this->as($employee, 'app')->postJson("/api/notifications/{$id}/read")->assertOk();
        $this->as($employee, 'app')->getJson('/api/panel-notifications/unread')->assertJsonPath('unread', $before - 1);
        $this->assertNotNull($this->as($employee, 'app')->getJson("/api/notifications/{$id}")->json('read_at'));
    }

    public function test_users_only_touch_their_own_notifications(): void
    {
        $employee = $this->createUserFor($this->company, $this->createEmployee($this->company));
        app(TenantManager::class)->connect($this->company);
        $mine = PanelNotification::query()->create(['user_id' => $this->owner->id, 'type' => 'request_submitted', 'title' => 'A']);
        PanelNotification::query()->create(['user_id' => $this->owner->id, 'type' => 'request_submitted', 'title' => 'B']);

        $this->as($employee)->postJson("/api/panel-notifications/{$mine->id}/read")->assertNotFound();

        $this->as($this->owner)->postJson('/api/panel-notifications/read-all')->assertOk()->assertJsonPath('unread', 0);
        $this->as($this->owner)->getJson('/api/panel-notifications?unread=1')->assertJsonCount(0, 'data');
        $this->as($this->owner)->getJson('/api/panel-notifications')->assertJsonCount(2, 'data');
    }
}
