import 'dart:math' as math;

import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/api/api_client.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// Colores del dashboard del panel (CHART_COLORS y team-states.ts), para que
/// una misma gráfica se vea igual en el panel y en la app.
class _C {
  static const onTime = Color(0xFF22C55E); // green-500
  static const late = Color(0xFFF59E0B); // amber-500
  static const overdue = Color(0xFFFCD34D); // amber-300
  static const absent = Color(0xFFEF4444); // red-500
  static const vacation = Color(0xFF0EA5E9); // sky-500
  static const leave = Color(0xFF6366F1); // indigo-500
  static const upcoming = Color(0xFF6B7280); // gray-500
  static const rest = Color(0xFF9CA3AF); // gray-400
  static const holiday = Color(0xFFD1D5DB); // gray-300
  static const none = Color(0xFFE5E7EB); // gray-200

  static const team = {
    'on_time': onTime,
    'late': late,
    'overdue': overdue,
    'missing': absent,
    'vacation': vacation,
    'leave': leave,
    'upcoming': upcoming,
    'rest': rest,
    'holiday': holiday,
    'no_shift': none,
    'not_started': none,
  };
}

/// Gráficas (dueño y RH): las mismas del Inicio del panel, en carrusel. Cada una
/// dice qué muestra y para qué sirve; se desliza a la izquierda o a la derecha.
class ChartsScreen extends StatefulWidget {
  const ChartsScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<ChartsScreen> createState() => _ChartsScreenState();
}

class _ChartsScreenState extends State<ChartsScreen> {
  // Se asoma la orilla de la siguiente: se entiende que se puede deslizar
  final _pages = PageController(viewportFraction: 0.92);
  int _page = 0;

  static const _titles = [
    'Así va el día',
    'Últimos 14 días',
    'Este mes',
    'Por oficina',
  ];

  @override
  void dispose() {
    _pages.dispose();
    super.dispose();
  }

  void _go(int page) => _pages.animateToPage(
    page,
    duration: const Duration(milliseconds: 280),
    curve: Curves.easeOutCubic,
  );

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Gráficas')),
    body: AsyncBody<(Map<String, dynamic>, Map<String, dynamic>)>(
      load: () async {
        final results = await Future.wait([
          widget.api.get('dashboard'),
          widget.api.get('dashboard/offices'),
        ]);
        return (
          results[0].data as Map<String, dynamic>,
          results[1].data as Map<String, dynamic>,
        );
      },
      builder: (context, data, _) {
        final (dashboard, byOffice) = data;
        final scheme = Theme.of(context).colorScheme;
        return Column(
          children: [
            // Atajos: tocar el nombre lleva a esa gráfica
            SizedBox(
              height: 52,
              child: ListView.separated(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.fromLTRB(16, 8, 16, 8),
                itemCount: _titles.length,
                separatorBuilder: (_, _) => const SizedBox(width: 8),
                itemBuilder: (context, i) => ChoiceChip(
                  label: Text(_titles[i]),
                  selected: _page == i,
                  showCheckmark: false,
                  onSelected: (_) => _go(i),
                ),
              ),
            ),
            Expanded(
              child: PageView(
                controller: _pages,
                onPageChanged: (page) => setState(() => _page = page),
                children: [
                  _TodayChart(dashboard['team'] as Map<String, dynamic>),
                  _FortnightChart(
                    (dashboard['series'] as List? ?? const [])
                        .cast<Map<String, dynamic>>(),
                  ),
                  _MonthChart(dashboard['month'] as Map<String, dynamic>),
                  _OfficesChart(
                    (byOffice['offices'] as List).cast<Map<String, dynamic>>(),
                  ),
                ],
              ),
            ),
            // Puntos: en cuál vas y cuántas hay (arriba de la barra de navegación de Android)
            SafeArea(
              top: false,
              child: Padding(
                padding: const EdgeInsets.symmetric(vertical: 12),
                child: Semantics(
                  label: 'Gráfica ${_page + 1} de ${_titles.length}',
                  child: Row(
                    mainAxisAlignment: MainAxisAlignment.center,
                    children: [
                      for (var i = 0; i < _titles.length; i++)
                        AnimatedContainer(
                          duration: const Duration(milliseconds: 200),
                          margin: const EdgeInsets.symmetric(horizontal: 3),
                          width: _page == i ? 18 : 6,
                          height: 6,
                          decoration: BoxDecoration(
                            color: _page == i
                                ? scheme.primary
                                : scheme.outlineVariant,
                            borderRadius: BorderRadius.circular(3),
                          ),
                        ),
                    ],
                  ),
                ),
              ),
            ),
          ],
        );
      },
    ),
  );
}

