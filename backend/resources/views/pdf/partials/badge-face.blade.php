{{--
    Una cara de la credencial CR80 para dompdf, copia de credential-card (frontend).
    Si cambias el diseño allá, cámbialo aquí. Sin flex ni degradados CSS: posiciones en mm
    y el degradado del círculo es una imagen (resources/images/badge-monogram.png).
    Variables: $card (BadgeSheets::card), $face ('front'|'back'), $orientation.
--}}
@php
    $vertical = $orientation === 'vertical';
    $c = $card;
@endphp
<div class="cred {{ $vertical ? 'cred-v' : 'cred-h' }}">
    @if ($face === 'front')
        <div class="top">
            <span class="brand">@if ($c['logo'])<img class="logo" src="{{ $c['logo'] }}" alt="">@endif{{ $company->name }}</span>
            <span class="top-title">{{ $vertical ? 'COLABORADOR' : 'Credencial de colaborador' }}</span>
        </div>

        @if ($vertical)
            <div class="body">
                <div class="monogram">
                    @if ($c['photo'])
                        <img class="photo" src="{{ $c['photo'] }}" alt="">
                    @else
                        <img class="disc" src="{{ $c['monogram'] }}" alt=""><span class="initials">{{ $c['initials'] }}</span>
                    @endif
                </div>
                <div class="name">{{ $c['name'] }}</div>
                <div class="role">{{ $c['position'] }}</div>
                @if ($c['where'])<div class="dept">{{ $c['where'] }}</div>@endif
                <div><span class="pill {{ $c['temporary'] ? 'pill-temp' : '' }}">&#9679; {{ $c['temporary'] ? 'Temporal' : 'Activa' }}@if ($c['temporary'] && $c['expires']) · vence {{ $c['expires'] }}@endif</span></div>
                <img class="qr" src="{{ $c['qr'] }}" alt="">
                <div class="code-label">CÓDIGO</div>
                <div class="code">{{ $c['code'] }}</div>
                @if ($c['issued'])<div class="issued">Emitida {{ $c['issued'] }}</div>@endif
            </div>
        @else
            <div class="monogram">
                @if ($c['photo'])
                    <img class="photo" src="{{ $c['photo'] }}" alt="">
                @else
                    <img class="disc" src="{{ $c['monogram'] }}" alt=""><span class="initials">{{ $c['initials'] }}</span>
                @endif
            </div>
            <div class="person">
                <div class="name">{{ $c['name'] }}</div>
                <div class="role">{{ $c['position'] }}</div>
                @if ($c['where'])<div class="dept">{{ $c['where'] }}</div>@endif
            </div>
            <div class="h-pill"><span class="pill {{ $c['temporary'] ? 'pill-temp' : '' }}">&#9679; {{ $c['temporary'] ? 'Temporal' : 'Activa' }}@if ($c['temporary'] && $c['expires']) · vence {{ $c['expires'] }}@endif</span></div>
            <div class="h-code">
                <div class="code-label">CÓDIGO</div>
                <div class="code">{{ $c['code'] }}</div>
            </div>
            @if ($c['issued'])<div class="h-issued">Emitida {{ $c['issued'] }}</div>@endif
            <div class="right">
                <img class="qr" src="{{ $c['qr'] }}" alt="">
                <div class="code-label">ESCANEA EN EL KIOSKO</div>
                <div class="code-small">{{ $c['code'] }}</div>
            </div>
        @endif
    @else
        <div class="top dark">
            <span class="brand">{{ $company->name }}</span>
            <span class="top-title">REVERSO</span>
        </div>
        <div class="content">
            <h4>Uso en el kiosko</h4>
            @php
                $steps = $vertical
                    ? [['Escanea', 'Acerca tu QR al lector del kiosko.'], ['Escribe tu PIN', 'Teclea tu PIN de 6 dígitos.'], ['Confirma', 'Confirma tu entrada o salida.']]
                    : [['Escanea', 'Acerca tu QR o teclea tu código.'], ['PIN', 'Escribe tu PIN de 6 dígitos.'], ['Confirma', 'Confirma entrada o salida.']];
            @endphp
            <table class="steps">
                @if ($vertical)
                    @foreach ($steps as $i => [$title, $text])
                        <tr><td class="num-cell"><div class="num">{{ $i + 1 }}</div></td><td class="step-text"><b>{{ $title }}</b><p>{{ $text }}</p></td></tr>
                    @endforeach
                @else
                    <tr>
                        @foreach ($steps as $i => [$title, $text])
                            <td class="num-cell"><div class="num">{{ $i + 1 }}</div></td><td class="step-text"><b>{{ $title }}</b><p>{{ $text }}</p></td>
                        @endforeach
                    </tr>
                @endif
            </table>
            <p class="terms"><b>Términos de uso:</b> Esta credencial es personal e intransferible. Su uso indebido podrá ser motivo de sanción. Si la pierdes, repórtala de inmediato a Recursos Humanos.</p>
            <p class="terms-foot">{{ $c['dates'] ? $c['dates'].' · ' : '' }}{{ $c['code'] }}</p>
        </div>
    @endif
</div>
