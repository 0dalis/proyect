<?php

namespace App\Http\Controllers\mobile;

use App\Enums\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\CurrentUserResource;
use App\Models\Company;
use App\Models\Device;
use App\Models\User;
use App\Traits\functions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sesión de la app: cada sesión es un celular con su token de Sanctum
 * (máximo 2 por usuario). Perfil y primer acceso son comunes con el panel.
 */
class authController extends Controller{
    use functions;

    public function login(Request $request): JsonResponse{
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'company_code' => ['required', 'string', 'max:20'],
            'device_name' => ['nullable', 'string', 'max:120'],
            'device_identifier' => ['required', 'string', 'max:190'],
            'platform' => ['nullable', 'in:android,ios'],
            'public_key' => ['required', 'string', 'starts_with:-----BEGIN PUBLIC KEY-----'],
            'push_token' => ['nullable', 'string', 'max:500'],
            'replace_oldest' => ['nullable', 'boolean'],
        ]);

        $user = User::query()->where('email', $data['email'])->first();

        if (! $user
            || Company::normalizeCode($data['company_code']) !== $user->company->code
            || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Correo, código de empresa o contraseña incorrectos.']);
        }

        if ($denied = $this->checkLoginAccess($user)) {
            return $denied;
        }

        if ($user->company->status === CompanyStatus::Onboarding) {
            return response()->json([
                'message' => 'Termina de configurar tu empresa desde el panel web.',
                'code' => 'onboarding_required',
            ], 403);
        }

        // Antes de cualquier registro: si ya tiene 2 celulares, responde 409 aquí
        $token = $this->openAppSession($user, $data, (bool) ($data['replace_oldest'] ?? false));

        $user->forceFill(['last_login_at' => now()])->save();
        $this->logActivity('login', description: 'Inició sesión en la app', actor: $user);

        return response()->json(['user' => new CurrentUserResource($user), 'token' => $token]);
    }

    /**
     * Cierra la sesión de este celular y libera su lugar (máximo 2 por usuario).
     */
    public function logout(Request $request): JsonResponse{
        $this->logActivity('logout', description: 'Cerró sesión');
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $device = Device::query()->where('token_id', $token->getKey())->first();
            $device ? $this->closeAppSession($device) : $token->delete();
        }

        return response()->json(['message' => 'Sesión cerrada.']);
    }
}
