import 'package:flutter/material.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/api/api_client.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../requests/request_screens.dart';

/// 11. Home office, según cómo trabaja el empleado:
/// - presencial: su cupo del mes, los días que pidió y su estado;
/// - dual: qué días le toca oficina y cuáles casa;
/// - 100 % remoto: solo los días en que la empresa lo cita en oficina.
/// En todos se marcan los días especiales que declaró RH (p. ej. manifestación).
class HomeOfficeScreen extends StatefulWidget {
  const HomeOfficeScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<HomeOfficeScreen> createState() => _HomeOfficeScreenState();
}

class _HomeOfficeScreenState extends State<HomeOfficeScreen> {
  DateTime _month = DateTime(DateTime.now().year, DateTime.now().month, 1);
  int _version = 0;

  static const _home = Color(0xFF6366F1);
  static const _office = Color(0xFF0EA5E9);

  Future<Map<String, dynamic>> _load() async =>
      (await widget.api.get('me/home-office?month=${ymd(_month)}')).data
          as Map<String, dynamic>;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Home Office')),
    body: AsyncBody<Map<String, dynamic>>(
      key: ValueKey('${ymd(_month)}-$_version'),
      load: _load,
      builder: (context, data, _) {
        final mode = data['mode'] as String;
        final quota = data['quota'] as int? ?? 0;
        final used = data['used'] as int? ?? 0;
        final days = {
          for (final d in (data['days'] as List).cast<Map<String, dynamic>>())
            d['date'] as String: d,
        };
        final specials = (data['specials'] as List)
            .cast<Map<String, dynamic>>();
        final requests = (data['requests'] as List)
            .cast<Map<String, dynamic>>();
        final canRequest = mode == 'onsite' && quota > 0;

        return ListView(
          padding: const EdgeInsets.fromLTRB(16, 8, 16, 96),
          children: [
            switch (mode) {
              'remote' => const HeroCard(
                title: 'Trabajas 100 % desde casa',
                value: '',
                subtitle: 'Aquí verás los días en que la empresa te pida ir a la oficina.',
              ),
              'hybrid' => HeroCard(
                title: 'Esquema dual',
                value: _weekdays((data['weekdays'] as List).cast<int>()),
                subtitle:
                    'Esos días trabajas desde casa; el resto, en la oficina.',
              ),
              _ => HeroCard(
                title: 'Disponible este mes',
                value: quota == 0
                    ? 'Sin cupo'
                    : '${data['available']} de $quota días',
                muted: quota == 0,
                progress: quota == 0 ? null : used / quota,
                subtitle: quota == 0
                    ? 'Pide a RH que te asigne días de home office.'
                    : 'Usados o en revisión: $used',
              ),
            },
            const SizedBox(height: 16),
            SectionCard(
              child: MonthCalendar(
                month: _month,
                onMonthChanged: (m) => setState(() => _month = m),
                styleFor: (date) {
                  final day = days[ymd(date)];
                  if (day == null) return null;
                  if (day['requested'] == true) {
                    return const CalendarDayStyle(color: StatusColors.pending);
                  }
                  if (day['special'] != null) {
                    return CalendarDayStyle(
                      color: (day['special'] as Map)['mode'] == 'remote'
                          ? _home
                          : StatusColors.absent,
                    );
                  }
                  return switch (day['place']) {
                    // Remoto: solo importan los días de oficina (especiales); dual: ambos
                    'home' when mode != 'remote' => const CalendarDayStyle(
                      color: _home,
                    ),
                    'office' when mode == 'hybrid' => const CalendarDayStyle(
                      color: _office,
                      filled: false,
                    ),
                    'holiday' => const CalendarDayStyle(
                      color: StatusColors.rest,
                    ),
                    _ => null,
                  };
                },
                legend: [
                  if (mode != 'remote') ('Casa', _home),
                  if (mode == 'hybrid') ('Oficina', _office),
                  if (mode == 'onsite') ('En revisión', StatusColors.pending),
                  ('Te citan en oficina', StatusColors.absent),
                  ('Festivo', StatusColors.rest),
                ],
              ),
            ),
            if (specials.isNotEmpty) ...[
              const SizedBox(height: 16),
              SectionCard(
                title: 'Avisos de la empresa',
                child: Column(
                  children: [
                    for (final s in specials)
                      ListTile(
                        contentPadding: EdgeInsets.zero,
                        leading: Icon(
                          s['mode'] == 'remote'
                              ? LucideIcons.house
                              : LucideIcons.building2,
                          color: s['mode'] == 'remote'
                              ? _home
                              : StatusColors.absent,
                        ),
                        title: Text(
                          s['mode'] == 'remote'
                              ? 'Home office para todos'
                              : 'Debes ir a la oficina',
                        ),
                        subtitle: Text(
                          '${shortDate(s['date'] as String)} · ${s['reason']}',
                        ),
                      ),
                  ],
                ),
              ),
            ],
            if (mode == 'onsite') ...[
              const SizedBox(height: 16),
              SectionCard(
                title: 'Mis solicitudes',
                child: requests.isEmpty
                    ? const Text('Aún no has pedido días de home office.')
                    : Column(
                        children: [
                          for (final r in requests)
                            ListTile(
                              contentPadding: EdgeInsets.zero,
                              title: Text(
                                r['starts_on'] == r['ends_on']
                                    ? shortDate(r['starts_on'] as String)
                                    : '${shortDate(r['starts_on'] as String)} – ${shortDate(r['ends_on'] as String)}',
                              ),
                              subtitle: Text(
                                '${r['days']} día(s) · ${r['reason']}',
                                maxLines: 1,
                                overflow: TextOverflow.ellipsis,
                              ),
                              trailing: StatusBadge.request(
                                r['status'] as String,
                              ),
                            ),
                        ],
                      ),
              ),
              const SizedBox(height: 16),
              FilledButton.icon(
                onPressed: canRequest
                    ? () async {
                        if (await openRequestForm(context, widget.api, [
                          'home_office',
                        ], title: 'Solicitar home office')) {
                          setState(() => _version++);
                        }
                      }
                    : null,
                icon: const Icon(LucideIcons.plus),
                label: const Text('Solicitar home office'),
              ),
            ],
          ],
        );
      },
    ),
  );

  String _weekdays(List<int> days) {
    const names = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    return days.map((d) => names[d - 1]).join(', ');
  }
}
