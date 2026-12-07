<x-mail::message badge="AVISO">
# Hola, {{ $object->user->name }}

**{{ $object->title }}**

{{ $object->body }}

<x-mail::button :url="$object->url" color="primary">
{{ $object->button }}
</x-mail::button>

Saludos,<br>
El equipo de {{ config('legal.product') }}

<x-slot:subcopy>
También lo verás en la campana de notificaciones del panel y en la app.
</x-slot:subcopy>
</x-mail::message>
