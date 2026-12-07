@php($url = rtrim(config('app.frontend_url'), '/').'/panel/suscripcion')
<x-mail::message badge="PAGO">
# Hola, {{ $object->user->name }}

No pudimos cobrar la suscripción del plan {{ $object->company->plan->name }} de {{ $object->company->name }}.

Revisa que tu tarjeta esté vigente y tenga fondos, o registra otra desde Suscripción.

<x-mail::button :url="$url" color="primary">
Revisar mi método de pago
</x-mail::button>

Si el pago no se completa antes del {{ $deadline }}, tu empresa pasará al plan Free y quedará limitada a sus condiciones.

Saludos,<br>
El equipo de {{ config('legal.product') }}

<x-slot:subcopy>
Si el botón "Revisar mi método de pago" no funciona, copia y pega este enlace en tu navegador:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
