<x-mail::message badge="VERIFICACIÓN">
# ¡Bienvenido a AsistControl!

Este correo será la cuenta maestra (Owner) de tu empresa.

Confirma que es válido para activar tu cuenta.

<x-mail::button :url="$object->url" color="primary">
Confirmar correo
</x-mail::button>

El enlace vence en {{ \App\Mail\auth\mailVerificarCorreo::VALID_HOURS }} horas. Si vence, al abrirlo te enviaremos uno nuevo.

Si no creaste esta cuenta, ignora este mensaje: las cuentas sin confirmar se eliminan a los 30 días.

Saludos,<br>
El equipo de {{ config('legal.product') }}

<x-slot:subcopy>
Si el botón "Confirmar correo" no funciona, copia y pega este enlace en tu navegador:
<span class="break-all">[{{ $object->url }}]({{ $object->url }})</span>
</x-slot:subcopy>
</x-mail::message>
