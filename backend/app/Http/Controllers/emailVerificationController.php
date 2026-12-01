<?php

namespace App\Http\Controllers;

use App\Mail\auth\mailBienvenida;
use App\Models\User;
use App\Rules\Recaptcha;
use App\Traits\functions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;

// Enlace del correo de confirmación: GET consulta el estado, POST confirma la cuenta (con reCAPTCHA)
class emailVerificationController extends Controller{
    use functions;

    // Si el enlace venció, se envía otro como máximo cada tantos minutos
    private const RESEND_EVERY_MINUTES = 5;

    public function show(Request $request, int $id, string $hash){
        [$user, $state] = $this->inspect($request, $id, $hash);

        if ($state === 'expired') {
            $this->resend($user);
        }

        return $this->respond($state, $user);
    }

    public function store(Request $request, int $id, string $hash){
        $request->validate(['recaptcha_token' => [new Recaptcha('verify_email')]]);

        [$user, $state] = $this->inspect($request, $id, $hash);

        if ($state === 'expired') {
            $this->resend($user);
        }

        if ($state !== 'pending') {
            return $this->respond($state, $user, $state === 'invalid' ? 403 : 200);
        }

        $user->markEmailAsVerified();

        if ($user->is_owner) {
            $this->prepareOwner($user->company);
            $this->mailQuietly($user->email, new mailBienvenida((object) ['user' => $user, 'company' => $user->company]));
        }

        return $this->respond('verified', $user);
    }

    /** @return array{0: User|null, 1: 'invalid'|'already_verified'|'expired'|'pending'} */
    private function inspect(Request $request, int $id, string $hash): array{
        $user = User::query()->find($id);

        if (! $user || ! hash_equals(sha1($user->getEmailForVerification()), $hash)
            || ! URL::hasCorrectSignature($request, absolute: false)) {
            return [null, 'invalid'];
        }

        if ($user->hasVerifiedEmail()) {
            return [$user, 'already_verified'];
        }

        if (! URL::signatureHasNotExpired($request)) {
            return [$user, 'expired'];
        }

        return [$user, 'pending'];
    }

    private function resend(User $user): void{
        RateLimiter::attempt(
            "verification-resend:{$user->id}",
            1,
            fn () => $user->sendEmailVerificationNotification(),
            self::RESEND_EVERY_MINUTES * 60,
        );
    }

    private function respond(string $state, ?User $user, int $status = 200){
        $messages = [
            'invalid' => 'El enlace no es válido. Revisa que lo copiaste completo o pide uno nuevo.',
            'already_verified' => 'Tu cuenta ya está activa. Inicia sesión.',
            'expired' => 'El enlace venció. Te enviamos uno nuevo: revisa tu correo y usa el enlace más reciente.',
            'pending' => 'Confirma tu cuenta para continuar.',
            'verified' => 'Cuenta confirmada. Ya puedes iniciar sesión.',
        ];

        // d***@empresa.com: confirma a quién llegó sin mostrar el correo completo
        $email = null;
        if ($user && $state !== 'invalid') {
            [$name, $domain] = explode('@', $user->email, 2);
            $email = mb_substr($name, 0, 1).str_repeat('*', max(2, mb_strlen($name) - 1)).'@'.$domain;
        }

        return response()->json([
            'status' => $state,
            'message' => $messages[$state],
            'email' => $email,
        ], $status);
    }
}
