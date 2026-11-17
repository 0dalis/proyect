<?php

namespace App\Http\Controllers;

use App\Enums\Permission;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Celulares de los empleados vistos desde el panel. El registro del celular
 * es de la app (mobile\deviceController).
 */
class deviceController extends Controller{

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

        return response()->json($devices);
    }

    /**
     * Vuelve a permitir un celular revocado. El límite de 2 sesiones por
     * usuario lo aplica el login de la app.
     */
    public function approve(Device $device): JsonResponse{
        $device->forceFill(['approved_at' => now(), 'revoked_at' => null])->save();

        return response()->json($device);
    }

    /**
     * Desactiva el celular y cierra su sesión en la app al momento.
     */
    public function revoke(Device $device): JsonResponse{
        if ($device->token_id) {
            PersonalAccessToken::query()->whereKey($device->token_id)->delete();
        }

        $device->forceFill(['revoked_at' => now(), 'token_id' => null])->save();

        return response()->json($device);
    }
}
