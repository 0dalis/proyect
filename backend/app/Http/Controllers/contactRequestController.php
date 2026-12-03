<?php

namespace App\Http\Controllers;

use App\Mail\notificacion\mailNuevoContacto;
use App\Models\ContactRequest;
use App\Rules\Recaptcha;
use App\Traits\functions;
use Illuminate\Http\Request;

// Formulario "¿Tienes dudas?" de la landing; `website` es un campo trampa que una persona nunca llena
class contactRequestController extends Controller{
    use functions;

    public const THANKS = 'Gracias por escribirnos. Te contactamos en menos de 24 horas hábiles.';

    public function store(Request $request){
        // Trampa para bots: se responde igual para no darles pistas
        if ($request->filled('website')) {
            return response()->json(['message' => self::THANKS], 201);
        }

        $data = $request->validate([
            'source' => ['nullable', 'in:'.implode(',', array_keys(ContactRequest::SOURCES))],
            'name' => ['required', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[0-9+()\s.-]{8,}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'company' => ['nullable', 'string', 'max:160'],
            'employees' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'offices' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'message' => ['nullable', 'string', 'max:2000'],
            'recaptcha_token' => [new Recaptcha('contact')],
        ], [
            'phone.regex' => 'Escribe un teléfono válido (al menos 8 dígitos).',
        ]);

        unset($data['recaptcha_token']);
        $data['source'] ??= 'asistcontrol';
        $contact = ContactRequest::query()->create([...$data, 'ip' => $request->ip()]);

        $mail = new mailNuevoContacto((object) ['contact' => $contact]);
        if ($contact->email) {
            $mail->replyTo($contact->email, $contact->name);
        }
        $this->mailQuietly(config('legal.support_email'), $mail);

        return response()->json(['message' => self::THANKS], 201);
    }
}
