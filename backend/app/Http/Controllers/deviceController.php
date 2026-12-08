<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Device;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Celulares de los empleados vistos desde el panel. El registro del celular
 * es del login de la app (openAppSession).
 */
class deviceController extends Controller{
    use functions;

    public function index(Request $request): JsonResponse{
        $user = $request->user();

        $devices = Device::query()
            ->with('employee:id,first_name,last_name')
            ->when(
                ! $user->can(Permission::UsersManage->value),
                fn ($query) => $query->where('employee_id', $user->employee_id ?? 0),
                fn ($query) => $query->when($request->integer('employee_id'), fn ($q, $id) => $q->where('employee_id', $id)),
            )
            ->latest()
            ->get();

        // Sesión abierta de verdad: con token y sin vencer por inactividad (app_idle_days)
        $tokens = PersonalAccessToken::query()->whereKey($devices->pluck('token_id')->filter())->get()->keyBy('id');
        $devices->each(function (Device $device) use ($tokens) {
            $token = $device->revoked_at ? null : $tokens->get($device->token_id);
            $device->setAttribute('has_session', $token !== null && ! $this->appSessionIsIdle($token));
        });

        return response()->json($devices);
    }

    /**
     * Desbloquea un celular: podrá volver a iniciar sesión (no abre sesión por sí solo).
     * El límite de 2 celulares con sesión lo aplica el login de la app.
     */
    public function approve(Device $device): JsonResponse{
        $device->forceFill(['approved_at' => now(), 'revoked_at' => null])->save();
        $this->logActivity('access_changed', $device, 'Desbloqueó el celular '.$this->activityLabel($device));

        return response()->json($device);
    }

    /**
     * Bloquea el celular y cierra su sesión en la app al momento.
     */
    public function revoke(Device $device): JsonResponse{
        if ($device->token_id) {
            PersonalAccessToken::query()->whereKey($device->token_id)->delete();
        }

        $device->forceFill(['revoked_at' => now(), 'token_id' => null])->save();
        $this->logActivity('access_changed', $device, 'Bloqueó el celular '.$this->activityLabel($device));

        return response()->json($device);
    }
}
