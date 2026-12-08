<?php

use App\Jobs\SendScheduledReport;
use App\Models\Company;
use App\Models\ScheduledReport;
use App\Support\FcmPush;
use App\Models\User;
use App\Models\Device;
use App\Tenancy\TenantManager;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

// Manual (en cada deploy): corre las migraciones de empresa en todas las bases; los pools compartidos se migran una sola vez
Artisan::command('tenants:migrate', function (TenantManager $tenants) {
    // Migra cada base donde hoy viven empresas; no las reasigna (una empresa Plus puede seguir en el pool básico)
    $databases = Company::query()->whereNotNull('database')->distinct()->pluck('database');

    foreach ($databases as $database) {
        $this->info("Migrando {$database}...");
        $tenants->migrateDatabase($database);
        $this->line(trim(Artisan::output()));
    }
})->purpose('Corre las migraciones de empresa en todas las bases (pools y dedicadas)');

// Prueba de push: php artisan push:test correo@empresa.com
Artisan::command('push:test {email} {--title=Prueba de AsistControl} {--body=Si ves esto, las notificaciones funcionan.}', function (TenantManager $tenants) {
    if (! FcmPush::configured()) {
        $this->error('Falta FIREBASE_CREDENTIALS en .env (ruta al JSON de la cuenta de servicio).');

        return 1;
    }

    $user = User::query()->where('email', $this->argument('email'))->first();
    if (! $user) {
        $this->error('No existe un usuario con ese correo.');

        return 1;
    }

    $tokens = $tenants->run($user->company, fn () => Device::query()
        ->where(fn ($q) => $q->where('user_id', $user->id)->when($user->employee_id, fn ($q) => $q->orWhere('employee_id', $user->employee_id)))
        ->whereNull('revoked_at')
        ->whereNotNull('push_token')
        ->pluck('push_token')
        ->all());

    if ($tokens === []) {
        $this->warn('Ese usuario no tiene celulares con token de push. Abre la app en el celular (con Firebase configurado) y vuelve a intentar.');

        return 1;
    }

    FcmPush::send($tokens, $this->option('title'), $this->option('body'), ['type' => 'test']);
    $this->info('Enviado a '.count($tokens).' celular(es). Revisa el log si no llega: storage/logs/laravel.log');
})->purpose('Manda una notificación push de prueba a los celulares de un usuario');

// Diario a medianoche: Telescope guarda cada petición; se conservan solo las últimas 48 horas
Schedule::command('telescope:prune --hours=48')->daily();

// Cada hora: 3 días después de un cobro fallido, la empresa pasa a Free y se avisa al dueño
Schedule::command('billing:downgrade-overdue')->hourly();

// Diario a medianoche: borra los registros cuyo dueño no confirmó el correo en 30 días
Schedule::command('accounts:prune-unverified')->daily();

// Diario a la 1:00: borra las fotos de checada más antiguas de lo que guarda el plan (Básico/Plus 4 meses, Premium 1 año)
Schedule::command('attendance:prune-photos')->dailyAt('01:00');

// Día 1 de cada mes a la 1:30: la bitácora de más de 12 meses (Premium 24) pasa a un CSV por empresa y se borra de la tabla
Schedule::command('activity:archive')->monthlyOn(1, '01:30')->withoutOverlapping();

// Cada hora: borrado definitivo de las empresas 30 días después de su solicitud de baja
Schedule::command('companies:purge-deleted')->hourly();

// Cada hora: avisa al dueño 3 días antes del primer cobro y el día del cobro
Schedule::command('billing:trial-reminders')->hourly();

// Cada hora: renovación cancelada → aviso 3 días antes y paso a Free al terminar el periodo
Schedule::command('billing:end-canceled-plans')->hourly();

// Diario a las 3:00: fecha del próximo cobro desde Stripe, por si se perdió un webhook
Schedule::command('billing:sync-renewals')->dailyAt('03:00');

// Semanal, en la ventana de config/tenancy.php (sábados 2:00 a. m., centro de México): las empresas que subieron
// a Premium pasan a su base dedicada; mientras, las checadas se encolan. Sin traslapes si la anterior sigue corriendo
Schedule::command('companies:move-to-dedicated')
    ->weeklyOn(config('tenancy.move_window.day'), config('tenancy.move_window.time'))
    ->timezone(config('tenancy.move_window.timezone'))
    ->withoutOverlapping();

// Diario a medianoche: borra los tokens vencidos de la app móvil (ya no valen por SANCTUM_EXPIRATION)
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Reportes programados (Plus y Premium): encola los que ya tocan
Artisan::command('reports:send-scheduled', function () {
    $due = ScheduledReport::query()->with('company')
        ->where('is_active', true)->whereNotNull('next_run_at')->where('next_run_at', '<=', now())->get();

    foreach ($due as $report) {
        $scheduledAt = $report->next_run_at;
        // Se reclama moviendo next_run_at: si otro proceso ya lo hizo, no se envía doble.
        // El siguiente se calcula desde ahora: tras una caída no se mandan envíos atrasados en ráfaga.
        $claimed = ScheduledReport::query()->whereKey($report->id)->where('next_run_at', $scheduledAt)
            ->update(['next_run_at' => $report->nextRunAfter(now()), 'skip_next_run' => false]);

        if (! $claimed || $report->skip_next_run) {
            continue;
        }

        // El periodo termina el día anterior al envío, en la hora local de la empresa
        SendScheduledReport::dispatch($report->id, $scheduledAt->copy()->setTimezone($report->timezone())->subDay()->toDateString());
        $this->line("Encolado: {$report->name} (empresa {$report->company_id})");
    }
})->purpose('Envía los reportes programados que ya tocan');
Schedule::command('reports:send-scheduled')->everyFiveMinutes()->withoutOverlapping();
