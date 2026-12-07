@props(['badge' => null])
<x-mail::layout>
{{-- Encabezado de marca; badge = tipo de correo (ACCESO, PAGO, REPORTE…) --}}
<x-slot:header>
<x-mail::header :url="config('app.frontend_url')" :badge="$badge">
{{ config('legal.product') }}
</x-mail::header>
</x-slot:header>

{{-- Cuerpo --}}
{!! $slot !!}

{{-- Nota al pie del cuerpo --}}
@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

{{-- Pie: producto, proveedor y soporte --}}
<x-slot:footer>
<x-mail::footer>
**[{{ config('legal.product') }}]({{ rtrim(config('app.frontend_url'), '/') }})** · por [{{ config('legal.provider') }}]({{ config('legal.provider_url') }})

[Privacidad]({{ rtrim(config('app.frontend_url'), '/') }}/legal/privacidad) · [Términos]({{ rtrim(config('app.frontend_url'), '/') }}/legal/terminos) · [Soporte](mailto:{{ config('legal.support_email') }})

© {{ date('Y') }} {{ config('legal.product') }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
