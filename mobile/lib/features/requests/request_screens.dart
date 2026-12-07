import 'package:flutter/material.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/api/api_client.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../history/history_api.dart';
import 'request_form_screen.dart';
import 'requests_api.dart';

/// Tabla "Mis solicitudes": fecha, días o tipo, y estado.
class RequestsTable extends StatelessWidget {
  const RequestsTable({super.key, required this.items, this.showType = false});

  final List<EmployeeRequestItem> items;
  final bool showType;

  @override
  Widget build(BuildContext context) {
    if (items.isEmpty) {
      return const Padding(
        padding: EdgeInsets.all(16),
        child: Text('Aún no tienes solicitudes.', textAlign: TextAlign.center),
      );
    }
    final outline = Theme.of(context).colorScheme.outline;

    return Column(
      children: [
        for (final item in items)
          Padding(
            padding: const EdgeInsets.symmetric(vertical: 8),
            child: Row(
              children: [
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        item.endsOn == null || item.endsOn == item.startsOn
                            ? shortDate(item.startsOn)
                            : '${shortDate(item.startsOn)} – ${shortDate(item.endsOn!)}',
                        style: const TextStyle(fontWeight: FontWeight.w600),
                      ),
                      Text(
                        showType
                            ? (requestTypeLabels[item.type] ?? item.type)
                            : item.reason.split('\n').first,
                        style: TextStyle(fontSize: 12, color: outline),
                        maxLines: 1,
                        overflow: TextOverflow.ellipsis,
                      ),
                      if (item.status == 'rejected' && item.reviewNotes != null)
                        Text(
                          'Motivo: ${item.reviewNotes}',
                          style: const TextStyle(
                            fontSize: 12,
                            color: StatusColors.absent,
                          ),
                        ),
                    ],
                  ),
                ),
                if (!showType && item.type == 'vacation')
                  Padding(
                    padding: const EdgeInsets.only(right: 12),
                    child: Text(
                      '${item.days} días',
                      style: TextStyle(color: outline),
                    ),
                  ),
                StatusBadge.request(item.status),
              ],
            ),
          ),
      ],
    );
  }
}

Future<bool> openRequestForm(
  BuildContext context,
  ApiClient api,
  List<String> types, {
  String title = 'Nueva solicitud',
  DateTime? date,
  int? recordId,
}) async =>
    await Navigator.of(context).push<bool>(
      MaterialPageRoute(
        builder: (_) => RequestFormScreen(
          api: api,
          types: types,
          title: title,
          initialDate: date,
          attendanceRecordId: recordId,
        ),
      ),
    ) ??
    false;

// ---------------------------------------------------------------------------
// 7. Vacaciones
// ---------------------------------------------------------------------------

class VacationsScreen extends StatefulWidget {
  const VacationsScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<VacationsScreen> createState() => _VacationsScreenState();
}

class _VacationsScreenState extends State<VacationsScreen> {
  DateTime _month = DateTime.now();
  int _version = 0;

  /// Días disponibles; null mientras carga. Con 0 no se muestra el botón de solicitar.
  int? _available;

