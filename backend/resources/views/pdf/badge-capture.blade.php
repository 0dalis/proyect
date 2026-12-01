@php
    // Medidas CR80 en mm: la pieza une frente y reverso por el lado que se dobla
    $vertical = $orientation === 'vertical';
    $cardW = $vertical ? 53.98 : 85.6;
    $cardH = $vertical ? 85.6 : 53.98;
    $pieceW = $vertical ? $cardW * 2 : $cardW;
    $pieceH = $vertical ? $cardH : $cardH * 2;
    $label = $vertical ? 'Vertical' : 'Horizontal';
    // El reverso va junto al frente (vertical) o debajo (horizontal, girado 180° para que al doblar se lea derecho)
    $backLeft = $vertical ? $cardW : 0;
    $backTop = $vertical ? 0 : $cardH;
    $total = count($sheets);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 12mm 12mm 10mm; }
        body { margin: 0; font-family: 'DejaVu Sans', sans-serif; color: #111827; font-size: 9pt; }
        table { border-collapse: collapse; }
        td { vertical-align: top; padding: 0; }
        .sheet { page-break-after: always; }
        .sheet.last { page-break-after: auto; }
        .head { width: 100%; border-bottom: 1px solid #E5E7EB; margin-bottom: 6mm; }
        .head td { padding-bottom: 4mm; }
        .head h2 { font-size: 12pt; margin: 0; }
        .head p { margin: 1mm 0 0; color: #666666; font-size: 8.5pt; }
        .meta { text-align: right; font-size: 8pt; color: #666666; line-height: 1.4; }
        .cut { font-size: 6.5pt; letter-spacing: 1pt; color: #999999; font-weight: bold; margin: 0 0 3mm; text-transform: uppercase; }
        .piece { position: relative; width: {{ $pieceW }}mm; height: {{ $pieceH }}mm; border: 1px dashed #111827; border-radius: 3mm; overflow: hidden; }
        .face { position: absolute; width: {{ $cardW }}mm; height: {{ $cardH }}mm; overflow: hidden; }
        .face img.capture { display: block; width: {{ $cardW }}mm; height: {{ $cardH }}mm; }
        .flip { transform: rotate(180deg); transform-origin: 50% 50%; }
        .fold { position: absolute; background: #9CA3AF; }
        .note { padding-left: 10mm; font-size: 10pt; line-height: 1.6; color: #444444; }
        .tip { font-size: 8pt; color: #666666; line-height: 1.6; margin: 0; }
        .foot { position: fixed; left: 0; right: 0; bottom: 0; border-top: 1px solid #E5E7EB; padding-top: 3mm; font-size: 8pt; color: #666666; width: 100%; }
        .foot td.r { text-align: right; }

        /* ---------- Tarjeta (partials/badge-face): misma medida y colores que credential-card ---------- */
        .cred { position: relative; width: {{ $cardW }}mm; height: {{ $cardH }}mm; overflow: hidden; background: #ffffff; color: #111827; line-height: 1.2; }
        .cred p, .cred h4 { margin: 0; }
        .top { position: absolute; left: 0; top: 0; width: {{ $cardW }}mm; background: #0b2a5b; color: #ffffff; font-weight: bold; white-space: nowrap; }
        .top.dark { background: #111827; }
        .cred-h .top { height: 8.5mm; font-size: 6.6pt; }
        .cred-v .top { height: 8mm; font-size: 5.4pt; }
        /* dompdf no centra con line-height en posicionados: se baja con top */
        .brand, .top-title { position: absolute; line-height: 1; }
        .cred-h .brand, .cred-h .top-title { top: 3.1mm; }
        .cred-v .brand, .cred-v .top-title { top: 3.1mm; }
        .brand { overflow: hidden; height: 3mm; }
        .cred-h .brand { left: 3.5mm; width: 46mm; }
        .cred-v .brand { left: 3mm; width: 30mm; }
        .logo { max-height: 3mm; max-width: 10mm; vertical-align: top; margin-right: 1.5mm; }

        .cred-h .top-title { right: 3.5mm; }
        .cred-v .top-title { right: 3mm; }

        .monogram { position: relative; overflow: hidden; color: #ffffff; font-weight: bold; text-align: center; }
        .monogram img { position: absolute; left: 0; top: 0; width: 100%; height: 100%; }
        .monogram img.photo { border-radius: 50%; }
        .initials { position: absolute; left: 0; width: 100%; line-height: 1; }
        .name { font-weight: bold; overflow: hidden; }
        .role { font-size: 7pt; font-weight: bold; white-space: nowrap; overflow: hidden; }
        .dept { font-size: 6.5pt; color: #6b7280; white-space: nowrap; overflow: hidden; }
        .pill { background: #eff6ff; color: #1d4ed8; font-size: 6.3pt; font-weight: bold; padding: 0.6mm 2.2mm; border-radius: 2mm; }
        .pill-temp { background: #fef3c7; color: #92400e; }
        .code-label { font-size: 5.4pt; letter-spacing: 0.5pt; color: #9ca3af; font-weight: bold; }
        .code { font-family: 'DejaVu Sans Mono', monospace; font-size: 9.5pt; font-weight: bold; }
        .issued, .h-issued { font-size: 5.6pt; color: #9ca3af; }
        .code-small { font-size: 7.5pt; font-weight: bold; }

        /* Horizontal */
        .cred-h .monogram { position: absolute; left: 3.5mm; top: 11.5mm; width: 10mm; height: 10mm; }
        .cred-h .initials { top: 3.5mm; font-size: 8pt; }
        .cred-h .person { position: absolute; left: 16mm; top: 11.3mm; width: 40mm; }
        .cred-h .name { font-size: 10pt; max-height: 8.6mm; }
        .h-pill { position: absolute; left: 3.5mm; top: 26.5mm; }
        .h-code { position: absolute; left: 3.5mm; bottom: 3mm; }
        .h-issued { position: absolute; right: 30.5mm; bottom: 3.4mm; }
        .right { position: absolute; left: 58.6mm; top: 8.5mm; width: 27mm; height: 45.48mm; border-left: 0.3mm solid #eeeeee; text-align: center; }
        .cred-h .qr { display: block; width: 17mm; height: 17mm; margin: 9.5mm auto 1.5mm; }

        /* Vertical */
        .cred-v .body { position: absolute; left: 0; top: 8mm; width: {{ $cardW }}mm; padding-top: 3mm; text-align: center; }
        .cred-v .monogram { width: 12mm; height: 12mm; margin: 0 auto; }
        .cred-v .initials { top: 4.3mm; font-size: 9pt; }
        .cred-v .name { font-size: 10.5pt; margin: 2mm 3mm 0.8mm; max-height: 9mm; }
        .cred-v .role, .cred-v .dept { margin: 0 3mm; }
        .cred-v .pill { display: inline-block; margin-top: 1.5mm; }
        .cred-v .qr { display: block; width: 19mm; height: 19mm; margin: 2mm auto 1mm; }

        /* Reverso */
        .content { position: absolute; left: 0; width: {{ $cardW - 7 }}mm; padding: 3mm 3.5mm; }
        .cred-h .content { top: 8.5mm; }
        .cred-v .content { top: 8mm; width: {{ $cardW - 6 }}mm; padding: 3mm; }
        .content h4 { font-size: 8.5pt; margin-bottom: 2mm; }
        .steps { width: 100%; }
        .num-cell { width: 5.5mm; padding-bottom: 1.8mm; }
        .num { width: 4.5mm; height: 3.4mm; padding-top: 1.1mm; line-height: 1; border-radius: 2.25mm; background: #0b2a5b; color: #ffffff; font-size: 6.5pt; font-weight: bold; text-align: center; }
        .step-text { padding: 0 1.5mm 1.8mm 0; }
        .step-text b { font-size: 7pt; }
        .step-text p { font-size: 6pt; color: #4b5563; line-height: 1.3; }
        .cred-h .step-text b { font-size: 6.5pt; }
        .cred-h .step-text p { font-size: 5.6pt; }
        .terms, .terms-foot { font-size: 5.6pt; color: #6b7280; line-height: 1.4; }
        .terms { border-top: 0.3mm solid #eeeeee; padding-top: 1.6mm; margin-top: 0.6mm; }
        .terms-foot { margin-top: 1.6mm; }
    </style>
</head>
<body>
    <table class="foot">
        <tr>
            <td>{{ $company->name }} · Credenciales de colaborador</td>
            <td class="r">Imprimir en Carta · 100% · Sin márgenes</td>
        </tr>
    </table>

    @foreach ($sheets as $i => $sheet)
        @php($employee = $sheet['employee'])
        <div class="sheet {{ $loop->last ? 'last' : '' }}">
            <table class="head">
                <tr>
                    <td>
                        <h2>{{ $company->name }} — Credencial de colaborador</h2>
                        <p>{{ trim($employee->first_name.' '.$employee->last_name) }} · {{ $employee->employee_code }}@if ($employee->position) · {{ $employee->position }}@endif</p>
                    </td>
                    <td class="meta">Hoja {{ $i + 1 }} de {{ $total }} · Tamaño Carta<br>Medida gafete: 85.6 × 53.98 mm (CR80)</td>
                </tr>
            </table>

            <p class="cut">✂ {{ $label }} — Frente y reverso unidos en una sola pieza · Recortar por el borde punteado y doblar</p>

            <table style="margin-bottom: 7mm;">
                <tr>
                    <td>
                        <div class="piece">
                            @if (isset($sheet['card']))
                                <div class="face" style="left: 0; top: 0;">@include('pdf.partials.badge-face', ['card' => $sheet['card'], 'face' => 'front'])</div>
                                <div class="face {{ $vertical ? '' : 'flip' }}" style="left: {{ $backLeft }}mm; top: {{ $backTop }}mm;">@include('pdf.partials.badge-face', ['card' => $sheet['card'], 'face' => 'back'])</div>
                            @else
                                {{-- Capturas del navegador: el reverso horizontal ya viene girado --}}
                                <div class="face" style="left: 0; top: 0;"><img class="capture" src="{{ $sheet['front'] }}" alt="Frente"></div>
                                <div class="face" style="left: {{ $backLeft }}mm; top: {{ $backTop }}mm;"><img class="capture" src="{{ $sheet['back'] }}" alt="Reverso"></div>
                            @endif
                            @if ($vertical)
                                <div class="fold" style="left: {{ $cardW }}mm; top: 0; width: 0.4mm; height: {{ $cardH }}mm;"></div>
                            @else
                                <div class="fold" style="left: 0; top: {{ $cardH }}mm; width: {{ $cardW }}mm; height: 0.4mm;"></div>
                            @endif
                        </div>
                    </td>
                    <td class="note">
                        @if ($vertical)
                            <b>Vertical</b><br>Para colgar con cordón / yoyo.<br><br>
                            <b>Medida final:</b><br>53.98 mm × 85.6 mm<br>Estándar CR80 vertical.<br><br>
                            <b>Cómo armarla:</b><br>1. Recorta por el borde punteado.<br>2. Dobla por la línea central.<br>3. Pega frente y reverso, o mételas en un porta-gafete.
                        @else
                            <b>Horizontal</b><br>Para porta-gafete con clip.<br><br>
                            <b>Medida final:</b><br>85.6 mm × 53.98 mm<br>Estándar CR80 horizontal.<br><br>
                            <b>Cómo armarla:</b><br>1. Recorta por el borde punteado.<br>2. Dobla por la línea central (el reverso va girado 180° para que se lea derecho al doblar).<br>3. Pega frente y reverso, o mételas en un porta-gafete.
                        @endif
                    </td>
                </tr>
            </table>

            <p class="cut">✂ — — — — — Recorta por la línea punteada — — — — —</p>
            <p class="tip">Imprime en opalina / cartulina gruesa. Imprime en tamaño <b>Carta</b> → Márgenes <b>Ninguno</b> → Escala <b>100%</b>.</p>
        </div>
    @endforeach
</body>
</html>
