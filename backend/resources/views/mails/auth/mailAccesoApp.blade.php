<x-mail::message badge="ACCESO">
# Hola, {{ $object->user->name }}

{{ $object->company->name }} te dio acceso a la app de AsistControl para registrar tu asistencia y hacer tus solicitudes.

Para entrar usa estos datos:

<x-mail::panel>
**Correo:** {{ $object->user->email }}

**Código de empresa:** {{ $object->company->code }}

**Contraseña temporal:** {{ $object->temporaryPassword }}
</x-mail::panel>

La primera vez te pediremos cambiar la contraseña y crear tu PIN de 6 dígitos.

Si no tienes batería o no traes tu celular, puedes checar en el kiosko de tu empresa con tu número de empleado y tu PIN.

Si no esperabas este correo, avisa a tu empresa.

Saludos,<br>
El equipo de {{ config('legal.product') }}
</x-mail::message>