  Future<(Map<String, dynamic>, List<EmployeeRequestItem>)> _load() async {
    final api = RequestsApi(widget.api);
    final results = await Future.wait([
      api.summary(),
      api.list(type: 'vacation'),
    ]);
    final vacation = (results[0] as Map<String, dynamic>)['vacation'] as Map?;
    if (mounted) {
      setState(() => _available = (vacation?['available'] as num?)?.toInt());
    }
    return (
      results[0] as Map<String, dynamic>,
      results[1] as List<EmployeeRequestItem>,
    );
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Vacaciones')),
    floatingActionButton: _available == 0
        ? null
        : FloatingActionButton(
            tooltip: 'Solicitar vacaciones',
            onPressed: () async {
              if (await openRequestForm(context, widget.api, [
                'vacation',
              ], title: 'Solicitar vacaciones')) {
                setState(() => _version++);
              }
            },
            child: const Icon(LucideIcons.plus),
          ),
    body: AsyncBody<(Map<String, dynamic>, List<EmployeeRequestItem>)>(
      key: ValueKey(_version),
      load: _load,
      builder: (context, data, _) {
        final (summary, requests) = data;
        final vacation =
            summary['vacation'] as Map<String, dynamic>? ?? const {};
        final byDay = <String, String>{};
        for (final r in requests.where((r) => r.status != 'rejected')) {
          for (
            var d = parseDay(r.startsOn);
            !d.isAfter(parseDay(r.endsOn ?? r.startsOn));
            d = d.add(const Duration(days: 1))
          ) {
            byDay[ymd(d)] = r.status;
          }
        }

        return ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
          children: [
            HeroCard(
              title: 'Días disponibles',
              value: '${vacation['available'] ?? 0} días',
              muted: (vacation['available'] ?? 0) == 0,
              subtitle: (vacation['available'] ?? 0) == 0
                  ? 'No tienes días disponibles. Consulta con RH. · ${vacation['pending'] ?? 0} en revisión'
                  : 'De ${vacation['entitled'] ?? 0} en tu año de servicio · ${vacation['pending'] ?? 0} en revisión',
            ),
            const SizedBox(height: 16),
            SectionCard(
              child: MonthCalendar(
                month: _month,
                onMonthChanged: (m) => setState(() => _month = m),
                styleFor: (day) => switch (byDay[ymd(day)]) {
                  'approved' => const CalendarDayStyle(
                    color: StatusColors.onTime,
                  ),
                  'pending' => const CalendarDayStyle(
                    color: StatusColors.pending,
                  ),
                  _ => null,
                },
                legend: const [
                  ('Aprobado', StatusColors.onTime),
                  ('Solicitado', StatusColors.pending),
                ],
              ),
            ),
            const SizedBox(height: 16),
            SectionCard(
              title: 'Mis solicitudes',
              child: RequestsTable(items: requests),
            ),
          ],
        );
      },
    ),
  );
}

/// Tarjeta con un dato grande (vacaciones, home office). Como los KPI del panel:
/// fondo blanco con borde y el color de la empresa solo en la cifra y la barra.
class HeroCard extends StatelessWidget {
  const HeroCard({
    super.key,
    required this.title,
    required this.value,
    this.subtitle,
    this.progress,
    this.muted = false,
  });

  final String title;
  final String value;
  final String? subtitle;
  final double? progress;

  /// Gris en vez del color de la marca: no hay nada disponible (sin cupo, 0 días).
  final bool muted;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final n = BrandColors.of(context).neutrals;
    final accent = muted ? n.muted : scheme.primary;
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.baseline,
              textBaseline: TextBaseline.alphabetic,
              children: [
                Expanded(
                  child: Text(
                    title,
                    style: TextStyle(
                      color: n.muted,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                ),
                Text(
                  value,
                  style: TextStyle(
                    color: accent,
                    fontSize: 26,
                    fontWeight: FontWeight.w800,
                    fontFeatures: const [FontFeature.tabularFigures()],
                  ),
                ),
              ],
            ),
            if (progress != null) ...[
              const SizedBox(height: 12),
              ClipRRect(
                borderRadius: BorderRadius.circular(8),
                child: LinearProgressIndicator(
                  value: progress,
                  minHeight: 8,
                  backgroundColor: n.key,
                  color: accent,
                ),
              ),
            ],
            if (subtitle != null) ...[
              const SizedBox(height: 8),
              Text(subtitle!, style: TextStyle(color: n.muted, fontSize: 12)),
            ],
          ],
        ),
      ),
    );
  }
}

// ---------------------------------------------------------------------------
// 9. Permisos
// ---------------------------------------------------------------------------

const leaveTypes = ['leave', 'leave_unpaid', 'late_arrival', 'early_departure'];

class LeavesScreen extends StatefulWidget {
  const LeavesScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<LeavesScreen> createState() => _LeavesScreenState();
}

class _LeavesScreenState extends State<LeavesScreen> {
  int _version = 0;

  Future<void> _new(String type) async {
    if (await openRequestForm(context, widget.api, [
      type,
    ], title: requestTypeLabels[type]!)) {
      setState(() => _version++);
    }
  }

