@php($url = rtrim(config('app.frontend_url'), '/').'/panel/suscripcion')
@php($endsOn = $object->company->plan_ends_at->copy()->timezone($object->company->timezone)->translatedFormat('j \d\e F \d\e Y'))
<x-mail::message badge="SUSCRIPCIÓN">
# Hola, {{ $object->user->name }}

Cancelaste la renovación del plan {{ $object->company->plan->name }} de {{ $object->company->name }}. **No se hará ningún cobro más.**

Tu plan sigue activo hasta el **{{ $endsOn }}**. Ese día tu empresa pasa al plan Free: tus datos se conservan, pero solo podrás usar a tus primeros {{ \App\Models\Plan::free()->included_employees }} empleados y se apagan la pre-nómina y los bonos.

¿Cambiaste de opinión? Puedes reactivar la renovación antes de esa fecha.

<x-mail::button :url="$url" color="primary">
Reactivar mi plan
</x-mail::button>

Saludos,<br>
El equipo de {{ config('legal.product') }}

<x-slot:subcopy>
Si el botón "Reactivar mi plan" no funciona, copia y pega este enlace en tu navegador:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
