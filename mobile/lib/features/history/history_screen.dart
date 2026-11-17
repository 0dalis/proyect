import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:intl/intl.dart';

import '../../core/api/api_client.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import 'history_api.dart';

/// 12. Historial: semana o mes, conteos, anillo de puntualidad y tabla de días.
/// 13. Botón para descargar el reporte PDF del periodo.
class HistoryScreen extends StatefulWidget {
  const HistoryScreen({super.key, required this.api, this.showBack = false});

  final ApiClient api;
  final bool showBack;

  @override
  State<HistoryScreen> createState() => _HistoryScreenState();
}

class _HistoryScreenState extends State<HistoryScreen> {
  String _period = 'month';
  DateTime _date = DateTime.now();
  bool _downloading = false;

  String get _label {
    if (_period == 'month') {
      return capitalize(DateFormat('MMMM y', 'es_MX').format(_date));
    }
    final start = _date.subtract(Duration(days: _date.weekday - 1));
    final end = start.add(const Duration(days: 6));
    return '${DateFormat('d MMM', 'es_MX').format(start)} – ${DateFormat('d MMM', 'es_MX').format(end)}';
  }

  bool get _canGoNext {
    final next = _period == 'month'
        ? DateTime(_date.year, _date.month + 1, 1)
        : _date.add(const Duration(days: 7));
    return !next.isAfter(DateTime.now());
  }

  void _move(int step) => setState(() {
    _date = _period == 'month'
        ? DateTime(_date.year, _date.month + step, 1)
        : _date.add(Duration(days: 7 * step));
  });

