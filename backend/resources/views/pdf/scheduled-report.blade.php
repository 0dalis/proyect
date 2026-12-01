{{-- Reporte programado (App\Support\ScheduledReportBuilder::pdf): carta horizontal --}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 28pt 26pt; }
        body { font-family: DejaVu Sans, sans-serif; font-size: 8pt; color: #1f2937; }
        h1 { font-size: 14pt; margin: 0; color: #020c68; }
        h2 { font-size: 10.5pt; margin: 16pt 0 6pt; color: #020c68; }
        h3 { font-size: 9pt; margin: 12pt 0 4pt; }
        .muted { color: #6b7280; }
        .header { border-bottom: 2pt solid #020c68; padding-bottom: 6pt; margin-bottom: 8pt; }
        .badge { display: inline-block; padding: 1pt 6pt; border-radius: 6pt; background: #fef3c7; color: #92400e; font-size: 7.5pt; }
        .alert { margin: 8pt 0; padding: 6pt 8pt; border: 1pt solid #fca5a5; background: #fef2f2; color: #991b1b; border-radius: 4pt; }
        .note { margin: 6pt 0; padding: 5pt 8pt; background: #eff6ff; color: #1e3a8a; border-radius: 4pt; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #f3f4ff; color: #020c68; font-weight: bold; text-align: center; padding: 4pt 3pt; border: 0.5pt solid #d1d5db; }
        td { padding: 3pt; border: 0.5pt solid #e5e7eb; text-align: center; }
        td.left, th.left { text-align: left; }
        tr:nth-child(even) td { background: #fafafa; }
        .bad { color: #b91c1c; font-weight: bold; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    <div class="header">
        <h1>{{ $title }}</h1>
        <div class="muted">
            {{ $company }} · Del {{ $from->translatedFormat('j \d\e F') }} al {{ $to->translatedFormat('j \d\e F \d\e Y') }}
            @if ($partial)<span class="badge">Periodo parcial</span>@endif
        </div>
    </div>

    @if ($partial)
        <div class="note">El periodo aún no termina: el reporte cubre hasta el día anterior al envío. Las altas y bajas solo cuentan sus días en la empresa.</div>
    @endif

    <h2>Asistencia por empleado</h2>
    <table>
        <thead>
            <tr>
                <th class="left">Empleado</th>
                <th>Días laborables</th>
                <th>Asistencias</th>
                <th>A tiempo</th>
                <th>Retardos<br><span class="muted">(sin justificar)</span></th>
                <th>Faltas sin justificar</th>
                <th>Faltas justificadas</th>
                <th>Permiso con goce</th>
                <th>Permiso sin goce</th>
                <th>Vacaciones</th>
                @if ($detailed)<th>Home office</th>@endif
                <th>Festivos trabajados</th>
                <th>Horas extra</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $r)
                <tr>
                    <td class="left">
                        {{ $r['name'] }}
                        <br><span class="muted">{{ $r['code'] }}@if ($r['area']) · {{ $r['area'] }}@endif @if ($r['note']) · {{ $r['note'] }}@endif</span>
                    </td>
                    <td>{{ $r['scheduled'] }}</td>
                    <td>{{ $r['worked'] }} de {{ $r['scheduled'] }}</td>
                    <td>{{ $r['on_time'] }}</td>
                    <td>{{ $r['lates'] }} <span class="muted">({{ $r['unjustified_lates'] }})</span></td>
                    <td class="{{ $r['unjustified_absences'] ? 'bad' : '' }}">{{ $r['unjustified_absences'] }}</td>
                    <td>{{ $r['justified_absences'] }}</td>
                    <td>{{ $r['paid_leave'] }}</td>
                    <td>{{ $r['unpaid_leave'] }}</td>
                    <td>{{ $r['vacations'] }}</td>
                    @if ($detailed)<td>{{ $r['home_office'] }}</td>@endif
                    <td>{{ $r['holidays_worked'] }}</td>
                    <td>{{ $r['overtime_hours'] }} h</td>
                </tr>
            @empty
                <tr><td colspan="13" class="muted">No hay empleados en este reporte.</td></tr>
            @endforelse
        </tbody>
    </table>
    <p class="muted">Las horas extra son las que registra el sistema al checar la salida (las mismas de la pre-nómina).</p>

    @if ($detailed && count($rows))
        <div class="page-break"></div>
        <h2>Día por día</h2>
        @foreach ($rows as $r)
            <h3>{{ $r['name'] }} <span class="muted">{{ $r['code'] }}</span></h3>
            <table>
                <thead><tr><th>Fecha</th><th>Estado</th><th>Entrada</th><th>Salida</th><th>Justificado</th></tr></thead>
                <tbody>
                    @foreach ($r['days'] as $d)
                        <tr>
                            <td>{{ \Illuminate\Support\Carbon::parse($d['date'])->translatedFormat('D j M') }}</td>
                            <td>{{ $d['status'] === 'excused' && $d['excused_type'] ? ($excusedLabels[$d['excused_type']] ?? 'Justificado') : ($statusLabels[$d['status']] ?? $d['status']) }}@if ($d['holiday']) · Festivo @endif</td>
                            <td>{{ $d['check_in'] ?? '—' }}</td>
                            <td>{{ $d['check_out'] ?? '—' }}</td>
                            <td>{{ $d['justified'] ? 'Sí' : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach
    @endif

    @if ($payroll)
        <div class="page-break"></div>
        <h2>Pre-nómina</h2>
        <div class="alert"><strong>Importante:</strong> {{ $disclaimer }}</div>
        <table>
            <thead>
                <tr>
                    <th class="left">Empleado</th><th>Días trabajados</th><th>Faltas sin justificar</th><th>Horas extra (dobles / triples)</th>
                    <th>Sueldo del periodo</th><th>Descuentos</th><th>Tiempo extra</th><th>Festivos</th><th>Bonos</th><th>Prestaciones</th><th>Total</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($payroll as $p)
                    <tr>
                        <td class="left">{{ $p['employee']['name'] }}<br><span class="muted">{{ $p['employee']['employee_code'] }}</span></td>
                        <td>{{ $p['metrics']['worked_days'] }}</td>
                        <td>{{ $p['metrics']['unjustified_absences'] }}</td>
                        <td>{{ $p['overtime']['double_hours'] }} / {{ $p['overtime']['triple_hours'] }}</td>
                        <td>${{ number_format($p['base'], 2) }}</td>
                        <td>${{ number_format($p['deductions'], 2) }}</td>
                        <td>${{ number_format($p['overtime']['amount'], 2) }}</td>
                        <td>${{ number_format($p['holiday_pay'], 2) }}</td>
                        <td>${{ number_format($p['bonus_total'], 2) }}</td>
                        <td>${{ number_format($p['benefit_total'], 2) }}</td>
                        <td><strong>${{ number_format($p['total'], 2) }}</strong></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    @if ($bonuses)
        <h2>Bonos y prestaciones</h2>
        @if ($partial)
            <div class="note">Periodo parcial: los bonos están en curso y pueden cambiar al cerrar el periodo.</div>
        @endif
        <table>
            <thead><tr><th class="left">Empleado</th><th class="left">Bono o prestación</th><th>Monto</th></tr></thead>
            <tbody>
                @php($any = false)
                @foreach ($bonuses as $p)
                    @foreach ([...$p['bonuses'], ...$p['benefits']] as $bonus)
                        @php($any = true)
                        <tr><td class="left">{{ $p['employee']['name'] }}</td><td class="left">{{ $bonus['name'] }}</td><td>${{ number_format($bonus['amount'], 2) }}</td></tr>
                    @endforeach
                @endforeach
                @unless ($any)
                    <tr><td colspan="3" class="muted">Nadie ha ganado bonos en este periodo.</td></tr>
                @endunless
            </tbody>
        </table>
    @endif
</body>
</html>
