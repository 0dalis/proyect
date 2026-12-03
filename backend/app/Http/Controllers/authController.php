<?php

namespace App\Http\Controllers;

use App\Enums\CompanyStatus;
use App\Http\Resources\CurrentUserResource;
use App\Models\Company;
use App\Models\Plan;
use App\Models\User;
use App\Rules\Recaptcha;
use App\Traits\functions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\PersonalAccessToken;

class authController extends Controller{
    private const REGISTER_MESSAGE = 'Te enviamos un correo para confirmar tu cuenta. Podrás entrar cuando lo confirmes.';

    use functions;

    // Alta desde la landing: la empresa queda pendiente hasta que se verifique el correo del dueño
    public function register(Request $request){
        // Honeypot: "website" va oculto en el formulario; solo un bot lo llena. Se le responde
        // igual que a un registro real para no darle pistas, sin crear nada.
        if ($request->filled('website')) {
            Log::warning('Registro descartado por honeypot', ['ip' => $request->ip()]);

            return response()->json(['message' => self::REGISTER_MESSAGE], 201);
        }

        $data = $request->validate([
            'company_name' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
            'accept_terms' => ['accepted'],
            'recaptcha_token' => [new Recaptcha('register')],
        ]);

        $plan = Plan::free();
        $base = Str::slug($data['company_name']) ?: 'empresa';
        $slug = $base;
        for ($i = 2; Company::query()->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        DB::connection('central')->beginTransaction();
        try {
            $company = Company::query()->create([
                'name' => $data['company_name'],
                'slug' => $slug,
                'plan_id' => $plan->id,
                'status' => CompanyStatus::Pending,
            ]);
            $owner = User::query()->create([
                'company_id' => $company->id,
                'name' => $data['name'],
                'email' => $data['email'],
                'password' => $data['password'],
                'is_owner' => true,
            ]);
            DB::connection('central')->commit();
        } catch (\Throwable $th) {
            DB::connection('central')->rollBack();
            throw $th;
        }

        $owner->sendEmailVerificationNotification();

        User::query()->where('email', $data['email'])->update([
            'terms_accepted_at' => now(),
            'terms_version' => config('legal.version'),
        ]);

        return response()->json(['message' => self::REGISTER_MESSAGE], 201);
    }

    public function resendVerification(Request $request){
        $request->validate(['email' => ['required', 'email']]);

        $user = User::query()->where('email', $request->string('email'))->first();
        if ($user && ! $user->hasVerifiedEmail()) {
            $user->sendEmailVerificationNotification();
        }

        // Misma respuesta exista o no el correo, para no revelar cuentas
        return response()->json(['message' => 'Si el correo está pendiente de confirmar, te enviamos un nuevo enlace.']);
    }

    // Login del panel web (sesión del navegador); la app entra por mobile\authController
    public function login(Request $request){
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
            'client' => ['required', 'in:web'],
            'recaptcha_token' => [new Recaptcha('login')],
        ]);

        $user = User::query()->where('email', $data['email'])->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['email' => 'Correo o contraseña incorrectos.']);
        }

        return $this->startWebSession($request, $user);
    }

    /**
     * "Continuar con Google": solo para cuentas que ya existen (no registra empresas).
     * El token lo firma Google en el navegador; se comprueba que sea para nuestra app y
     * que Google haya verificado el correo, y luego se aplican las mismas reglas del login.
     */
    public function loginWithGoogle(Request $request){
        $data = $request->validate(['credential' => ['required', 'string', 'max:4096']]);

        $clientId = config('services.google.client_id');
        abort_unless($clientId, 404);

        $claims = Http::timeout(8)->get('https://oauth2.googleapis.com/tokeninfo', ['id_token' => $data['credential']]);
        $valid = $claims->ok()
            && $claims->json('aud') === $clientId
            && in_array($claims->json('iss'), ['accounts.google.com', 'https://accounts.google.com'], true)
            && in_array($claims->json('email_verified'), [true, 'true'], true)
            && (int) $claims->json('exp') > now()->timestamp;
        if (! $valid) {
            throw ValidationException::withMessages(['credential' => 'Google no pudo confirmar tu cuenta. Inténtalo de nuevo.']);
        }

        $user = User::query()->where('email', strtolower((string) $claims->json('email')))->first();
        if (! $user) {
            throw ValidationException::withMessages([
                'credential' => 'No hay una cuenta de AsistControl con ese correo de Google. Entra con tu correo y contraseña o pide acceso a tu empresa.',
            ]);
        }

        return $this->startWebSession($request, $user);
    }

    /** Lo que comparten el login con contraseña y el de Google una vez identificada la persona. */
    private function startWebSession(Request $request, User $user){
        if ($denied = $this->checkLoginAccess($user)) {
            return $denied;
        }

        // Solo el panel (origen permitido) tiene sesión; así no se emite un token reutilizable fuera del navegador
        if (! $request->hasSession()) {
            return response()->json([
                'message' => 'El inicio de sesión web solo está disponible desde el panel.',
                'code' => 'web_session_required',
            ], 403);
        }

        Auth::guard('web')->login($user);
        $request->session()->regenerate();
        $user->forceFill(['last_login_at' => now()])->save();

        // Mientras elige plan la empresa aún no tiene base de datos ni bitácora
        if ($user->company->status !== CompanyStatus::Onboarding) {
            $this->logActivity('login', description: 'Inició sesión en el panel web', actor: $user);
        }

        return response()->json(['user' => new CurrentUserResource($user)]);
    }

    public function logout(Request $request){
        $this->logActivity('logout', description: 'Cerró sesión');
        $token = $request->user()->currentAccessToken();

        if ($token instanceof PersonalAccessToken) {
            $token->delete();
        } else {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return response()->json(['message' => 'Sesión cerrada.']);
    }

    public function me(Request $request){
        return new CurrentUserResource($request->user());
    }
}
