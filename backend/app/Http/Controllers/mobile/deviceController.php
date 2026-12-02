<?php

namespace App\Http\Controllers\mobile;

use App\Http\Controllers\Controller;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * El token de notificaciones del celular. El celular se registra al iniciar sesión
 * (openAppSession: máximo 2, el tercero cierra el más antiguo); bloquearlo es del panel.
 */
class deviceController extends Controller{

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