/// Una tarjeta del carrusel: título, el dato clave, la gráfica, su leyenda y
/// la explicación de qué muestra y para qué sirve.
class _ChartPage extends StatelessWidget {
  const _ChartPage({
    required this.title,
    required this.headline,
    required this.chart,
    required this.what,
    required this.why,
    this.legend = const [],
  });

  final String title;
  final String headline;
  final Widget chart;
  final List<(String, Color, String)> legend;
  final String what;
  final String why;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final muted = BrandColors.of(context).neutrals.muted;
    final scheme = Theme.of(context).colorScheme;

    Widget explain(IconData icon, String label, String body) => Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Icon(icon, size: 18, color: scheme.primary),
        const SizedBox(width: 10),
        Expanded(
          child: Text.rich(
            TextSpan(
              children: [
                TextSpan(
                  text: '$label\n',
                  style: const TextStyle(fontWeight: FontWeight.w700),
                ),
                TextSpan(text: body),
              ],
            ),
            style: text.bodySmall?.copyWith(height: 1.45),
          ),
        ),
      ],
    );

    return Padding(
      padding: const EdgeInsets.symmetric(horizontal: 4),
      child: Card(
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Text(title, style: text.titleMedium),
            const SizedBox(height: 2),
            Text(headline, style: text.bodyMedium?.copyWith(color: muted)),
            const SizedBox(height: 16),
            chart,
            if (legend.isNotEmpty) ...[
              const SizedBox(height: 16),
              for (final (label, color, value) in legend)
                Padding(
                  padding: const EdgeInsets.symmetric(vertical: 4),
                  child: Row(
                    children: [
                      Container(
                        width: 10,
                        height: 10,
                        decoration: BoxDecoration(
                          color: color,
                          borderRadius: BorderRadius.circular(3),
                        ),
                      ),
                      const SizedBox(width: 8),
                      Expanded(child: Text(label, style: text.bodyMedium)),
                      Text(
                        value,
                        style: const TextStyle(
                          fontWeight: FontWeight.w700,
                          fontFeatures: [FontFeature.tabularFigures()],
                        ),
                      ),
                    ],
                  ),
                ),
            ],
            const SizedBox(height: 16),
            Container(
              padding: const EdgeInsets.all(12),
              decoration: BoxDecoration(
                color: scheme.primary.withValues(alpha: 0.06),
                borderRadius: BorderRadius.circular(Radii.control),
              ),
              child: Column(
                children: [
                  explain(LucideIcons.info, '¿Qué muestra?', what),
                  const SizedBox(height: 12),
                  explain(LucideIcons.lightbulb, '¿Para qué te sirve?', why),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}

String _short(String text, [int max = 10]) =>
    text.length <= max ? text : '${text.substring(0, max - 1)}…';

TextStyle _axis(BuildContext context) =>
    TextStyle(fontSize: 10, color: BrandColors.of(context).neutrals.muted);

// ---------------------------------------------------------------------------
// 1. Así va el día: dona por estado (como "Así va el día" del panel)
// ---------------------------------------------------------------------------
class _TodayChart extends StatelessWidget {
  const _TodayChart(this.team);

  final Map<String, dynamic> team;

  @override
  Widget build(BuildContext context) {
    final counts = (team['counts'] as Map).cast<String, num>();
    final labels = (team['labels'] as Map).cast<String, String>();
    final states = [
      for (final state in labels.keys)
        if ((counts[state] ?? 0) > 0) state,
    ];
    final registered = team['registered'] as num? ?? 0;
    final scheduled = team['scheduled'] as num? ?? 0;

    return _ChartPage(
      title: 'Así va el día',
      headline: '$registered de $scheduled registraron asistencia hoy',
      chart: states.isEmpty
          ? const EmptyState(
              icon: LucideIcons.users,
              message: 'Sin empleados activos.',
            )
          : SizedBox(
              height: 190,
              child: Stack(
                alignment: Alignment.center,
                children: [
                  PieChart(
                    PieChartData(
                      centerSpaceRadius: 58,
                      sectionsSpace: 2,
                      startDegreeOffset: -90,
                      sections: [
                        for (final state in states)
                          PieChartSectionData(
                            value: counts[state]!.toDouble(),
                            color: _C.team[state] ?? _C.none,
                            radius: 24,
                            showTitle: false,
                          ),
                      ],
                    ),
                  ),
                  Column(
                    mainAxisSize: MainAxisSize.min,
                    children: [
                      Text(
                        '$registered',
                        style: Theme.of(context).textTheme.headlineMedium
                            ?.copyWith(fontWeight: FontWeight.w700),
                      ),
                      Text('de $scheduled', style: _axis(context)),
                    ],
                  ),
                ],
              ),
            ),
      legend: [
        for (final state in states)
          (labels[state]!, _C.team[state] ?? _C.none, '${counts[state]}'),
      ],
      what:
          'Cómo está tu equipo ahora mismo: quién ya checó a tiempo o con '
          'retardo, a quién ya se le pasó la tolerancia sin checar ("Retardo, '
          'sin entrada"), quién ya cuenta como falta y quién no tiene que '
          'venir hoy (vacaciones, permiso, descanso o festivo).',
      why:
          'Detectar a tiempo a quien no ha llegado, para llamarle o cubrir su '
          'puesto antes de que se vuelva falta.',
    );
  }
}

// ---------------------------------------------------------------------------
// 2. Últimos 14 días: barras apiladas por día (como en el panel)
// ---------------------------------------------------------------------------
class _FortnightChart extends StatelessWidget {
  const _FortnightChart(this.series);

  final List<Map<String, dynamic>> series;

  static const _keys = [
    ('on_time', 'A tiempo', _C.onTime),
    ('late', 'Retardo', _C.late),
    ('absent', 'Falta', _C.absent),
    ('excused', 'Vacaciones / permiso', _C.vacation),
  ];

  double _v(Map<String, dynamic> day, String key) =>
      (day[key] as num? ?? 0).toDouble();

  @override
  Widget build(BuildContext context) {
    final totals = {
      for (final (key, _, _) in _keys)
        key: series.fold<double>(0, (sum, day) => sum + _v(day, key)).toInt(),
    };
    final worked = totals['on_time']! + totals['late']!;
    final punctual = worked == 0
        ? null
        : (totals['on_time']! / worked * 100).round();
    final scheme = Theme.of(context).colorScheme;

    return _ChartPage(
      title: 'Asistencia de los últimos 14 días',
      headline: punctual == null
          ? 'Sin entradas registradas'
          : '$punctual% de las entradas fueron a tiempo',
      chart: SizedBox(
        height: 220,
        child: BarChart(
          BarChartData(
            gridData: FlGridData(
              drawVerticalLine: false,
              getDrawingHorizontalLine: (_) =>
                  FlLine(color: scheme.outlineVariant, strokeWidth: 0.6),
            ),
            borderData: FlBorderData(show: false),
            barTouchData: BarTouchData(
              touchTooltipData: BarTouchTooltipData(
                getTooltipColor: (_) => scheme.inverseSurface,
                fitInsideHorizontally: true,
                getTooltipItem: (group, _, _, _) {
                  final day = series[group.x];
                  final date = DateFormat(
                    'EEE d MMM',
                    'es',
                  ).format(DateTime.parse(day['day'] as String));
                  return BarTooltipItem(
                    '$date\n',
                    TextStyle(
                      color: scheme.onInverseSurface,
                      fontWeight: FontWeight.w700,
                      fontSize: 12,
                    ),
                    children: [
                      for (final (key, label, _) in _keys)
                        if (_v(day, key) > 0)
                          TextSpan(
                            text: '$label: ${_v(day, key).toInt()}\n',
                            style: const TextStyle(
                              fontWeight: FontWeight.w400,
                              fontSize: 11,
                            ),
                          ),
                    ],
                  );
                },
              ),
            ),
            titlesData: FlTitlesData(
              topTitles: const AxisTitles(),
              rightTitles: const AxisTitles(),
              leftTitles: AxisTitles(
                sideTitles: SideTitles(
                  showTitles: true,
                  reservedSize: 26,
                  getTitlesWidget: (value, meta) => value % 1 == 0
                      ? Text('${value.toInt()}', style: _axis(context))
                      : const SizedBox.shrink(),
                ),
              ),
              bottomTitles: AxisTitles(
                sideTitles: SideTitles(
                  showTitles: true,
                  reservedSize: 22,
                  // Uno sí y uno no: 14 días no caben a lo ancho de un celular
                  getTitlesWidget: (value, _) {
                    final i = value.toInt();
                    if (i >= series.length ||
                        i.isOdd != (series.length - 1).isOdd) {
                      return const SizedBox.shrink();
                    }
                    return Padding(
                      padding: const EdgeInsets.only(top: 4),
                      child: Text(
                        '${DateTime.parse(series[i]['day'] as String).day}',
                        style: _axis(context),
                      ),
                    );
                  },
                ),
              ),
            ),
            barGroups: [
              for (var i = 0; i < series.length; i++)
                () {
                  var from = 0.0;
                  final stack = <BarChartRodStackItem>[];
                  for (final (key, _, color) in _keys) {
                    final to = from + _v(series[i], key);
                    stack.add(BarChartRodStackItem(from, to, color));
                    from = to;
                  }
                  return BarChartGroupData(
                    x: i,
                    barRods: [
                      BarChartRodData(
                        toY: from,
                        width: 12,
                        rodStackItems: stack,
                        borderRadius: const BorderRadius.vertical(
                          top: Radius.circular(3),
                        ),
                      ),
                    ],
                  );
                }(),
            ],
          ),
        ),
      ),
      legend: [
        for (final (key, label, color) in _keys)
          (label, color, '${totals[key]}'),
      ],
      what:
          'Cada barra es un día: cuántos empleados llegaron a tiempo, con '
          'retardo, faltaron o estaban de vacaciones o permiso, según su '
          'horario. Hoy solo cuenta a los que ya debieron entrar. Toca una '
          'barra para ver el detalle de ese día.',
      why:
          'Ver si los retardos o las faltas van en aumento y encontrar días '
          'que se repiten (lunes, después de quincena) para hablar con el '
          'equipo a tiempo.',
    );
  }
}

// ---------------------------------------------------------------------------
// 3. Este mes: medio anillo con la asistencia al centro (como en el panel)
// ---------------------------------------------------------------------------
class _MonthChart extends StatelessWidget {
  const _MonthChart(this.month);

  final Map<String, dynamic> month;

  int _n(String key) => (month[key] as num? ?? 0).toInt();

  @override
  Widget build(BuildContext context) {
    final slices = [
      (
        'A tiempo',
        _C.onTime,
        (_n('worked_days') - _n('lates')).clamp(0, 1 << 31),
      ),
      ('Retardos', _C.late, _n('lates')),
      ('Faltas', _C.absent, _n('absences')),
      ('Permisos y vacaciones', _C.vacation, _n('excused_days')),
    ];
    final rate = month['attendance_rate'];
    final expected = _n('scheduled_days') - _n('excused_days');
    final scheme = Theme.of(context).colorScheme;

    return _ChartPage(
      title: 'Este mes',
      headline: '${_n('worked_days')} de $expected días laborables con entrada',
      chart: SizedBox(
        height: 150,
        child: Stack(
          alignment: Alignment.bottomCenter,
          children: [
            // Medio anillo, como el del panel (arcos de colores sobre un fondo gris)
            Padding(
              padding: const EdgeInsets.symmetric(horizontal: 16),
              child: AspectRatio(
                aspectRatio: 2,
                child: CustomPaint(
                  painter: _GaugePainter([
                    for (final (_, color, value) in slices) (color, value),
                  ], scheme.outlineVariant),
                ),
              ),
            ),
            Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                Text(
                  rate == null ? '—' : '$rate%',
                  style: Theme.of(context).textTheme.headlineMedium
                      ?.copyWith(fontWeight: FontWeight.w700),
                ),
                Text('asistencia', style: _axis(context)),
              ],
            ),
          ],
        ),
      ),
      legend: [
        for (final (label, color, value) in slices)
          (label, color, value == 1 ? '1 día' : '$value días'),
        if ((month['overtime_hours'] as num? ?? 0) > 0)
          ('Horas extra', scheme.primary, '${month['overtime_hours']} h'),
      ],
      what:
          'Días laborables del 1 a ayer de todos los empleados activos. '
          'Asistencia = días con entrada entre los días que debían trabajar '
          '(sin contar vacaciones ni permisos). Hoy no cuenta hasta que '
          'termine.',
      why:
          'Saber de un vistazo cómo va el mes antes de cerrar la pre-nómina: '
          'cuántos retardos y faltas se van a descontar y si la asistencia '
          'está mejor o peor que de costumbre.',
    );
  }
}

// ---------------------------------------------------------------------------
// 4. Por oficina: a tiempo, retardos y faltas del mes, y su puntualidad
// ---------------------------------------------------------------------------
class _OfficesChart extends StatelessWidget {
  const _OfficesChart(this.offices);

  final List<Map<String, dynamic>> offices;

  double _v(Map<String, dynamic> office, String key) =>
      (office[key] as num? ?? 0).toDouble();

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final ranked = [...offices]
      ..sort(
        (a, b) => ((b['punctuality'] as num?) ?? -1).compareTo(
          (a['punctuality'] as num?) ?? -1,
        ),
      );

    return _ChartPage(
      title: 'Este mes por oficina',
      headline: offices.length == 1
          ? '1 oficina'
          : '${offices.length} oficinas, de la más a la menos puntual',
      chart: offices.isEmpty
          ? const EmptyState(
              icon: LucideIcons.building2,
              message: 'Aún no hay oficinas.',
            )
          : SizedBox(
              height: 220,
              child: BarChart(
                BarChartData(
                  gridData: FlGridData(
                    drawVerticalLine: false,
                    getDrawingHorizontalLine: (_) =>
                        FlLine(color: scheme.outlineVariant, strokeWidth: 0.6),
                  ),
                  borderData: FlBorderData(show: false),
                  barTouchData: BarTouchData(
                    touchTooltipData: BarTouchTooltipData(
                      getTooltipColor: (_) => scheme.inverseSurface,
                      fitInsideHorizontally: true,
                      getTooltipItem: (group, _, rod, rodIndex) =>
                          BarTooltipItem(
                            '${ranked[group.x]['name']}\n'
                            '${['A tiempo', 'Retardos', 'Faltas'][rodIndex]}: '
                            '${rod.toY.toInt()}',
                            TextStyle(
                              color: scheme.onInverseSurface,
                              fontSize: 11,
                            ),
                          ),
                    ),
                  ),
                  titlesData: FlTitlesData(
                    topTitles: const AxisTitles(),
                    rightTitles: const AxisTitles(),
                    leftTitles: AxisTitles(
                      sideTitles: SideTitles(
                        showTitles: true,
                        reservedSize: 28,
                        getTitlesWidget: (value, _) => value % 1 == 0
                            ? Text('${value.toInt()}', style: _axis(context))
                            : const SizedBox.shrink(),
                      ),
                    ),
                    bottomTitles: AxisTitles(
                      sideTitles: SideTitles(
                        showTitles: true,
                        reservedSize: 24,
                        getTitlesWidget: (value, _) => Padding(
                          padding: const EdgeInsets.only(top: 6),
                          child: Text(
                            value.toInt() < ranked.length
                                ? _short('${ranked[value.toInt()]['name']}')
                                : '',
                            style: _axis(context),
                          ),
                        ),
                      ),
                    ),
                  ),
                  barGroups: [
                    for (var i = 0; i < ranked.length; i++)
                      BarChartGroupData(
                        x: i,
                        barsSpace: 3,
                        barRods: [
                          for (final (key, color) in const [
                            ('on_time', _C.onTime),
                            ('lates', _C.late),
                            ('absences', _C.absent),
                          ])
                            BarChartRodData(
                              toY: _v(ranked[i], key),
                              color: color,
                              width: 10,
                              borderRadius: const BorderRadius.vertical(
                                top: Radius.circular(3),
                              ),
                            ),
                        ],
                      ),
                  ],
                ),
              ),
            ),
      legend: [
        for (final o in ranked)
          (
            '${o['name']} · ${o['employees']} empleados',
            scheme.primary,
            o['punctuality'] == null ? '—' : '${o['punctuality']}% puntual',
          ),
      ],
      what:
          'Para cada oficina, cuántas entradas fueron a tiempo (verde), con '
          'retardo (ámbar) y cuántas faltas (rojo) lleva el mes, y su '
          'porcentaje de puntualidad. Toca una barra para ver el número.',
      why:
          'Comparar oficinas para saber cuál necesita atención: un turno mal '
          'configurado, un gerente que no está revisando o una zona con '
          'problemas de transporte.',
    );
  }
}

/// Medio anillo de 180°: cada tramo ocupa su parte del total, de izquierda a derecha.
class _GaugePainter extends CustomPainter {
  _GaugePainter(this.slices, this.track);

  final List<(Color, int)> slices;
  final Color track;

  @override
  void paint(Canvas canvas, Size size) {
    const stroke = 26.0;
    final radius = math.min(size.width / 2, size.height) - stroke / 2;
    final rect = Rect.fromCircle(
      center: Offset(size.width / 2, size.height),
      radius: radius,
    );
    Paint brush(Color color) => Paint()
      ..color = color
      ..style = PaintingStyle.stroke
      ..strokeWidth = stroke;

    canvas.drawArc(rect, math.pi, math.pi, false, brush(track));
    final total = slices.fold<int>(0, (sum, s) => sum + s.$2);
    if (total == 0) return;
    var start = math.pi;
    for (final (color, value) in slices) {
      if (value <= 0) continue;
      final sweep = math.pi * value / total;
      canvas.drawArc(rect, start, sweep, false, brush(color));
      start += sweep;
    }
  }

  @override
  bool shouldRepaint(_GaugePainter old) =>
      old.slices != slices || old.track != track;
}
