import 'package:fl_chart/fl_chart.dart';
import 'package:flutter/material.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import 'dart:io';

import '../../core/api/api_client.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../requests/requests_api.dart';

// ---------------------------------------------------------------------------
// Aprobaciones: solicitudes del equipo que puede revisar (dueño, RH, gerente)
// ---------------------------------------------------------------------------

class ApprovalsScreen extends StatefulWidget {
  const ApprovalsScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<ApprovalsScreen> createState() => _ApprovalsScreenState();
}

class _ApprovalsScreenState extends State<ApprovalsScreen> {
  String _status = 'pending';
  int _version = 0;

  Future<void> _review(EmployeeRequestItem item, bool approve) async {
    String? notes;
    if (!approve) {
      final controller = TextEditingController();
      notes = await showDialog<String>(
        context: context,
        builder: (context) => AlertDialog(
          title: const Text('Rechazar solicitud'),
          content: TextField(
            controller: controller,
            autofocus: true,
            maxLength: 300,
            decoration: const InputDecoration(
              labelText: 'Motivo (lo verá el empleado)',
            ),
          ),
          actions: [
            TextButton(
              onPressed: () => Navigator.pop(context),
              child: const Text('Cancelar'),
            ),
            TextButton(
              onPressed: () => Navigator.pop(context, controller.text.trim()),
              child: const Text('Rechazar'),
            ),
          ],
        ),
      );
      if (notes == null) return;
    }
    if (!mounted) return;
    final ok = await runAction(
      context,
      () =>
          RequestsApi(widget.api)
              .review(item.id, approve: approve, notes: notes),
      success: approve ? 'Solicitud aprobada.' : 'Solicitud rechazada.',
    );
    if (ok) setState(() => _version++);
  }

  Future<void> _openAttachment(EmployeeRequestItem item) async {
    await runAction(context, () async {
      final bytes = await widget.api.download('requests/${item.id}/attachment');
      final dir = await getTemporaryDirectory();
      // El PDF empieza con %PDF; si no, es una imagen
      final isPdf =
          bytes.length > 4 && String.fromCharCodes(bytes.take(4)) == '%PDF';
      final file = File(
        '${dir.path}/adjunto-${item.id}.${isPdf ? 'pdf' : 'jpg'}',
      );
      await file.writeAsBytes(bytes, flush: true);
      await OpenFilex.open(file.path);
    });
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Aprobaciones')),
    body: Column(
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: SegmentedButton<String>(
            segments: const [
              ButtonSegment(value: 'pending', label: Text('Pendientes')),
              ButtonSegment(value: 'approved', label: Text('Aprobadas')),
              ButtonSegment(value: 'rejected', label: Text('Rechazadas')),
            ],
            selected: {_status},
            onSelectionChanged: (s) => setState(() => _status = s.first),
          ),
        ),
        Expanded(
          child: AsyncBody<List<EmployeeRequestItem>>(
            key: ValueKey('$_status-$_version'),
            load: () async =>
                (await RequestsApi(widget.api).list(status: _status))
                    .where((r) => _status != 'pending' || r.canReview)
                    .toList(),
            builder: (context, items, _) => items.isEmpty
                ? ListView(
                    children: const [
                      EmptyState(
                        icon: LucideIcons.inbox,
                        message: 'No hay solicitudes aquí.',
                      ),
                    ],
                  )
                : ListView.separated(
                    padding: const EdgeInsets.all(16),
                    itemCount: items.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 12),
                    itemBuilder: (context, i) {
                      final item = items[i];
                      return SectionCard(
                        title: item.employeeName ?? 'Empleado',
                        trailing: StatusBadge.request(item.status),
                        child: Column(
                          crossAxisAlignment: CrossAxisAlignment.start,
                          children: [
                            Text(
                              requestTypeLabels[item.type] ?? item.type,
                              style: const TextStyle(
                                fontWeight: FontWeight.w600,
                              ),
                            ),
                            Text(
                              [
                                item.endsOn == null ||
                                        item.endsOn == item.startsOn
                                    ? shortDate(item.startsOn)
                                    : '${shortDate(item.startsOn)} – ${shortDate(item.endsOn!)}',
                                if (item.expectedTime != null)
                                  item.expectedTime!.substring(0, 5),
                              ].join(' · '),
                            ),
                            const SizedBox(height: 6),
                            Text(item.reason),
                            if (item.attachmentUrl != null)
                              TextButton.icon(
                                onPressed: () => _openAttachment(item),
                                icon: const Icon(LucideIcons.paperclip),
                                label: const Text('Ver adjunto'),
                              ),
                            if (item.status == 'pending' && item.canReview) ...[
                              const SizedBox(height: 8),
                              Row(
                                children: [
                                  Expanded(
                                    child: OutlinedButton(
                                      onPressed: () => _review(item, false),
                                      style: OutlinedButton.styleFrom(
                                        foregroundColor: StatusColors.absent,
                                      ),
                                      child: const Text('Rechazar'),
                                    ),
                                  ),
                                  const SizedBox(width: 12),
                                  Expanded(
                                    child: FilledButton(
                                      onPressed: () => _review(item, true),
                                      style: FilledButton.styleFrom(
                                        backgroundColor: StatusColors.onTime,
                                        minimumSize: const Size.fromHeight(48),
                                      ),
                                      child: const Text('Aprobar'),
                                    ),
                                  ),
                                ],
                              ),
                            ],
                          ],
                        ),
                      );
                    },
                  ),
          ),
        ),
      ],
    ),
  );
}

