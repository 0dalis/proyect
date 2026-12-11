<?php

namespace Database\Seeders;

use App\Enums\AttendanceChannel;
use App\Models\AttendanceRecord;
use App\Models\Company;
use App\Models\Employee;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Checadas de HOY para la empresa demo, para que el Inicio del panel tenga
 * datos al tomar las capturas del landing. Se puede correr varias veces:
 * borra las de hoy y las vuelve a crear. Solo para desarrollo.
 *
 *   php artisan db:seed --class=DemoTodaySeeder
 */
class DemoTodaySeeder extends Seeder
{
    /** Minutos respecto a la entrada del turno; el último del turno de día no checa (falta). */
    private const OFFSETS = [-12, -6, -9, -3, -14, 22, -1, -8, -5];

    public function run(TenantManager $tenants): void
    {
        // Cuentas con contraseña "password" y PIN 123456: jamás en producción
        if (app()->isProduction()) {
            throw new \RuntimeException('Este seeder es solo para desarrollo.');
        }
        $register = new class { use functions; };

        $tenants->connect(Company::query()->where('slug', 'almacenes-demo')->firstOrFail());
        $employees = Employee::query()->with('shift', 'office')->orderBy('id')->get();

        AttendanceRecord::query()->whereIn('work_date', $employees->map(fn (Employee $e) => now($e->office->timezone)->toDateString())->unique())->delete();

        $i = 0;
        foreach ($employees as $employee) {
            $now = now($employee->office->timezone);
            $start = Carbon::parse($now->toDateString().' '.$employee->shift->starts_at, $employee->office->timezone);
            // Turnos que hoy no tocan o aún no empiezan quedan como "aún no es su hora"
            if (! $employee->shift->isActiveOn($now->dayOfWeekIso) || $start->isAfter($now) || $i >= count(self::OFFSETS)) {
                continue;
            }
            $at = $start->copy()->addMinutes(self::OFFSETS[$i++]);
            if ($at->isBefore($now)) {
                $register->registerAttendance($employee, AttendanceChannel::KioskPin, [], $at);
            }
        }

        $tenants->forget();
        $this->command?->info("Checadas de hoy creadas: {$i}");
    }
}
