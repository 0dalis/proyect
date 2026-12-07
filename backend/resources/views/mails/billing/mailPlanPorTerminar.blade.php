@php($url = rtrim(config('app.frontend_url'), '/').'/panel/suscripcion')
@php($endsOn = $object->company->plan_ends_at->copy()->timezone($object->company->timezone)->translatedFormat('j \d\e F'))
<x-mail::message badge="SUSCRIPCIÓN">
# Hola, {{ $object->user->name }}

Te recordamos que el plan {{ $object->company->plan->name }} de {{ $object->company->name }} termina el **{{ $endsOn }}**, porque cancelaste su renovación.

Ese día tu empresa pasa al plan Free: solo podrás usar a tus primeros {{ \App\Models\Plan::free()->included_employees }} empleados (los demás quedan bloqueados) y se apagan la pre-nómina y los bonos.

Si quieres conservar tu plan, reactívalo antes de esa fecha:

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
