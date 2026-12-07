@php($url = rtrim(config('app.frontend_url'), '/').'/panel/suscripcion')
<x-mail::message badge="SUSCRIPCIÓN">
# Hola, {{ $object->user->name }}

@if ($object->canceled ?? false)
Terminó el periodo de tu plan {{ $object->previousPlan }}, que cancelaste, así que {{ $object->company->name }} pasó al plan Free. No se hizo ningún cobro.
@else
No pudimos cobrar el plan {{ $object->previousPlan }} en los últimos 3 días, así que {{ $object->company->name }} pasó al plan Free.
@endif

Tus datos siguen disponibles, pero solo puedes usar a tus primeros {{ $object->company->employeeLimit() }} empleados. Los demás aparecen en las listas, bloqueados: no pueden checar ni entrar, y no se pueden modificar.

La pre-nómina y los bonos no están incluidos en Free.

<x-mail::button :url="$url" color="primary">
Elegir un plan
</x-mail::button>

En cuanto pagues un plan, todos tus empleados se desbloquean.

Saludos,<br>
El equipo de {{ config('legal.product') }}

<x-slot:subcopy>
Si el botón "Elegir un plan" no funciona, copia y pega este enlace en tu navegador:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
