@php($contact = $object->contact)
<x-mail::message badge="CONTACTO">
# Nuevo contacto desde {{ \App\Models\ContactRequest::SOURCES[$contact->source] ?? 'la landing' }}

<x-mail::table>
| | |
|:--|:--|
| Nombre | {{ $contact->name }} |
| Teléfono | {{ $contact->phone }} |
| Correo | {{ $contact->email ?? '—' }} |
| Empresa | {{ $contact->company ?? '—' }} |
| Empleados | {{ $contact->employees ?? '—' }} |
| Oficinas | {{ $contact->offices ?? '—' }} |
</x-mail::table>

@if ($contact->message)
> {{ $contact->message }}
@endif

@if ($whatsapp = $contact->whatsappUrl())
<x-mail::button :url="$whatsapp" color="success">
Escribir por WhatsApp
</x-mail::button>
@endif

También está en el panel del Super Admin, en Contactos.
</x-mail::message>