  @override
  Widget build(BuildContext context) {
    const icons = {
      'leave': (LucideIcons.calendarCheck, StatusColors.onTime),
      'leave_unpaid': (LucideIcons.calendarX, StatusColors.absent),
      'late_arrival': (LucideIcons.clock, StatusColors.late),
      'early_departure': (LucideIcons.logOut, StatusColors.excused),
    };

    return Scaffold(
      appBar: AppBar(title: const Text('Permisos')),
      floatingActionButton: FloatingActionButton(
        tooltip: 'Nuevo permiso',
        onPressed: () async {
          if (await openRequestForm(
            context,
            widget.api,
            leaveTypes,
            title: 'Nuevo permiso',
          )) {
            setState(() => _version++);
          }
        },
        child: const Icon(LucideIcons.plus),
      ),
      body: AsyncBody<List<EmployeeRequestItem>>(
        key: ValueKey(_version),
        load: () async => (await RequestsApi(
          widget.api,
        ).list()).where((r) => leaveTypes.contains(r.type)).toList(),
        builder: (context, items, _) => ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
          children: [
            SectionCard(
              title: 'Tipos de permisos',
              child: Column(
                children: [
                  for (final type in leaveTypes)
                    ListTile(
                      contentPadding: EdgeInsets.zero,
                      leading: CircleAvatar(
                        backgroundColor: icons[type]!.$2.withValues(
                          alpha: 0.12,
                        ),
                        child: Icon(icons[type]!.$1, color: icons[type]!.$2),
                      ),
                      title: Text(requestTypeLabels[type]!),
                      trailing: const Icon(LucideIcons.chevronRight),
                      onTap: () => _new(type),
                    ),
                ],
              ),
            ),
            const SizedBox(height: 16),
            SectionCard(
              title: 'Mis solicitudes',
              child: RequestsTable(items: items, showType: true),
            ),
          ],
        ),
      ),
    );
  }
}

// ---------------------------------------------------------------------------
// 10. Justificaciones: faltas y retardos del mes para justificar
// ---------------------------------------------------------------------------

class JustificationsScreen extends StatefulWidget {
  const JustificationsScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<JustificationsScreen> createState() => _JustificationsScreenState();
}

class _JustificationsScreenState extends State<JustificationsScreen> {
  DateTime _month = DateTime.now();
  int _version = 0;

  Future<(List<AttendanceDay>, List<EmployeeRequestItem>)> _load() async {
    final results = await Future.wait([
      HistoryApi(widget.api).stats('month', _month),
      RequestsApi(widget.api).list(type: 'justification'),
    ]);
    return (
      (results[0] as AttendanceStats).days,
      results[1] as List<EmployeeRequestItem>,
    );
  }

  Future<void> _justify(AttendanceDay? day, DateTime date) async {
    if (day == null ||
        !(day.status == 'absent' || day.status == 'late') ||
        day.justified) {
      showMessage(
        context,
        'Toca un día con falta o retardo para justificarlo.',
      );
      return;
    }
    if (await openRequestForm(
      context,
      widget.api,
      ['justification'],
      title: 'Justificar ${day.status == 'late' ? 'retardo' : 'falta'}',
      date: date,
      recordId: day.checkInId,
    )) {
      setState(() => _version++);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Justificaciones')),
    body: AsyncBody<(List<AttendanceDay>, List<EmployeeRequestItem>)>(
      key: ValueKey('${ymd(_month)}-$_version'),
      load: _load,
      builder: (context, data, _) {
        final (days, requests) = data;
        final byDate = {for (final d in days) d.date: d};
        final pending = {
          for (final r in requests.where((r) => r.status == 'pending'))
            r.startsOn,
        };

        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            SectionCard(
              child: MonthCalendar(
                month: _month,
                canGoNext: DateTime(
                  _month.year,
                  _month.month + 1,
                ).isBefore(DateTime.now()),
                onMonthChanged: (m) => setState(() => _month = m),
                onDayTap: (date) => _justify(byDate[ymd(date)], date),
                styleFor: (date) {
                  final day = byDate[ymd(date)];
                  if (pending.contains(ymd(date))) {
                    return const CalendarDayStyle(color: StatusColors.pending);
                  }
                  return switch (day?.status) {
                    'absent' => CalendarDayStyle(
                      color: day!.justified
                          ? StatusColors.excused
                          : StatusColors.absent,
                    ),
                    'late' => CalendarDayStyle(
                      color: day!.justified
                          ? StatusColors.excused
                          : StatusColors.late,
                    ),
                    'on_time' => const CalendarDayStyle(
                      color: StatusColors.onTime,
                      filled: false,
                    ),
                    _ => null,
                  };
                },
                legend: const [
                  ('Falta', StatusColors.absent),
                  ('Retardo', StatusColors.late),
                  ('En revisión', StatusColors.pending),
                  ('Justificado', StatusColors.excused),
                ],
              ),
            ),
            const SizedBox(height: 8),
            Text(
              'Toca una falta o retardo para justificarlo.',
              textAlign: TextAlign.center,
              style: TextStyle(
                color: Theme.of(context).colorScheme.outline,
                fontSize: 12,
              ),
            ),
            const SizedBox(height: 16),
            SectionCard(
              title: 'Mis justificantes',
              child: RequestsTable(items: requests),
            ),
          ],
        );
      },
    ),
  );
}

