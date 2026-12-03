<?php

namespace App\Http\Controllers;

use App\Enums\AttendanceChannel;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Kiosk;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * API que usa la pantalla del kiosko (autenticada con X-Kiosk-Token).
 */
class kioskTerminalController extends Controller{
    use functions;

    public function show(Request $request): JsonResponse{
        /** @var Kiosk $kiosk */
        $kiosk = $request->attributes->get('kiosk');

        return response()->json([
            'kiosk' => $kiosk->only(['id', 'name', 'theme']),
            // Coordenadas de la oficina (no de personas): el kiosko muestra su clima
            'office' => $kiosk->office->only(['id', 'name', 'timezone', 'latitude', 'longitude']),
            'company' => app(TenantManager::class)->currentOrFail()->only(['id', 'name']),
        ]);
    }

    /**
     * Checada con el QR de la credencial o con número de empleado + PIN.
     * La foto (opcional) es evidencia contra checar por otra persona.
     */
    public function punch(Request $request): JsonResponse{
        /** @var Kiosk $kiosk */
        $kiosk = $request->attributes->get('kiosk');

        $data = $request->validate([
            'method' => ['required', 'in:qr,pin'],
            'qr' => ['required_if:method,qr', 'nullable', 'string', 'max:100'],
            'employee_number' => ['required_if:method,pin', 'nullable', 'string', 'max:30'],
            'pin' => ['required_if:method,pin', 'nullable', 'digits:6'],
            'photo' => ['nullable', 'string'],
            'confirm_early_leave' => ['sometimes', 'boolean'],
        ]);

        $employee = $this->employee($kiosk, $data);

        // Foto en data URI (jpeg/png/webp, máximo 2 MB); cualquier otra cosa se ignora
        $photoPath = null;
        $dataUri = $data['photo'] ?? null;
        if ($dataUri && preg_match('/^data:image\/(jpeg|png|webp);base64,(.+)$/', $dataUri, $matches)) {
            $binary = base64_decode($matches[2], true);

            if ($binary !== false && strlen($binary) <= 2 * 1024 * 1024) {
                $photoPath = sprintf('attendance/%d/%s/%s.%s', $kiosk->company_id, now()->format('Y/m/d'), Str::uuid(), $matches[1]);
                Storage::disk('local')->put($photoPath, $binary);
            }
        }

        try {
            $response = $this->registerOrDefer(
                $employee,
                $data['method'] === 'qr' ? AttendanceChannel::KioskQr : AttendanceChannel::KioskPin,
                [
                    'kiosk_id' => $kiosk->id,
                    'photo_path' => $photoPath,
                    'confirm_early_leave' => $request->boolean('confirm_early_leave'),
                ],
            );
        } catch (ValidationException $e) {
            // Checada no registrada (o pendiente de confirmar): su foto no se queda
            if ($photoPath) {
                Storage::disk('local')->delete($photoPath);
            }
            throw $e;
        }

        // Su foto en la pantalla de resultado, para que se vea quién checó
        $body = $response->getData(true);
        if (isset($body['employee'])) {
            $body['employee']['photo'] = $this->photoDataUri($employee->photo_path);
            $response->setData($body);
        }

        return $response;
    }

    /**
     * Foto del empleado como data URI: el kiosko se autentica con un header y un <img> no puede mandarlo.
     * Solo si pesa poco (la respuesta de la checada debe ser rápida); si no, la pantalla muestra iniciales.
     */
    private function photoDataUri(?string $path): ?string{
        $disk = Storage::disk('local');
        if (! $this->imageIsSafe($path) || ! $disk->exists($path) || $disk->size($path) > 400 * 1024) {
            return null;
        }

        $mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][strtolower(pathinfo($path, PATHINFO_EXTENSION))] ?? null;

        return $mime ? 'data:'.$mime.';base64,'.base64_encode($disk->get($path)) : null;
    }

    /**
     * "Consultar mi asistencia": para quien no tiene la app (o se quedó sin
     * batería). Con su credencial o número + PIN ve sus últimos 14 días.
     */
    public function myAttendance(Request $request): JsonResponse{
        /** @var Kiosk $kiosk */
        $kiosk = $request->attributes->get('kiosk');

        $data = $request->validate([
            'method' => ['required', 'in:qr,pin'],
            'qr' => ['required_if:method,qr', 'nullable', 'string', 'max:100'],
            'employee_number' => ['required_if:method,pin', 'nullable', 'string', 'max:30'],
            'pin' => ['required_if:method,pin', 'nullable', 'digits:6'],
        ]);

        $employee = $this->employee($kiosk, $data);

        $timezone = $kiosk->office->timezone;
        $from = now($timezone)->subDays(13)->toDateString();

        $days = AttendanceRecord::query()
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', '>=', $from)
            ->orderByDesc('work_date')
            ->orderBy('recorded_at')
            ->get()
            ->groupBy(fn (AttendanceRecord $record) => $record->work_date->toDateString())
            ->map(function ($records, string $date) use ($timezone) {
                $in = $records->firstWhere('type.value', 'check_in');
                $out = $records->firstWhere('type.value', 'check_out');

                return [
                    'date' => $date,
                    'check_in' => $in?->recorded_at->copy()->timezone($timezone)->format('H:i'),
                    'check_out' => $out?->recorded_at->copy()->timezone($timezone)->format('H:i'),
                    'status' => $in?->status->value,
                    'status_label' => $in?->status->label(),
                    'minutes_late' => $in?->minutes_late ?? 0,
                    'is_justified' => (bool) $in?->is_justified,
                ];
            })
            ->values();

        return response()->json([
            'employee' => ['name' => $employee->fullName(), 'employee_code' => $employee->employee_code],
            'from' => $from,
            'days' => $days,
            'late_count' => $days->where('status', 'late')->where('is_justified', false)->count(),
        ]);
    }

    public function news(): JsonResponse{
        return response()->json(announcementController::newsQuery()->limit(10)->get());
    }

    private function employee(Kiosk $kiosk, array $data): Employee{
        return $data['method'] === 'qr'
            ? $this->findEmployeeByQr($data['qr'])
            : $this->findEmployeeByPin($data['employee_number'], $data['pin'], "kiosk-pin:{$kiosk->company_id}:{$kiosk->id}:{$data['employee_number']}");
    }
}
