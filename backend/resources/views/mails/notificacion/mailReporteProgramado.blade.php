@php($s = $object->summary)
<x-mail::message>
# {{ $object->title }}

{{ $object->company }} · del {{ $object->from->translatedFormat('j \d\e F') }} al {{ $object->to->translatedFormat('j \d\e F \d\e Y') }}@if ($object->partial) (periodo parcial)@endif

<x-mail::table>
| Empleados | Asistencia | Retardos | Faltas sin justificar |
|:-:|:-:|:-:|:-:|
| {{ $s['employees'] }} | {{ $s['attendance'] !== null ? $s['attendance'].'%' : '—' }} | {{ $s['lates'] }} | {{ $s['absences'] }} |
</x-mail::table>

El detalle por empleado viene en el archivo adjunto.

@if ($object->includesPayroll)
<x-mail::panel>
**La pre-nómina es solo informativa.** Es una guía y por ningún motivo sustituye el cálculo de un contador. Revísala con tu contador antes de pagar.
</x-mail::panel>
@endif

Saludos,<br>
{{ config('legal.product') }}

<x-slot:subcopy>
Recibes este correo porque {{ $object->company }} programó este reporte en {{ config('legal.product') }}. Para dejar de recibirlo, pide a la empresa que te quite de los destinatarios.
</x-slot:subcopy>
</x-mail::message>