  Future<void> _download() async {
    setState(() => _downloading = true);
    await runAction(
      context,
      () => HistoryApi(widget.api).openReport(_period, _date),
    );
    if (mounted) setState(() => _downloading = false);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('Historial'),
      automaticallyImplyLeading: widget.showBack,
    ),
    body: AsyncBody<AttendanceStats>(
      key: ValueKey('$_period-${ymd(_date)}'),
      load: () => HistoryApi(widget.api).stats(_period, _date),
      builder: (context, stats, _) {
        final punctuality = stats.punctuality;
        final days = stats.days
            .where((d) => d.checkIn != null || d.status == 'absent')
            .toList()
            .reversed
            .toList();

        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            Center(
              child: SegmentedButton<String>(
                segments: const [
                  ButtonSegment(value: 'week', label: Text('Semana')),
                  ButtonSegment(value: 'month', label: Text('Mes')),
                ],
                selected: {_period},
                onSelectionChanged: (s) => setState(() {
                  _period = s.first;
                  _date = DateTime.now();
                }),
              ),
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                IconButton(
                  tooltip: 'Anterior',
                  onPressed: () => _move(-1),
                  icon: const Icon(Icons.chevron_left),
                ),
                Expanded(
                  child: Text(
                    _label,
                    textAlign: TextAlign.center,
                    style: const TextStyle(fontWeight: FontWeight.w700),
                  ),
                ),
                IconButton(
                  tooltip: 'Siguiente',
                  onPressed: _canGoNext ? () => _move(1) : null,
                  icon: const Icon(Icons.chevron_right),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                _Metric(
                  label: 'Puntuales',
                  value: stats.metric('on_time'),
                  color: StatusColors.onTime,
                ),
                const SizedBox(width: 8),
                _Metric(
                  label: 'Tardes',
                  value: stats.metric('lates'),
                  color: StatusColors.late,
                ),
                const SizedBox(width: 8),
                _Metric(
                  label: 'Faltas',
                  value: stats.metric('unjustified_absences'),
                  color: StatusColors.absent,
                ),
              ],
            ),
            const SizedBox(height: 16),
            SectionCard(
              child: Row(
                children: [
                  SizedBox.square(
                    dimension: 120,
                    child: Stack(
                      alignment: Alignment.center,
                      children: [
                        PieChart(
                          PieChartData(
                            startDegreeOffset: -90,
                            sectionsSpace: 0,
                            centerSpaceRadius: 44,
                            sections: [
                              PieChartSectionData(
                                value: punctuality ?? 0,
                                color: StatusColors.onTime,
                                radius: 14,
                                showTitle: false,
                              ),
                              PieChartSectionData(
                                value: 100 - (punctuality ?? 0),
                                color: Theme.of(context)
                                    .colorScheme
                                    .outlineVariant,
                                radius: 14,
                                showTitle: false,
                              ),
                            ],
                          ),
                        ),
                        Column(
                          mainAxisSize: MainAxisSize.min,
                          children: [
                            Text(
                              punctuality == null
                                  ? '—'
                                  : '${punctuality.round()}%',
                              style: const TextStyle(
                                fontSize: 24,
                                fontWeight: FontWeight.w800,
                              ),
                            ),
                            const Text(
                              'Puntualidad',
                              style: TextStyle(fontSize: 11),
                            ),
                          ],
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 16),
                  Expanded(
                    child: Text(
                      punctuality == null
                          ? 'Aún no hay registros en este periodo.'
                          : punctuality >= 90
                          ? '¡Excelente! Llevas ${punctuality.round()}% de llegadas puntuales. Sigue así.'
                          : 'Llevas ${punctuality.round()}% de llegadas puntuales. ¡Tú puedes mejorar!',
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 16),
            SectionCard(
              title: 'Registros',
              child: days.isEmpty
                  ? const Text('Sin registros.')
                  : Table(
                      columnWidths: const {
                        0: FlexColumnWidth(1.2),
                        1: FlexColumnWidth(),
                        2: FlexColumnWidth(),
                        3: FlexColumnWidth(1.3),
                      },
                      children: [
                        _header(context, const [
                          'Fecha',
                          'Entrada',
                          'Salida',
                          'Estado',
                        ]),
                        for (final d in days)
                          TableRow(
                            children: [
                              _cell(shortDate(d.date)),
                              _cell(d.checkIn ?? '—'),
                              _cell(d.checkOut ?? '—'),
                              Padding(
                                padding: const EdgeInsets.symmetric(
                                  vertical: 6,
                                ),
                                child: _statusBadge(d),
                              ),
                            ],
                          ),
                      ],
                    ),
            ),
            const SizedBox(height: 16),
            OutlinedButton.icon(
              onPressed: _downloading ? null : _download,
              icon: _downloading
                  ? const SizedBox.square(
                      dimension: 18,
                      child: CircularProgressIndicator(strokeWidth: 2),
                    )
                  : const Icon(Icons.picture_as_pdf_outlined),
              label: const Text('Descargar reporte PDF'),
            ),
          ],
        );
      },
    ),
  );

  TableRow _header(BuildContext context, List<String> labels) => TableRow(
    children: [
      for (final l in labels)
        Padding(
          padding: const EdgeInsets.only(bottom: 8),
          child: Text(
            l,
            style: TextStyle(
              color: Theme.of(context).colorScheme.outline,
              fontSize: 12,
              fontWeight: FontWeight.w600,
            ),
          ),
        ),
    ],
  );

  Widget _cell(String text) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 10),
    child: Text(text),
  );

  Widget _statusBadge(AttendanceDay d) => switch (d.status) {
    'on_time' => const StatusBadge('Puntual', StatusColors.onTime),
    'late' => StatusBadge(
      d.justified ? 'Justificado' : 'Tarde',
      d.justified ? StatusColors.excused : StatusColors.late,
    ),
    'absent' => StatusBadge(
      d.justified ? 'Justificada' : 'Falta',
      d.justified ? StatusColors.excused : StatusColors.absent,
    ),
    _ => StatusBadge(d.status, StatusColors.rest),
  };
}

class _Metric extends StatelessWidget {
  const _Metric({
    required this.label,
    required this.value,
    required this.color,
  });

  final String label;
  final int value;
  final Color color;

  @override
  Widget build(BuildContext context) => Expanded(
    child: Container(
      padding: const EdgeInsets.symmetric(vertical: 14),
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(16),
      ),
      child: Column(
        children: [
          Text(
            label,
            style: TextStyle(
              color: color,
              fontWeight: FontWeight.w600,
              fontSize: 12,
            ),
          ),
          const SizedBox(height: 4),
          Text(
            '$value',
            style: TextStyle(
              color: color,
              fontSize: 24,
              fontWeight: FontWeight.w800,
            ),
          ),
        ],
      ),
    ),
  );
}
