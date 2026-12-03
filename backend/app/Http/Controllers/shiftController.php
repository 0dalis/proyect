<?php

namespace App\Http\Controllers;

use App\Models\Employee;
use App\Models\Office;
use App\Models\Shift;
use App\Traits\functions;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class shiftController extends Controller{
    use functions;

    public function index(Request $request){
        return response()->json(
            Shift::query()
                ->when($request->integer('office_id'), fn ($query, $officeId) => $query->where('office_id', $officeId))
                ->with('office:id,name')
                ->withCount('employees')
                ->get()
        );
    }

    public function store(Request $request){
        return response()->json(Shift::query()->create($this->validated($request)), 201);
    }

    public function update(Request $request, Shift $shift){
        $shift->update($this->validated($request, $shift));

        return response()->json($shift);
    }

    public function destroy(Shift $shift){
        if (Shift::query()->where('office_id', $shift->office_id)->count() === 1) {
            throw ValidationException::withMessages(['shift' => 'Cada oficina debe tener al menos un turno.']);
        }

        if (Employee::query()->where('shift_id', $shift->id)->exists()) {
            throw ValidationException::withMessages(['shift' => 'Reasigna a los empleados de este turno antes de eliminarlo.']);
        }

        $shift->delete();

        return response()->json(status: 204);
    }

    private function validated(Request $request, ?Shift $shift = null): array{
        $required = $shift ? 'sometimes' : 'required';

        $data = $request->validate([
            'office_id' => [$required, $this->tenantExists('offices')],
            'name' => [$required, 'string', 'max:120'],
            'starts_at' => [$required, 'date_format:H:i'],
            'ends_at' => [$required, 'date_format:H:i', 'different:starts_at'],
            // Comida o descanso sin goce; se descuenta de las horas trabajadas
            'break_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            'weekdays' => [$required, 'array', 'min:1'],
            'weekdays.*' => ['integer', 'between:1,7', 'distinct'],
            // Horario especial de algunos días: {"5": {"starts_at": "09:00", "ends_at": "17:00", "break_minutes": 60}}
            'day_schedules' => ['sometimes', 'nullable', 'array'],
            'day_schedules.*.starts_at' => ['required', 'date_format:H:i'],
            'day_schedules.*.ends_at' => ['required', 'date_format:H:i', 'different:day_schedules.*.starts_at'],
            'day_schedules.*.break_minutes' => ['nullable', 'integer', 'min:0', 'max:240'],
            // Deslizadores del panel: de 1 a 60 minutos (los turnos ya guardados no se tocan).
            // La falta siempre va al menos 1 min después de la tolerancia, para que exista el
            // retardo: tolerancia de 1 a 59 y falta de 2 a 60.
            'tolerance_minutes' => [$required, 'integer', 'min:1', 'max:59'],
            'absence_after_minutes' => [$required, 'integer', 'min:2', 'max:60', 'gt:tolerance_minutes'],
            // Ventana para checar: entrada desde N min antes del inicio, salida hasta N min después del fin
            'early_checkin_minutes' => ['sometimes', 'integer', 'min:0', 'max:240'],
            // Salir hasta N min antes del fin cuenta como a tiempo
            'early_leave_tolerance_minutes' => ['sometimes', 'integer', 'min:5', 'max:20'],
            'late_checkout_minutes' => ['sometimes', 'integer', 'min:30', 'max:480'],
            'requires_geofence' => ['sometimes', 'boolean'],
        ], [
            'tolerance_minutes.min' => 'La tolerancia debe ser de al menos 1 minuto.',
            'tolerance_minutes.max' => 'La tolerancia puede ser de hasta 59 minutos.',
            'absence_after_minutes.min' => 'El límite para falta debe ser de al menos 2 minutos.',
            'absence_after_minutes.max' => 'El límite para falta puede ser de hasta 60 minutos.',
            'absence_after_minutes.gt' => 'El límite para falta debe ser mayor que la tolerancia.',
            'early_checkin_minutes.max' => 'La entrada se puede abrir hasta 4 horas antes.',
            'early_leave_tolerance_minutes.min' => 'La tolerancia de salida debe ser de al menos 5 minutos.',
            'early_leave_tolerance_minutes.max' => 'La tolerancia de salida puede ser de hasta 20 minutos.',
            'late_checkout_minutes.min' => 'La salida debe poder checarse al menos 30 minutos después.',
            'late_checkout_minutes.max' => 'La salida se puede checar hasta 8 horas después.',
        ]);

        // Geocerca sin ubicación dejaría a todo el turno sin poder checar por app.
        // Se revisa al marcarla o al mover el turno de oficina, no en cualquier edición.
        $requires = array_key_exists('requires_geofence', $data)
            ? $data['requires_geofence']
            : ($shift?->requires_geofence && isset($data['office_id']));
        if ($requires) {
            $office = Office::query()->find($data['office_id'] ?? $shift?->office_id);
            if (! $office?->hasLocation()) {
                throw ValidationException::withMessages([
                    'requires_geofence' => 'Primero registra la ubicación de la oficina para validar la geocerca en este turno.',
                ]);
            }
        }

        if (isset($data['weekdays'])) {
            $data['weekdays'] = collect($data['weekdays'])->map(fn ($day) => (int) $day)->sort()->values()->all();
        }

        // Solo días activos del turno; sin horarios especiales se guarda null
        if (array_key_exists('day_schedules', $data)) {
            $weekdays = array_map('intval', $data['weekdays'] ?? $shift?->weekdays ?? []);
            $result = [];

            foreach ($data['day_schedules'] ?? [] as $day => $schedule) {
                if (! in_array((int) $day, $weekdays, true)) {
                    throw ValidationException::withMessages([
                        'day_schedules' => 'El horario especial solo puede ser de un día activo del turno.',
                    ]);
                }

                $result[(string) (int) $day] = [
                    'starts_at' => $schedule['starts_at'],
                    'ends_at' => $schedule['ends_at'],
                    'break_minutes' => isset($schedule['break_minutes']) ? (int) $schedule['break_minutes'] : null,
                ];
            }

            ksort($result);
            $data['day_schedules'] = $result ?: null;
        }

        return $data;
    }
}
