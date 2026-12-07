@php($url = rtrim(config('app.frontend_url'), '/').'/panel/suscripcion')
<x-mail::message badge="PAGO">
# Hola, {{ $object->user->name }}

Recibimos tu pago de **{{ $object->amount }}** por el plan {{ $object->company->plan->name }} de {{ $object->company->name }}. ¡Gracias!

@if ($object->invoiceUrl)
<x-mail::button :url="$object->invoiceUrl" color="primary">
Ver recibo
</x-mail::button>
@endif

Puedes revisar tu plan y tu método de pago en [Suscripción]({{ $url }}).

Saludos,<br>
El equipo de {{ config('legal.product') }}
</x-mail::message>
