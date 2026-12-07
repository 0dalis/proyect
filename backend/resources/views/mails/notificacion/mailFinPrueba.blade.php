@php($url = rtrim(config('app.frontend_url'), '/').'/panel/suscripcion')
<x-mail::message badge="PRUEBA GRATUITA">
# Hola, {{ $object->user->name }}

@if ($object->daysLeft > 0)
La prueba del plan {{ $object->company->plan->name }} de {{ $object->company->name }} está por terminar.

El **{{ $date }}** haremos el primer cobro de tu suscripción: **{{ $amount }}**, con la tarjeta que registraste.

@else
Hoy terminó la prueba del plan {{ $object->company->plan->name }} de {{ $object->company->name }}.

Estamos cobrando tu suscripción: **{{ $amount }}**. Te llegará el comprobante de Stripe.

@endif
<x-mail::button :url="$url" color="primary">
Ver mi suscripción
</x-mail::button>

Si quieres cambiar de plan o cancelar, hazlo desde Suscripción antes de la fecha del cobro.

Saludos,<br>
El equipo de {{ config('legal.product') }}

<x-slot:subcopy>
Si el botón "Ver mi suscripción" no funciona, copia y pega este enlace en tu navegador:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
