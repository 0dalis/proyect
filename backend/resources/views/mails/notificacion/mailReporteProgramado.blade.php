@php($s = $object->summary)
<x-mail::message badge="REPORTE">
<p class="eyebrow">{{ mb_strtoupper($object->company) }}</p>

# {{ $object->title }}

<p class="meta">Del {{ $object->from->translatedFormat('j \d\e F') }} al {{ $object->to->translatedFormat('j \d\e F \d\e Y') }} · {{ $object->partial ? 'periodo parcial' : 'periodo cerrado' }}</p>

<x-mail::stats :items="[
    ['label' => 'Empleados', 'value' => $s['employees'], 'tone' => 'neutral'],
    ['label' => 'Asistencia', 'value' => $s['attendance'] !== null ? $s['attendance'].'%' : '—', 'tone' => 'success'],
    ['label' => 'Retardos', 'value' => $s['lates'], 'tone' => 'warning'],
    ['label' => 'Faltas sin justificar', 'value' => $s['absences'], 'tone' => 'danger'],
]" />

El detalle por empleado viene en el archivo adjunto.

@if ($object->includesPayroll)
<x-mail::panel>
**La pre-nómina es solo informativa.** Es una guía y por ningún motivo sustituye el cálculo de un contador. Revísala con tu contador antes de pagar.
</x-mail::panel>
@endif

Si tienes acceso al panel de {{ $object->company }}, también puedes consultarlo ahí:

<x-mail::button :url="rtrim(config('app.frontend_url'), '/').'/panel/reportes'">
Ver reportes en el panel
</x-mail::button>

Saludos,<br>
{{ config('legal.product') }}

<x-slot:subcopy>
Recibes este correo porque {{ $object->company }} programó este reporte en {{ config('legal.product') }}. Para dejar de recibirlo, pide a la empresa que te quite de los destinatarios.
</x-slot:subcopy>
</x-mail::message>
