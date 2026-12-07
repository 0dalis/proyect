<?php

namespace App\Http\Controllers\mobile;

use App\Enums\AttendanceChannel;
use App\Http\Controllers\Controller;
use App\Jobs\RegisterDeferredPunch;
use App\Models\AttendanceRecord;
use App\Models\Device;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Checada desde la app y su foto opcional.
 */
class attendanceController extends Controller{
    use functions;

    /**
     * Checada desde la app del empleado.
     *
     * biometric: el celular firma "{employee_id}|{device_identifier}|{signed_at}"
     * con una llave que solo se desbloquea con huella / Face ID / PIN del celular.
     * pin: PIN del sistema escrito en el teclado numérico de la app.
     */
    public function punch(Request $request): JsonResponse{
        $data = $request->validate([
            'method' => ['required', 'in:biometric,pin'],
            'device_identifier' => ['required', 'string', 'max:190'],
            'pin' => ['required_if:method,pin', 'nullable', 'digits:6'],
            'signed_at' => ['required_if:method,biometric', 'nullable', 'integer'],
            'signature' => ['required_if:method,biometric', 'nullable', 'string'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
            // Lo genera la app; liga la foto opcional con esta checada
            'client_uuid' => ['nullable', 'uuid'],
        ]);

        $employee = $request->user()->employee();

        if (! $employee) {
            throw ValidationException::withMessages(['attendance' => 'Tu usuario no está ligado a un empleado.']);
        }

        $device = Device::query()
            ->where('employee_id', $employee->id)
            ->where('device_identifier', $data['device_identifier'])
            ->first();

        if (! $device || ! $device->isUsable()) {
            throw ValidationException::withMessages([
                'attendance' => $device ? 'Este celular está pendiente de autorización.' : 'Registra este celular antes de checar.',
            ]);
        }

        if ($data['method'] === 'biometric') {
            $signedAt = Carbon::createFromTimestamp($data['signed_at']);
            $payload = "{$employee->id}|{$device->device_identifier}|{$data['signed_at']}";

            if (abs(now()->diffInSeconds($signedAt)) > 120 || ! $device->verifySignature($payload, $data['signature'])) {
                throw ValidationException::withMessages(['attendance' => 'No se pudo verificar la identidad del dispositivo.']);
            }
        } elseif (! $employee->checkPin($data['pin'])) {
            throw ValidationException::withMessages(['pin' => 'PIN incorrecto.']);
        }

        $response = $this->registerOrDefer(
            $employee,
            $data['method'] === 'biometric' ? AttendanceChannel::AppBiometric : AttendanceChannel::AppPin,
            [
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'accuracy' => $data['accuracy'] ?? null,
                'device_id' => $device->id,
                'client_uuid' => $data['client_uuid'] ?? null,
            ],
        );

        // En cola no se escribe nada más (puede ser la copia a la base dedicada)
        if ($response->getStatusCode() !== 202) {
            $device->forceFill(['last_used_at' => now()])->save();
        }

        return $response;
    }

    /**
     * Foto opcional que complementa la checada de la app. Se liga por el
     * client_uuid; si la checada sigue en cola, la foto espera en caché y
     * RegisterDeferredPunch la pega al registrarla.
     */
    public function photo(Request $request): JsonResponse{
        $data = $request->validate([
            'client_uuid' => ['required', 'uuid'],
            'photo' => ['required', 'image', 'mimes:jpeg,png,webp', 'max:2048'],
        ]);

        $employee = $request->user()->employee();
        abort_unless($employee, 404);

        $company = app(TenantManager::class)->currentOrFail();
        if ($company->punchPhotoDays() === 0) {
            throw ValidationException::withMessages(['photo' => 'Tu plan no incluye fotos al checar.']);
        }

        $record = AttendanceRecord::query()->where('client_uuid', $data['client_uuid'])->first();

        if ($record && ($record->employee_id !== $employee->id || $record->photo_path || $record->created_at->lt(now()->subMinutes(10)))) {
            throw ValidationException::withMessages(['photo' => 'Ya no se puede agregar una foto a esta checada.']);
        }

        $path = $request->file('photo')->storeAs(
            sprintf('attendance/%d/%s', $company->id, now()->format('Y/m/d')),
            Str::uuid().'.'.$request->file('photo')->extension(),
            'local',
        );

        if ($record) {
            $record->forceFill(['photo_path' => $path])->save();
        } else {
            Cache::put(RegisterDeferredPunch::photoKey($company->id, $data['client_uuid']), [
                'employee_id' => $employee->id,
                'path' => $path,
            ], now()->addHours(2));
        }

        return response()->json(['message' => 'Foto agregada a tu registro.'], 201);
    }
}
