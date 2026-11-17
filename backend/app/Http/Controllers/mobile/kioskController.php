<?php

namespace App\Http\Controllers\mobile;

use App\Enums\AttendanceChannel;
use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Tenancy\TenantManager;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Modo kiosko de la app (permiso kiosk.operate): el celular del admin checa
 * a otros empleados con el QR de su credencial o número + PIN. Igual que el
 * kiosko físico no valida geocerca; la ubicación queda como evidencia.
 */
class kioskController extends Controller{
    use functions;

    public function punch(Request $request): JsonResponse{
        $data = $request->validate([
            'method' => ['required', 'in:qr,pin'],
            'qr' => ['required_if:method,qr', 'nullable', 'string', 'max:100'],
            'employee_number' => ['required_if:method,pin', 'nullable', 'string', 'max:30'],
            'pin' => ['required_if:method,pin', 'nullable', 'digits:6'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0'],
        ]);

        // Celular del admin que operó el kiosko (InitializeTenancy ya validó que es suyo)
        $device = Device::query()->where('token_id', $request->user()->currentAccessToken()->getKey())->firstOrFail();

        $employee = $data['method'] === 'qr'
            ? $this->findEmployeeByQr($data['qr'])
            : $this->findEmployeeByPin($data['employee_number'], $data['pin'], sprintf(
                'app-kiosk-pin:%d:%d:%s', app(TenantManager::class)->currentOrFail()->id, $device->id, $data['employee_number'],
            ));

        return $this->registerOrDefer(
            $employee,
            $data['method'] === 'qr' ? AttendanceChannel::AppKioskQr : AttendanceChannel::AppKioskPin,
            [
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'accuracy' => $data['accuracy'] ?? null,
                'device_id' => $device->id,
            ],
        );
    }
}