// ---------------------------------------------------------------------------
// Equipo de hoy (GET dashboard → team)
// ---------------------------------------------------------------------------

Color teamStateColor(String state) => switch (state) {
  'on_time' => StatusColors.onTime,
  'late' || 'overdue' => StatusColors.late,
  'missing' => StatusColors.absent,
  'vacation' || 'leave' => StatusColors.excused,
  _ => StatusColors.rest,
};

class TeamScreen extends StatelessWidget {
  const TeamScreen({super.key, required this.api, this.embedded = false});

  final ApiClient api;

  /// Dentro del inicio (dueño o RH sin ficha): la barra superior es la del inicio.
  final bool embedded;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: embedded ? null : AppBar(title: const Text('Equipo de hoy')),
    body: AsyncBody<Map<String, dynamic>>(
      load: () async =>
          (await api.get('dashboard')).data as Map<String, dynamic>,
      builder: (context, data, _) {
        final team = data['team'] as Map<String, dynamic>? ?? const {};
        final labels = (team['labels'] as Map? ?? const {})
            .cast<String, dynamic>();
        final counts = (team['counts'] as Map? ?? const {})
            .cast<String, dynamic>();
        final people = (team['people'] as List? ?? const [])
            .cast<Map<String, dynamic>>();

        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            SectionCard(
              child: Row(
                children: [
                  Expanded(
                    child: _Big(
                      label: 'Registraron',
                      value:
                          '${team['registered'] ?? 0} / ${team['scheduled'] ?? 0}',
                    ),
                  ),
                  Expanded(
                    child: _Big(
                      label: 'En oficina ahora',
                      value: '${team['in_office_now'] ?? 0}',
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(height: 12),
            Wrap(
              spacing: 8,
              runSpacing: 8,
              children: [
                for (final entry in counts.entries.where(
                  (e) => (e.value as num) > 0,
                ))
                  StatusBadge(
                    '${labels[entry.key] ?? entry.key}: ${entry.value}',
                    teamStateColor(entry.key),
                  ),
              ],
            ),
            const SizedBox(height: 12),
            for (final person in people)
              Card(
                margin: const EdgeInsets.only(bottom: 8),
                child: ListTile(
                  leading: CircleAvatar(
                    backgroundColor: teamStateColor('${person['state']}')
                        .withValues(alpha: 0.15),
                    child: Text(
                      '${person['name']}'.trim().isEmpty
                          ? '?'
                          : '${person['name']}'.trim()[0],
                      style: TextStyle(
                        color: teamStateColor('${person['state']}'),
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ),
                  title: Text('${person['name']}'),
                  subtitle: Text(
                    [
                      person['office'],
                      person['area'],
                    ].whereType<String>().join(' · '),
                  ),
                  trailing: Column(
                    mainAxisAlignment: MainAxisAlignment.center,
                    crossAxisAlignment: CrossAxisAlignment.end,
                    children: [
                      StatusBadge(
                        '${labels[person['state']] ?? person['state']}',
                        teamStateColor('${person['state']}'),
                      ),
                      if (person['check_in'] != null)
                        Text(
                          '${person['check_in']}',
                          style: const TextStyle(fontSize: 12),
                        ),
                    ],
                  ),
                ),
              ),
          ],
        );
      },
    ),
  );
}

class _Big extends StatelessWidget {
  const _Big({required this.label, required this.value});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Column(
    children: [
      Text(
        value,
        style: TextStyle(
          fontSize: 24,
          fontWeight: FontWeight.w800,
          color: Theme.of(context).colorScheme.primary,
        ),
      ),
      Text(
        label,
        style: TextStyle(
          fontSize: 12,
          color: Theme.of(context).colorScheme.outline,
        ),
      ),
    ],
  );
}

// ---------------------------------------------------------------------------
// Gráficas (dueño y RH): por oficina del mes y entradas de los últimos 14 días
// ---------------------------------------------------------------------------

class ChartsScreen extends StatelessWidget {
  const ChartsScreen({super.key, required this.api});

  final ApiClient api;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Gráficas')),
    body: AsyncBody<(Map<String, dynamic>, Map<String, dynamic>)>(
      load: () async {
        final results = await Future.wait([
          api.get('dashboard/offices'),
          api.get('dashboard'),
        ]);
        return (
          results[0].data as Map<String, dynamic>,
          results[1].data as Map<String, dynamic>,
        );
      },
      builder: (context, data, _) {
        final (byOffice, dashboard) = data;
        final offices = (byOffice['offices'] as List)
            .cast<Map<String, dynamic>>();
        final series = (dashboard['series'] as List? ?? const [])
            .cast<Map<String, dynamic>>();
        final outline = Theme.of(context).colorScheme.outline;

        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            SectionCard(
              title: 'Este mes por oficina',
              child: Column(
                children: [
                  SizedBox(
                    height: 220,
                    child: BarChart(
                      BarChartData(
                        gridData: const FlGridData(show: false),
                        borderData: FlBorderData(show: false),
                        titlesData: FlTitlesData(
                          topTitles: const AxisTitles(),
                          rightTitles: const AxisTitles(),
                          leftTitles: const AxisTitles(
                            sideTitles: SideTitles(
                              showTitles: true,
                              reservedSize: 28,
                            ),
                          ),
                          bottomTitles: AxisTitles(
                            sideTitles: SideTitles(
                              showTitles: true,
                              reservedSize: 32,
                              getTitlesWidget: (value, _) => Padding(
                                padding: const EdgeInsets.only(top: 6),
                                child: Text(
                                  value.toInt() < offices.length
                                      ? '${offices[value.toInt()]['name']}'
                                            .split(' ')
                                            .last
                                      : '',
                                  style: TextStyle(
                                    fontSize: 10,
                                    color: outline,
                                  ),
                                ),
                              ),
                            ),
                          ),
                        ),
                        barGroups: [
                          for (var i = 0; i < offices.length; i++)
                            BarChartGroupData(
                              x: i,
                              barsSpace: 3,
                              barRods: [
                                BarChartRodData(
                                  toY: (offices[i]['on_time'] as num)
                                      .toDouble(),
                                  color: StatusColors.onTime,
                                  width: 10,
                                ),
                                BarChartRodData(
                                  toY: (offices[i]['lates'] as num).toDouble(),
                                  color: StatusColors.late,
                                  width: 10,
                                ),
                                BarChartRodData(
                                  toY: (offices[i]['absences'] as num)
                                      .toDouble(),
                                  color: StatusColors.absent,
                                  width: 10,
                                ),
                              ],
                            ),
                        ],
                      ),
                    ),
                  ),
                  const SizedBox(height: 8),
                  const Wrap(
                    spacing: 12,
                    children: [
                      StatusBadge('A tiempo', StatusColors.onTime),
                      StatusBadge('Retardos', StatusColors.late),
                      StatusBadge('Faltas', StatusColors.absent),
                    ],
                  ),
                  const SizedBox(height: 12),
                  for (final o in offices)
                    InfoRow(
                      '${o['name']} (${o['employees']})',
                      o['punctuality'] == null
                          ? '—'
                          : '${o['punctuality']}% puntual',
                    ),
                ],
              ),
            ),
            const SizedBox(height: 16),
            SectionCard(
              title: 'Entradas de los últimos 14 días',
              child: SizedBox(
                height: 200,
                child: LineChart(
                  LineChartData(
                    gridData: const FlGridData(show: false),
                    borderData: FlBorderData(show: false),
                    titlesData: FlTitlesData(
                      topTitles: const AxisTitles(),
                      rightTitles: const AxisTitles(),
                      leftTitles: const AxisTitles(
                        sideTitles: SideTitles(
                          showTitles: true,
                          reservedSize: 28,
                        ),
                      ),
                      bottomTitles: AxisTitles(
                        sideTitles: SideTitles(
                          showTitles: true,
                          interval: 3,
                          getTitlesWidget: (value, _) =>
                              value.toInt() < series.length
                              ? Text(
                                  '${series[value.toInt()]['day']}'.substring(
                                    8,
                                  ),
                                  style: TextStyle(
                                    fontSize: 10,
                                    color: outline,
                                  ),
                                )
                              : const SizedBox.shrink(),
                        ),
                      ),
                    ),
                    lineBarsData: [
                      for (final (key, color) in const [
                        ('on_time', StatusColors.onTime),
                        ('late', StatusColors.late),
                        ('absent', StatusColors.absent),
                      ])
                        LineChartBarData(
                          spots: [
                            for (var i = 0; i < series.length; i++)
                              FlSpot(
                                i.toDouble(),
                                (series[i][key] as num? ?? 0).toDouble(),
                              ),
                          ],
                          color: color,
                          isCurved: true,
                          barWidth: 3,
                          dotData: const FlDotData(show: false),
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
