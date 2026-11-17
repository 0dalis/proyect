<?php

namespace App\Http\Controllers\mobile;

use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * El celular del empleado: su llave pública y su token de notificaciones.
 * Listar, aprobar y revocar celulares es del panel (deviceController).
 */
class deviceController extends Controller{

    /**
     * El celular registra su llave pública. El primer celular del empleado se
     * autoriza solo; un cambio de celular requiere que un admin lo apruebe.
     */
    public function store(Request $request): JsonResponse{
        $employee = $request->user()->employee();

        if (! $employee) {
            throw ValidationException::withMessages(['device' => 'Tu usuario no está ligado a un empleado.']);
        }

        $data = $request->validate([
            'device_identifier' => ['required', 'string', 'max:190'],
            'name' => ['nullable', 'string', 'max:120'],
            'platform' => ['nullable', 'in:android,ios'],
            'public_key' => ['required', 'string', 'starts_with:-----BEGIN PUBLIC KEY-----'],
            'push_token' => ['nullable', 'string', 'max:500'],
        ]);

        if (openssl_pkey_get_public($data['public_key']) === false) {
            throw ValidationException::withMessages(['public_key' => 'La llave pública no es válida.']);
        }

        $hasApprovedDevice = $employee->devices()->whereNotNull('approved_at')->whereNull('revoked_at')->exists();

        $device = $employee->devices()->updateOrCreate(
            ['device_identifier' => $data['device_identifier']],
            $data,
        );

        if (! $device->approved_at && ! $hasApprovedDevice) {
            $device->forceFill(['approved_at' => now(), 'revoked_at' => null])->save();
        }

        return response()->json([
            'id' => $device->id,
            'approved' => $device->isUsable(),
            'message' => $device->isUsable()
                ? 'Celular registrado. Ya puedes checar.'
                : 'Celular registrado. Un administrador debe autorizarlo porque ya tienes otro celular.',
        ], 201);
    }

    /**
     * La app avisa cuando Firebase le renueva el token de notificaciones.
     */
    public function updatePushToken(Request $request): JsonResponse{
        $data = $request->validate(['push_token' => ['required', 'string', 'max:500']]);

        Device::query()
            ->where('token_id', $request->user()->currentAccessToken()?->getKey())
            ->update(['push_token' => $data['push_token']]);

        return response()->json(['message' => 'Listo.']);
    }
}
