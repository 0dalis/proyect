<?php

namespace App\Http\Controllers;

use App\Models\Holiday;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Días festivos: no cuentan como falta y, si se trabajan, se pagan doble adicional.
 */
class holidayController extends Controller{
    use functions;

    public function index(Request $request): JsonResponse{
        $year = $request->integer('year', (int) now()->year);

        return response()->json(
            Holiday::query()->whereYear('date', $year)->orderBy('date')->get()
        );
    }

    public function store(Request $request): JsonResponse{
        $data = $request->validate([
            'date' => ['required', 'date', $this->tenantUnique('holidays', 'date')],
            'name' => ['required', 'string', 'max:120'],
        ], [
            'date.unique' => 'Ya hay un festivo registrado ese día.',
        ]);

        $holiday = Holiday::query()->create([...$data, 'is_official' => false]);

        return response()->json($holiday, 201);
    }

    /**
     * Agrega los días de descanso obligatorio del art. 74 de la LFT del año
     * (los que falten). No incluye jornadas electorales.
     */
    public function loadOfficial(Request $request): JsonResponse{
        $year = (int) $request->validate(['year' => ['required', 'integer', 'between:2020,2100']])['year'];

        $nthMonday = function (int $month, int $nth) use ($year): string {
            $date = Carbon::create($year, $month, 1);
            while (! $date->isMonday()) {
                $date->addDay();
            }

            return $date->addWeeks($nth - 1)->toDateString();
        };

        $official = [
            Carbon::create($year, 1, 1)->toDateString() => 'Año Nuevo',
            $nthMonday(2, 1) => 'Día de la Constitución',
            $nthMonday(3, 3) => 'Natalicio de Benito Juárez',
            Carbon::create($year, 5, 1)->toDateString() => 'Día del Trabajo',
            Carbon::create($year, 9, 16)->toDateString() => 'Día de la Independencia',
            $nthMonday(11, 3) => 'Día de la Revolución',
            Carbon::create($year, 12, 25)->toDateString() => 'Navidad',
        ];
        // Transmisión del Poder Ejecutivo Federal: 1 de octubre cada seis años (2024, 2030...)
        if ($year >= 2024 && ($year - 2024) % 6 === 0) {
            $official[Carbon::create($year, 10, 1)->toDateString()] = 'Transmisión del Poder Ejecutivo Federal';
        }
        ksort($official);

        $existing = Holiday::query()->whereYear('date', $year)->pluck('date')->map->toDateString()->all();
        $added = 0;

        foreach ($official as $date => $name) {
            if (! in_array($date, $existing, true)) {
                Holiday::query()->create(['date' => $date, 'name' => $name, 'is_official' => true]);
                $added++;
            }
        }

        if ($added) {
            $this->logActivity('created', description: "Cargó {$added} días festivos oficiales de {$year}");
        }

        return response()->json([
            'added' => $added,
            'holidays' => Holiday::query()->whereYear('date', $year)->orderBy('date')->get(),
        ]);
    }

    public function destroy(Holiday $holiday): JsonResponse{
        $holiday->delete();

        return response()->json(null, 204);
    }
}
