@props(['items' => []])
{{-- Cifras en recuadros de color: 4 en fila; en el celular, 2×2 (ver layout.blade.php). tone: neutral|success|warning|danger --}}
<table class="stats" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
@foreach (array_chunk($items, 2) as $pair)
<td class="stats-pair" width="50%" valign="top">
<table width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
@foreach ($pair as $item)
<td class="stat-cell" width="50%" valign="top">
<div class="stat stat-{{ $item['tone'] ?? 'neutral' }}">
<div class="stat-label">{{ $item['label'] }}</div>
<div class="stat-value">{{ $item['value'] }}</div>
</div>
</td>
@endforeach
</tr>
</table>
</td>
@endforeach
</tr>
</table>
