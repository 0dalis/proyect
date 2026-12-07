@props(['url', 'badge' => null])
{{-- Encabezado: logo a la izquierda, etiqueta del tipo de correo a la derecha y línea azul --}}
<tr>
<td class="header">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="left">
<a href="{{ rtrim(config('app.frontend_url'), '/') }}" style="text-decoration: none;"><img src="{{ rtrim(config('app.frontend_url'), '/') }}/brand/email-symbol.png" width="30" height="30" alt="" class="brand-logo"><span class="brand-name">{{ config('legal.product') }}</span></a>
</td>
@if ($badge)
<td align="right"><span class="header-badge">{{ $badge }}</span></td>
@endif
</tr>
</table>
<div class="header-rule">&nbsp;</div>
</td>
</tr>
