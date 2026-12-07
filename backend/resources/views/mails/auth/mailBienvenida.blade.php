@php($url = rtrim(config('app.frontend_url'), '/').'/login')
<x-mail::message badge="BIENVENIDA">
# ¡Bienvenido, {{ $object->user->name }}!

Tu cuenta de {{ $object->company->name }} ya está confirmada. Al entrar por primera vez eliges tu plan y en unos minutos tienes todo listo:

1. **Agrega a tus empleados**, uno por uno o importándolos desde Excel.
2. **Configura tus oficinas y turnos** para saber quién llega a tiempo.
3. **Activa el kiosko o la app** para que tu equipo empiece a checar.

<x-mail::button :url="$url" color="primary">
Entrar a {{ config('legal.product') }}
</x-mail::button>

¿Dudas? Responde este correo o escríbenos a {{ config('legal.support_email') }}.

Saludos,<br>
El equipo de {{ config('legal.product') }}
</x-mail::message>