// ---------------------------------------------------------------------------
// Pestaña "Solicitudes": todas las del empleado
// ---------------------------------------------------------------------------

class MyRequestsTab extends StatefulWidget {
  const MyRequestsTab({super.key, required this.api});

  final ApiClient api;

  @override
  State<MyRequestsTab> createState() => _MyRequestsTabState();
}

class _MyRequestsTabState extends State<MyRequestsTab> {
  String? _status;
  int _version = 0;

  /// Hoja inferior con los tipos agrupados; cada uno abre su formulario.
  Future<void> _newRequest() async {
    const groups = [
      ('Vacaciones', LucideIcons.palmtree, ['vacation']),
      ('Permiso', LucideIcons.clipboardList, leaveTypes),
      (
        'Justificar falta o retardo',
        LucideIcons.clipboardCheck,
        ['justification'],
      ),
      ('Home office', LucideIcons.house, ['home_office']),
    ];
    final picked = await showModalBottomSheet<(String, List<String>)>(
      context: context,
      showDragHandle: true,
      builder: (context) => SafeArea(
        child: Column(
          mainAxisSize: MainAxisSize.min,
          children: [
            for (final (label, icon, types) in groups)
              ListTile(
                leading: Icon(icon),
                title: Text(label),
                trailing: const Icon(LucideIcons.chevronRight),
                onTap: () => Navigator.pop(context, (label, types)),
              ),
            const SizedBox(height: 8),
          ],
        ),
      ),
    );
    if (picked == null || !mounted) return;
    if (await openRequestForm(
      context,
      widget.api,
      picked.$2,
      title: picked.$1,
    )) {
      setState(() => _version++);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    body: Column(
      children: [
        Padding(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 12),
          child: FilledButton.icon(
            onPressed: _newRequest,
            icon: const Icon(LucideIcons.plus),
            label: const Text('Nueva solicitud'),
          ),
        ),
        SingleChildScrollView(
          scrollDirection: Axis.horizontal,
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: Row(
            children: [
              for (final (value, label) in const [
                (null, 'Todas'),
                ('pending', 'En revisión'),
                ('approved', 'Aprobadas'),
                ('rejected', 'Rechazadas'),
              ])
                Padding(
                  padding: const EdgeInsets.only(right: 8),
                  child: ChoiceChip(
                    label: Text(label),
                    selected: _status == value,
                    onSelected: (_) => setState(() => _status = value),
                  ),
                ),
            ],
          ),
        ),
        Expanded(
          child: AsyncBody<List<EmployeeRequestItem>>(
            key: ValueKey('$_status-$_version'),
            load: () => RequestsApi(widget.api).list(status: _status),
            builder: (context, items, _) => ListView(
              padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
              children: [
                SectionCard(child: RequestsTable(items: items, showType: true)),
              ],
            ),
          ),
        ),
      ],
    ),
  );
}
