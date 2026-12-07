<x-mail::message badge="TU CUENTA">
# Hola, {{ $object->deletion->owner_name ?? '' }}

@if ($object->resent ?? false)
Te enviamos un nuevo enlace para descargar los datos de {{ $object->deletion->company_name }}.

@else
Recibimos tu solicitud para eliminar los datos de {{ $object->deletion->company_name }}.

Desde este momento nadie de tu empresa puede entrar: ni el dueño, ni administradores, ni empleados, ni kioskos.

Cancelamos tu suscripción; no se harán más cargos.

@endif
El {{ $purgeOn }} eliminaremos de forma definitiva toda la información de tu empresa y de tus empleados.

Descarga una copia de tus datos (empleados, histórico de asistencia, solicitudes, áreas, oficinas y turnos):

<x-mail::button :url="$url" color="primary">
Descargar mis datos
</x-mail::button>

El enlace funciona durante {{ $hours }} horas. Si vence, escribe a {{ $support }} para que te enviemos otro, antes del {{ $purgeOn }}.

Después de esa fecha no será posible recuperar la información.

Si no pediste esto o necesitas alguna aclaración, escríbenos a {{ $support }}.

Saludos,<br>
El equipo de {{ config('legal.product') }}

<x-slot:subcopy>
Si el botón "Descargar mis datos" no funciona, copia y pega este enlace en tu navegador:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
