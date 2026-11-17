<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Envío de notificaciones push con Firebase Cloud Messaging (API HTTP v1),
 * sin SDK: firma el JWT de la cuenta de servicio con openssl y lo cambia por
 * un token de acceso (se guarda en caché ~50 min).
 *
 * FIREBASE_CREDENTIALS = ruta al JSON de la cuenta de servicio. Sin él no
 * envía nada (la campana de la app sigue funcionando).
 */
class FcmPush
{
    public static function configured(): bool
    {
        return self::credentials() !== null;
    }

    /**
     * @param  list<string>  $tokens
     * @param  array<string, string>  $data  datos extra para la app (p. ej. link)
     */
    public static function send(array $tokens, string $title, string $body, array $data = []): void
    {
        $credentials = self::credentials();
        if ($credentials === null || $tokens === []) {
            return;
        }

        $accessToken = self::accessToken($credentials);
        if ($accessToken === null) {
            return;
        }

        $url = "https://fcm.googleapis.com/v1/projects/{$credentials['project_id']}/messages:send";

        foreach (array_unique($tokens) as $token) {
            $response = Http::withToken($accessToken)->timeout(10)->post($url, [
                'message' => [
                    'token' => $token,
                    'notification' => ['title' => $title, 'body' => $body],
                    'data' => array_map('strval', $data),
                    // Mismo canal de alta prioridad que crea la app (se ve como aviso flotante)
                    'android' => ['priority' => 'high', 'notification' => ['channel_id' => 'asistcontrol_avisos']],
                ],
            ]);

            // Token vencido o de una app desinstalada: no es un error del sistema
            if ($response->failed() && $response->status() !== 404) {
                Log::warning('Push FCM falló', ['status' => $response->status(), 'body' => $response->json('error.message')]);
            }
        }
    }

    /** @return array{project_id: string, client_email: string, private_key: string}|null */
    private static function credentials(): ?array
    {
        $path = config('services.firebase.credentials');
        if (! $path || ! is_file($path)) {
            return null;
        }

        $json = json_decode((string) file_get_contents($path), true);

        return isset($json['project_id'], $json['client_email'], $json['private_key']) ? $json : null;
    }

    private static function accessToken(array $credentials): ?string
    {
        return Cache::remember('fcm:access-token:'.$credentials['client_email'], 3000, function () use ($credentials) {
            $now = time();
            $encode = fn (array $part) => rtrim(strtr(base64_encode(json_encode($part)), '+/', '-_'), '=');
            $unsigned = $encode(['alg' => 'RS256', 'typ' => 'JWT']).'.'.$encode([
                'iss' => $credentials['client_email'],
                'scope' => 'https://www.googleapis.com/auth/firebase.messaging',
                'aud' => 'https://oauth2.googleapis.com/token',
                'iat' => $now,
                'exp' => $now + 3600,
            ]);

            if (! openssl_sign($unsigned, $signature, $credentials['private_key'], OPENSSL_ALGO_SHA256)) {
                Log::warning('Push FCM: no se pudo firmar con la cuenta de servicio');

                return null;
            }

            $response = Http::asForm()->timeout(10)->post('https://oauth2.googleapis.com/token', [
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $unsigned.'.'.rtrim(strtr(base64_encode($signature), '+/', '-_'), '='),
            ]);

            return $response->json('access_token');
        });
    }
}
