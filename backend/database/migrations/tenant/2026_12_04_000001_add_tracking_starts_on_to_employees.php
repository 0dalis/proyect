<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;

/**
 * Inicio de registro: desde qué día el sistema cuenta asistencias y faltas del
 * empleado (distinto de hired_on, que es la antigüedad para vacaciones). Si RH no
 * lo captura, se llena solo con su primera checada. A los que ya existen se les
 * pone su alta en el sistema (created_at), o su primera checada si es anterior.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->date('tracking_starts_on')->nullable()->after('hired_on');
        });

        $db = Schema::getConnection();
        $firstRecords = $db->table('attendance_records')
            ->selectRaw('employee_id, min(work_date) as first_day')
            ->groupBy('employee_id')
            ->pluck('first_day', 'employee_id');

        $db->table('employees')
            ->leftJoin('offices', 'offices.id', '=', 'employees.office_id')
            ->select('employees.id', 'employees.created_at', 'offices.timezone')
            ->orderBy('employees.id')
            ->each(function (object $employee) use ($db, $firstRecords): void {
                if ($employee->created_at === null) {
                    return;
                }
                // created_at está en UTC: el día cuenta en la zona de su oficina
                $created = Carbon::parse($employee->created_at, 'UTC')
                    ->setTimezone($employee->timezone ?? config('app.timezone'))
                    ->toDateString();
                $first = $firstRecords[$employee->id] ?? null;

                $db->table('employees')->where('id', $employee->id)->update([
                    'tracking_starts_on' => $first !== null && substr((string) $first, 0, 10) < $created ? substr((string) $first, 0, 10) : $created,
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table) {
            $table->dropColumn('tracking_starts_on');
        });
    }
};
