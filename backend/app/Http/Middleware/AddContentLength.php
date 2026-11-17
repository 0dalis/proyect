<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Solo en local: `artisan serve` no manda Content-Length y el túnel de VS Code
 * (pruebas de la app en un celular) deja la respuesta abierta hasta el timeout.
 */
class AddContentLength
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $content = $response->getContent();

        // Streams y archivos devuelven false: esos no se tocan
        if (app()->isLocal() && is_string($content) && ! $response->headers->has('Content-Length')) {
            $response->headers->set('Content-Length', (string) strlen($content));
        }

        return $response;
    }
}
