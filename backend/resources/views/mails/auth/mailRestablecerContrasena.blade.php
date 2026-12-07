<x-mail::message badge="SEGURIDAD">
# Hola

Recibimos una solicitud para restablecer la contraseña de tu cuenta.

<x-mail::button :url="$object->url" color="primary">
Elegir una contraseña nueva
</x-mail::button>

El enlace vence en {{ $minutes }} minutos y solo se puede usar una vez.

Si no lo pediste, ignora este correo: tu contraseña no cambia.

Saludos,<br>
El equipo de {{ config('legal.product') }}

<x-slot:subcopy>
Si el botón "Elegir una contraseña nueva" no funciona, copia y pega este enlace en tu navegador:
<span class="break-all">[{{ $object->url }}]({{ $object->url }})</span>
</x-slot:subcopy>
</x-mail::message>
