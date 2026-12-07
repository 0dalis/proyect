<x-mail::message badge="TU CUENTA">
# Hola

Eliminamos de nuestros servidores toda la información de {{ $object->deletion->company_name }}, de sus usuarios y de sus empleados.

Los respaldos que aún la contengan se eliminarán en su ciclo normal de rotación. Solo conservamos los comprobantes fiscales de tus pagos, como exige la ley.

Nos ayudaría mucho saber cómo fue tu experiencia:

<x-mail::button :url="$url" color="primary">
Valorar AsistControl
</x-mail::button>

Si algún día quieres regresar, tendrás que registrar tu empresa y tus datos de nuevo.

Gracias por usar AsistControl. — {{ config('legal.provider') }}

<x-slot:subcopy>
Si el botón "Valorar AsistControl" no funciona, copia y pega este enlace en tu navegador:
<span class="break-all">[{{ $url }}]({{ $url }})</span>
</x-slot:subcopy>
</x-mail::message>
