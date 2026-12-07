<x-mail::message badge="SUSCRIPCIÓN">
# Hola, {{ $object->user->name }}

@if ($object->plan->isFree())
Tu empresa ya usa AsistControl con el plan Free, sin costo.

Incluye hasta {{ $object->plan->included_employees }} empleados. No incluye pre-nómina ni bonos.

Puedes mejorar tu plan cuando quieras desde Suscripción.

@else
@if ($object->trialEndsAt)
Comenzó tu periodo de prueba del plan {{ $object->plan->name }}. Termina el {{ $object->trialEndsAt->translatedFormat('j \d\e F \d\e Y') }}.

Un día antes, el {{ $object->chargeOn->translatedFormat('j \d\e F') }}, se cobrará tu suscripción: {{ $amount }}.

@else
Tu plan {{ $object->plan->name }} está activo: {{ $amount }}.

@endif
@if ($object->dedicatedDatabaseOn ?? null)
Terminamos de preparar tu cuenta para el nuevo plan el {{ $object->dedicatedDatabaseOn->translatedFormat('l j \d\e F \a \l\a\s g:i a') }} (hora del centro de México). Durante unos minutos las checadas se guardan y se registran al terminar; no tienes que hacer nada.

@endif
Puedes cancelar cuando quieras desde Suscripción.

@endif
Saludos,<br>
El equipo de {{ config('legal.product') }}
</x-mail::message>
