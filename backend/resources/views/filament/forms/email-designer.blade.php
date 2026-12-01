{{-- Editor visual de correos (resources/js/filament/email-designer.js). wire:ignore: Livewire no debe tocar el lienzo. --}}
@php
    $statePath = $getStatePath();
    $designPath = preg_replace('/html$/', 'design', $statePath);
@endphp
<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    <div
        wire:ignore
        data-email-designer
        data-html-path="{{ $statePath }}"
        data-design-path="{{ $designPath }}"
        data-html="{{ $getState() }}"
        data-design="{{ $get('design') }}"
        data-upload-url="{{ route('correo.imagen.subir') }}"
        data-readonly="{{ $isDisabled() ? '1' : '0' }}"
        class="overflow-hidden rounded-xl border border-gray-200"
    >
        <div data-canvas></div>
    </div>
</x-dynamic-component>

@vite('resources/js/filament/email-designer.js')
