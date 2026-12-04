import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import 'package:intl/intl.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/api/api_client.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../auth/session_controller.dart';
import '../events/events_screen.dart';
import '../history/history_api.dart';
import '../requests/request_screens.dart';
import '../requests/requests_api.dart';

const _weekdayNames = [
  'Lunes',
  'Martes',
  'Miércoles',
  'Jueves',
  'Viernes',
  'Sábado',
  'Domingo',
];

/// "1,2,3,4,5" → "Lunes a Viernes"; si no son seguidos, la lista.
String workdaysLabel(List<int> days) {
  if (days.isEmpty) return '—';
  final sorted = [...days]..sort();
  final consecutive = sorted.last - sorted.first + 1 == sorted.length;
  return consecutive && sorted.length > 2
      ? '${_weekdayNames[sorted.first - 1]} a ${_weekdayNames[sorted.last - 1]}'
      : sorted.map((d) => _weekdayNames[d - 1].substring(0, 3)).join(', ');
}

/// Pestaña Perfil: quién eres y, en secciones que solo aparecen si aplican,
/// cómo vas este mes, tus vacaciones, home office, bonos y próximo evento.
/// Cada sección carga sola; si falla o no aplica, no se muestra.
class ProfileScreen extends StatefulWidget {
  const ProfileScreen({super.key, required this.session});

  final SessionController session;

  @override
  State<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends State<ProfileScreen> {
  int _version = 0;

  ApiClient get _api => widget.session.api;

  Future<void> _changePhoto() async {
    final photo = await ImagePicker().pickImage(
      source: ImageSource.gallery,
      maxWidth: 800,
      imageQuality: 80,
    );
    if (photo == null || !mounted) return;
    final ok = await runAction(context, () async {
      await _api.post(
        'me/avatar',
        FormData.fromMap({
          'photo': await MultipartFile.fromFile(
            photo.path,
            filename: photo.name,
          ),
        }),
      );
      await widget.session.refreshUser();
    }, success: 'Foto actualizada.');
    if (ok) setState(() => _version++);
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.session.user!;
    final scheme = Theme.of(context).colorScheme;

    return RefreshIndicator(
      onRefresh: () async => setState(() => _version++),
      child: ListView(
        key: ValueKey(_version),
        padding: const EdgeInsets.fromLTRB(20, 8, 20, 32),
        children: [
          // Encabezado sin tarjeta: avatar cuadrado, nombre grande y empresa
          Row(
            children: [
              Stack(
                clipBehavior: Clip.none,
                children: [
                  UserAvatar(
                    api: _api,
                    name: user.name,
                    url: user.avatarUrl,
                    radius: 32,
                    square: true,
                  ),
                  Positioned(
                    right: -6,
                    bottom: -6,
                    child: Tooltip(
                      message: 'Cambiar foto',
                      child: Material(
                        color: scheme.surface,
                        shape: RoundedRectangleBorder(
                          borderRadius: BorderRadius.circular(8),
                          side: BorderSide(color: scheme.outlineVariant),
                        ),
                        child: InkWell(
                          borderRadius: BorderRadius.circular(8),
                          onTap: _changePhoto,
                          child: const SizedBox.square(
                            dimension: 28,
                            child: Icon(LucideIcons.camera, size: 14),
                          ),
                        ),
                      ),
                    ),
                  ),
                ],
              ),
              const SizedBox(width: 16),
              Expanded(
                child: Column(
                  crossAxisAlignment: CrossAxisAlignment.start,
                  children: [
                    Text(
                      user.name,
                      style: const TextStyle(
                        fontSize: 20,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                    Text(
                      user.email,
                      style: TextStyle(color: scheme.outline, fontSize: 13),
                    ),
                    Text(
                      user.companyName,
                      style: TextStyle(color: scheme.outline, fontSize: 13),
                    ),
                  ],
                ),
              ),
            ],
          ),
          if (user.employee != null) ...[
            _MonthSection(api: _api),
            _VacationSection(api: _api),
            _HomeOfficeSection(api: _api),
            if (user.bonusesEnabled) _BonusSection(api: _api),
            _EventSection(api: _api),
          ],
          const _Label('Cuenta'),
          Card(
            clipBehavior: Clip.antiAlias,
            child: Column(
              children: _withDividers([
                if (user.employee != null) ...[
                  _Action(
                    icon: LucideIcons.idCard,
                    label: 'Mis datos',
                    subtitle: 'Puesto, turno y oficina',
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) => MyDataScreen(session: widget.session),
                      ),
                    ),
                  ),
                  _Action(
                    icon: LucideIcons.rectangleEllipsis,
                    label: 'Cambiar PIN',
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) =>
                            ChangePinScreen(session: widget.session),
                      ),
                    ),
                  ),
                ],
                _Action(
                  icon: LucideIcons.pencil,
                  label: 'Editar perfil',
                  onTap: () async {
                    final profile =
                        (await _api.get('me/profile')).data
                            as Map<String, dynamic>;
                    if (!context.mounted) return;
                    final changed = await Navigator.of(context).push<bool>(
                      MaterialPageRoute(
                        builder: (_) => EditProfileScreen(
                          session: widget.session,
                          profile: profile,
                        ),
                      ),
                    );
                    if (changed ?? false) setState(() => _version++);
                  },
                ),
                _Action(
                  icon: LucideIcons.settings,
                  label: 'Configuración',
                  onTap: () => context.push('/settings'),
                ),
                _Action(
                  icon: LucideIcons.logOut,
                  label: 'Cerrar sesión',
                  danger: true,
                  onTap: () => confirmLogout(context, widget.session),
                ),
              ]),
            ),
          ),
        ],
      ),
    );
  }
}

// ---------------------------------------------------------------------------
// Piezas de las secciones
// ---------------------------------------------------------------------------

/// Título de sección: pequeño, gris y en mayúsculas.
class _Label extends StatelessWidget {
  const _Label(this.text);

  final String text;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.fromLTRB(0, 26, 0, 10),
    child: Text(
      text.toUpperCase(),
      style: TextStyle(
        fontSize: 13,
        fontWeight: FontWeight.w600,
        letterSpacing: 0.3,
        color: Theme.of(context).colorScheme.outline,
      ),
    ),
  );
}

/// Fila de la tarjeta Cuenta: icono en caja, texto y flecha; separadas por línea.
class _Action extends StatelessWidget {
  const _Action({
    required this.icon,
    required this.label,
    required this.onTap,
    this.subtitle,
    this.danger = false,
  });

  final IconData icon;
  final String label;
  final String? subtitle;
  final VoidCallback onTap;
  final bool danger;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final n = BrandColors.of(context).neutrals;
    final color = danger ? StatusColors.absent : scheme.onSurface;

    return InkWell(
      onTap: onTap,
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Row(
          children: [
            Container(
              width: 36,
              height: 36,
              decoration: BoxDecoration(
                color: danger
                    ? StatusColors.absent.withValues(alpha: 0.1)
                    : n.key,
                borderRadius: BorderRadius.circular(Radii.control),
              ),
              child: Icon(icon, size: 18, color: color),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    label,
                    style: TextStyle(
                      fontSize: 15,
                      fontWeight: FontWeight.w600,
                      color: color,
                    ),
                  ),
                  if (subtitle != null)
                    Text(
                      subtitle!,
                      style: TextStyle(fontSize: 13, color: n.muted),
                    ),
                ],
              ),
            ),
            if (!danger)
              Icon(LucideIcons.chevronRight, size: 18, color: n.muted),
          ],
        ),
      ),
    );
  }
}

/// Filas separadas por una línea fina.
List<Widget> _withDividers(List<Widget> rows) => [
  for (final (i, row) in rows.indexed) ...[if (i > 0) const Divider(), row],
];

/// Sección que carga sus datos y se oculta si falla o si [build] devuelve null (no aplica).
class _Section<T> extends StatefulWidget {
  const _Section({
    required this.title,
    required this.load,
    required this.build,
    this.action,
    this.padding = const EdgeInsets.all(16),
    this.skeletonHeight = 48,
  });

  final String title;

  /// Alto aproximado del contenido, para que la tarjeta no salte al llegar los datos.
  final double skeletonHeight;
  final EdgeInsets padding;
  final Future<T> Function() load;
  final Widget? Function(BuildContext context, T data) build;

  /// Texto y ruta del enlace a la derecha del título ("Ver historial").
  final (String, String)? action;

  @override
  State<_Section<T>> createState() => _SectionState<T>();
}

class _SectionState<T> extends State<_Section<T>>
    with AutomaticKeepAliveClientMixin {
  // Tope propio: Dio puede tardar hasta 45 s en rendirse; al vencer la sección se oculta
  late final Future<T> _future = widget.load().timeout(
    const Duration(seconds: 12),
  );

  // Sin esto el ListView la desecha al salir de pantalla y vuelve a pedirla al regresar
  @override
  bool get wantKeepAlive => true;

  @override
  Widget build(BuildContext context) {
    super.build(context);
    return _content(context);
  }

  Widget _content(BuildContext context) => FutureBuilder<T>(
    future: _future,
    builder: (context, snapshot) {
      final loading = snapshot.connectionState != ConnectionState.done;
      // Error o timeout: se oculta en vez de quedarse cargando
      if (!loading && !snapshot.hasData) return const SizedBox.shrink();
      final body = loading
          ? _Skeleton(height: widget.skeletonHeight)
          : widget.build(context, snapshot.data as T);
      if (body == null) return const SizedBox.shrink();
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            crossAxisAlignment: CrossAxisAlignment.end,
            children: [
              Expanded(child: _Label(widget.title)),
              if (widget.action != null)
                Padding(
                  padding: const EdgeInsets.only(bottom: 2),
                  child: TextButton.icon(
                    style: TextButton.styleFrom(
                      visualDensity: VisualDensity.compact,
                      padding: const EdgeInsets.symmetric(horizontal: 6),
                      textStyle: const TextStyle(
                        fontFamily: 'Outfit',
                        fontSize: 13,
                        fontWeight: FontWeight.w600,
                      ),
                    ),
                    iconAlignment: IconAlignment.end,
                    onPressed: () => context.push(widget.action!.$2),
                    icon: const Icon(LucideIcons.arrowRight, size: 15),
                    label: Text(widget.action!.$1),
                  ),
                ),
            ],
          ),
          Card(
            clipBehavior: Clip.antiAlias,
            child: Padding(
              padding: loading ? const EdgeInsets.all(16) : widget.padding,
              child: body,
            ),
          ),
        ],
      );
    },
  );
}

/// Bloque gris que pulsa mientras carga una sección.
class _Skeleton extends StatefulWidget {
  const _Skeleton({required this.height});

  final double height;

  @override
  State<_Skeleton> createState() => _SkeletonState();
}

class _SkeletonState extends State<_Skeleton>
    with SingleTickerProviderStateMixin {
  late final _pulse = AnimationController(
    vsync: this,
    duration: const Duration(milliseconds: 900),
    lowerBound: 0.4,
  )..repeat(reverse: true);

  @override
  void dispose() {
    _pulse.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => FadeTransition(
    opacity: _pulse,
    child: Container(
      height: widget.height,
      decoration: BoxDecoration(
        color: BrandColors.of(context).neutrals.line,
        borderRadius: BorderRadius.circular(Radii.control),
      ),
    ),
  );
}

class _MonthSection extends StatelessWidget {
  const _MonthSection({required this.api});

  final ApiClient api;

  @override
  Widget build(BuildContext context) => _Section<AttendanceStats>(
    title: DateFormat('MMMM', 'es_MX').format(DateTime.now()),
    action: ('Ver historial', '/history'),
    padding: EdgeInsets.zero,
    skeletonHeight: 140,
    load: () => HistoryApi(api).stats('month', DateTime.now()),
    build: (context, stats) {
      final scheme = Theme.of(context).colorScheme;
      final n = BrandColors.of(context).neutrals;
      final attendance = stats.attendance;
      final absences = stats.metric('unjustified_absences');
      final lates = stats.metric('lates');
      final ring = absences > 0 ? StatusColors.absent : StatusColors.onTime;

      Widget stat(
        String label,
        String value,
        Color color, {
        bool first = false,
      }) => Expanded(
        child: Container(
          padding: const EdgeInsets.fromLTRB(14, 14, 14, 12),
          decoration: BoxDecoration(
            border: first ? null : Border(left: BorderSide(color: n.line)),
          ),
          child: Column(
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(
                value,
                style: TextStyle(
                  fontSize: 30,
                  height: 1.1,
                  fontWeight: FontWeight.w700,
                  letterSpacing: -0.5,
                  color: color,
                  fontFeatures: const [FontFeature.tabularFigures()],
                ),
              ),
              Text(
                label,
                style: TextStyle(
                  fontSize: 12,
                  fontWeight: FontWeight.w500,
                  color: n.muted,
                ),
              ),
            ],
          ),
        ),
      );

      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          IntrinsicHeight(
            child: Row(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                stat(
                  'Asistencia',
                  attendance == null ? '—' : '${attendance.round()}%',
                  attendance == null ? scheme.onSurface : ring,
                  first: true,
                ),
                stat(
                  'Retardos',
                  '$lates',
                  lates > 0 ? StatusColors.late : scheme.onSurface,
                ),
                stat(
                  'Faltas',
                  '$absences',
                  absences > 0 ? StatusColors.absent : scheme.onSurface,
                ),
              ],
            ),
          ),
          Padding(
            padding: const EdgeInsets.fromLTRB(14, 0, 14, 14),
            child: ClipRRect(
              borderRadius: BorderRadius.circular(2),
              child: LinearProgressIndicator(
                value: (attendance ?? 0) / 100,
                minHeight: 4,
                color: ring,
                backgroundColor: n.line,
              ),
            ),
          ),
          if (absences > 0 || lates > 0)
            Container(
              padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
              decoration: BoxDecoration(
                border: Border(top: BorderSide(color: n.line)),
              ),
              child: Row(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Icon(
                    LucideIcons.circleAlert,
                    size: 18,
                    color: absences > 0
                        ? StatusColors.absent
                        : StatusColors.late,
                  ),
                  const SizedBox(width: 10),
                  Expanded(
                    child: Text(
                      stats.attendanceMessage,
                      style: const TextStyle(fontSize: 13, height: 1.4),
                    ),
                  ),
                ],
              ),
            ),
        ],
      );
    },
  );
}

class _VacationSection extends StatelessWidget {
  const _VacationSection({required this.api});

  final ApiClient api;

  @override
  Widget build(BuildContext context) => _Section<Map<String, dynamic>>(
    title: 'Vacaciones',
    action: ('Ver', '/vacations'),
    skeletonHeight: 84,
    load: () => RequestsApi(api).summary(),
    build: (context, summary) {
      final vacation = summary['vacation'] as Map<String, dynamic>?;
      if (vacation == null) return null;
      final entitled = (vacation['entitled'] as num?)?.toInt() ?? 0;
      final available = (vacation['available'] as num?)?.toInt() ?? 0;
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text.rich(
            TextSpan(
              children: [
                TextSpan(
                  text: '$available',
                  style: TextStyle(
                    fontSize: 28,
                    fontWeight: FontWeight.w700,
                    color: available == 0
                        ? Theme.of(context).colorScheme.outline
                        : null,
                  ),
                ),
                TextSpan(
                  text: entitled == 0
                      ? '  días disponibles'
                      : '  de $entitled días disponibles',
                  style: TextStyle(
                    fontSize: 13,
                    color: Theme.of(context).colorScheme.outline,
                  ),
                ),
              ],
            ),
          ),
          if (entitled > 0) ...[
            const SizedBox(height: 8),
            LinearProgressIndicator(value: available / entitled, minHeight: 4),
          ],
          const SizedBox(height: 12),
          if (available == 0)
            Text(
              'No tienes días disponibles. Consulta con RH.',
              style: TextStyle(
                fontSize: 13,
                color: Theme.of(context).colorScheme.outline,
              ),
            )
          else
            OutlinedButton(
              onPressed: () => openRequestForm(context, api, [
                'vacation',
              ], title: 'Solicitar vacaciones'),
              child: const Text('Solicitar vacaciones'),
            ),
        ],
      );
    },
  );
}

class _HomeOfficeSection extends StatelessWidget {
  const _HomeOfficeSection({required this.api});

  final ApiClient api;

  @override
  Widget build(BuildContext context) => _Section<Map<String, dynamic>>(
    title: 'Home office',
    action: ('Ver', '/home-office'),
    load: () async =>
        (await api.get('me/home-office')).data as Map<String, dynamic>,
    build: (context, data) {
      final mode = data['mode'] as String;
      final quota = (data['quota'] as num?)?.toInt() ?? 0;
      final specials = data['specials'] as List? ?? const [];
      // Presencial sin cupo ni días especiales: no hay nada que mostrar
      if (mode == 'onsite' && quota == 0 && specials.isEmpty) return null;
      const names = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
      final text = switch (mode) {
        'remote' => 'Trabajas 100 % desde casa',
        'hybrid' =>
          'Dual: en casa ${(data['weekdays'] as List).map((d) => names[(d as num).toInt() - 1]).join(', ')}',
        _ =>
          quota == 0
              ? 'Sin cupo este mes'
              : '${data['available']} de $quota días disponibles este mes',
      };
      return Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Text(text, style: const TextStyle(fontWeight: FontWeight.w600)),
          if (specials.isNotEmpty)
            Text(
              '${specials.length} aviso(s) de la empresa este mes',
              style: TextStyle(
                fontSize: 12,
                color: Theme.of(context).colorScheme.outline,
              ),
            ),
        ],
      );
    },
  );
}

class _BonusSection extends StatelessWidget {
  const _BonusSection({required this.api});

  final ApiClient api;

  @override
  Widget build(BuildContext context) => _Section<List>(
    title: 'Bonos',
    action: ('Ver todos', '/bonuses'),
    load: () async =>
        ((await api.get('me/bonus-progress')).data as Map)['rules'] as List? ??
        const [],
    build: (context, rules) {
      // Solo los bonos que RH marcó como visibles para empleados
      if (rules.isEmpty) return null;
      final first = rules.first as Map;
      final (label, color) = switch (first['status']) {
        'on_track' => ('Vas en camino', StatusColors.onTime),
        'lost' => ('No otorgado este periodo', StatusColors.absent),
        'no_data' => ('Sin datos aún', StatusColors.rest),
        'not_eligible' => ('No aplica', StatusColors.rest),
        _ => ('En curso', StatusColors.pending),
      };
      return Row(
        children: [
          Expanded(
            child: Text(
              '${first['name']}',
              style: const TextStyle(fontWeight: FontWeight.w600),
            ),
          ),
          StatusBadge(label, color),
        ],
      );
    },
  );
}

class _EventSection extends StatelessWidget {
  const _EventSection({required this.api});

  final ApiClient api;

  @override
  Widget build(BuildContext context) => _Section<List>(
    title: 'Próximo evento',
    action: ('Ver eventos', '/events'),
    skeletonHeight: 52,
    load: () async =>
        ((await api.get('my-events')).data as Map)['data'] as List? ?? const [],
    build: (context, events) {
      final next = events
          .cast<Map<String, dynamic>>()
          .where((e) => e['is_past'] != true)
          .firstOrNull;
      if (next == null) return null;
      final starts = DateTime.parse(next['starts_at'] as String).toLocal();
      final n = BrandColors.of(context).neutrals;
      final (label, color) = switch (next['response']) {
        'going' => ('Asistirás', StatusColors.onTime),
        'not_going' => ('No asistirás', StatusColors.rest),
        _ => ('Confirma', StatusColors.pending),
      };
      return InkWell(
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute(
            builder: (_) => EventDetailScreen(api: api, event: next),
          ),
        ),
        child: Row(
          children: [
            Container(
              width: 48,
              height: 52,
              decoration: BoxDecoration(
                borderRadius: BorderRadius.circular(Radii.control),
                border: Border.all(color: n.line),
              ),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Text(
                    '${starts.day}',
                    style: const TextStyle(
                      fontSize: 20,
                      height: 1,
                      fontWeight: FontWeight.w700,
                    ),
                  ),
                  Text(
                    DateFormat(
                      'MMM',
                      'es_MX',
                    ).format(starts).replaceAll('.', '').toUpperCase(),
                    style: const TextStyle(
                      fontSize: 10,
                      fontWeight: FontWeight.w600,
                      letterSpacing: 0.5,
                      color: StatusColors.absent,
                    ),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 12),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    '${next['title']}',
                    style: const TextStyle(
                      fontSize: 15,
                      fontWeight: FontWeight.w600,
                    ),
                  ),
                  Text(
                    [
                      capitalize(DateFormat('EEEE', 'es_MX').format(starts)),
                      DateFormat('HH:mm').format(starts),
                      if (next['location'] != null) '${next['location']}',
                    ].join(' · '),
                    style: TextStyle(fontSize: 13, color: n.muted),
                  ),
                ],
              ),
            ),
            const SizedBox(width: 8),
            StatusBadge(label, color),
          ],
        ),
      );
    },
  );
}

/// Mis datos: puesto, turno, horario, días, oficina y código.
class MyDataScreen extends StatelessWidget {
  const MyDataScreen({super.key, required this.session});

  final SessionController session;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Mis datos')),
    body: AsyncBody<(Map<String, dynamic>, Map<String, dynamic>)>(
      load: () async {
        final results = await Future.wait([
          session.api.get('me/summary'),
          session.api.get('me/profile'),
        ]);
        return (
          results[0].data as Map<String, dynamic>,
          results[1].data as Map<String, dynamic>,
        );
      },
      builder: (context, data, _) {
        final (summary, profile) = data;
        final shift = summary['shift'] as Map<String, dynamic>?;
        final user = session.user!;
        return ListView(
          padding: const EdgeInsets.all(20),
          children: [
            SectionCard(
              child: Column(
                children: [
                  if (profile['position'] != null)
                    InfoRow('Puesto', '${profile['position']}'),
                  if (user.employee?.employeeCode != null)
                    InfoRow('Código de empleado', user.employee!.employeeCode!),
                  if (summary['area'] != null)
                    InfoRow('Área', '${summary['area']}'),
                  if (shift != null) InfoRow('Turno', '${shift['name']}'),
                  if (shift != null)
                    InfoRow(
                      'Horario',
                      '${'${shift['starts_at']}'.substring(0, 5)} – ${'${shift['ends_at']}'.substring(0, 5)}',
                    ),
                  if (shift != null)
                    InfoRow(
                      'Días laborales',
                      workdaysLabel(
                        (shift['weekdays'] as List)
                            .map((d) => (d as num).toInt())
                            .toList(),
                      ),
                    ),
                  if (summary['office'] != null)
                    InfoRow('Oficina', '${summary['office']}'),
                  InfoRow('Rol', user.roleLabel),
                ],
              ),
            ),
          ],
        );
      },
    ),
  );
}

Future<void> confirmLogout(
  BuildContext context,
  SessionController session,
) async {
  final ok = await showDialog<bool>(
    context: context,
    builder: (context) => AlertDialog(
      title: const Text('¿Cerrar sesión?'),
      content: const Text(
        'Tendrás que volver a entrar con tu correo y contraseña.',
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(context, false),
          child: const Text('Cancelar'),
        ),
        TextButton(
          onPressed: () => Navigator.pop(context, true),
          child: const Text('Cerrar sesión'),
        ),
      ],
    ),
  );
  if (ok ?? false) await session.logout();
}

class ChangePinScreen extends StatefulWidget {
  const ChangePinScreen({super.key, required this.session});

  final SessionController session;

  @override
  State<ChangePinScreen> createState() => _ChangePinScreenState();
}

class _ChangePinScreenState extends State<ChangePinScreen> {
  final _form = GlobalKey<FormState>();
  final _password = TextEditingController();
  final _pin = TextEditingController();
  final _confirm = TextEditingController();
  bool _sending = false;

  @override
  void dispose() {
    _password.dispose();
    _pin.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _sending = true);
    final ok = await runAction(
      context,
      () => widget.session.api.put('me/pin', {
        'current_password': _password.text,
        'pin': _pin.text,
        'pin_confirmation': _confirm.text,
      }),
      success: 'PIN actualizado.',
    );
    if (!mounted) return;
    setState(() => _sending = false);
    if (ok) Navigator.pop(context);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Cambiar PIN')),
    body: Form(
      key: _form,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          TextFormField(
            controller: _password,
            obscureText: true,
            decoration: const InputDecoration(labelText: 'Contraseña actual'),
            validator: (v) =>
                (v ?? '').isEmpty ? 'Escribe tu contraseña.' : null,
          ),
          const SizedBox(height: 16),
          TextFormField(
            controller: _pin,
            obscureText: true,
            keyboardType: TextInputType.number,
            maxLength: 6,
            decoration: const InputDecoration(
              labelText: 'PIN nuevo (6 dígitos)',
            ),
            validator: (v) => RegExp(r'^\d{6}$').hasMatch(v ?? '')
                ? null
                : 'El PIN son 6 dígitos.',
          ),
          TextFormField(
            controller: _confirm,
            obscureText: true,
            keyboardType: TextInputType.number,
            maxLength: 6,
            decoration: const InputDecoration(labelText: 'Confirma el PIN'),
            validator: (v) => v == _pin.text ? null : 'Los PIN no coinciden.',
          ),
          const SizedBox(height: 16),
          FilledButton(
            onPressed: _sending ? null : _save,
            child: const Text('Guardar'),
          ),
        ],
      ),
    ),
  );
}

class EditProfileScreen extends StatefulWidget {
  const EditProfileScreen({
    super.key,
    required this.session,
    required this.profile,
  });

  final SessionController session;
  final Map<String, dynamic> profile;

  @override
  State<EditProfileScreen> createState() => _EditProfileScreenState();
}

class _EditProfileScreenState extends State<EditProfileScreen> {
  final _form = GlobalKey<FormState>();
  late final bool _isEmployee = widget.profile['linked_employee'] == true;
  late final _first = TextEditingController(
    text: widget.profile['first_name'] as String? ?? '',
  );
  late final _last = TextEditingController(
    text: widget.profile['last_name'] as String? ?? '',
  );
  late final _name = TextEditingController(
    text: widget.profile['name'] as String? ?? '',
  );
  late final _phone = TextEditingController(
    text: widget.profile['phone'] as String? ?? '',
  );
  late final _email = TextEditingController(
    text: widget.profile['email'] as String? ?? '',
  );
  final _password = TextEditingController();
  bool _sending = false;

  bool get _emailChanged =>
      _email.text.trim().toLowerCase() !=
      '${widget.profile['email']}'.toLowerCase();

  Future<void> _save() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _sending = true);
    final ok = await runAction(context, () async {
      await widget.session.api.put('me/profile', {
        if (_isEmployee) ...{
          'first_name': _first.text.trim(),
          'last_name': _last.text.trim(),
          'phone': _phone.text.trim(),
        } else
          'name': _name.text.trim(),
        'email': _email.text.trim(),
        if (_emailChanged) 'current_password': _password.text,
      });
      await widget.session.refreshUser();
    }, success: 'Perfil actualizado.');
    if (!mounted) return;
    setState(() => _sending = false);
    if (ok) Navigator.pop(context, true);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Editar perfil')),
    body: Form(
      key: _form,
      child: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_isEmployee) ...[
            TextFormField(
              controller: _first,
              decoration: const InputDecoration(labelText: 'Nombre(s)'),
              validator: _required,
            ),
            const SizedBox(height: 16),
            TextFormField(
              controller: _last,
              decoration: const InputDecoration(labelText: 'Apellidos'),
              validator: _required,
            ),
            const SizedBox(height: 16),
            TextFormField(
              controller: _phone,
              keyboardType: TextInputType.phone,
              decoration: const InputDecoration(labelText: 'Teléfono'),
            ),
          ] else
            TextFormField(
              controller: _name,
              decoration: const InputDecoration(labelText: 'Nombre'),
              validator: _required,
            ),
          const SizedBox(height: 16),
          TextFormField(
            controller: _email,
            keyboardType: TextInputType.emailAddress,
            decoration: const InputDecoration(labelText: 'Correo electrónico'),
            onChanged: (_) => setState(() {}),
            validator: _required,
          ),
          if (_emailChanged) ...[
            const SizedBox(height: 16),
            TextFormField(
              controller: _password,
              obscureText: true,
              decoration: const InputDecoration(
                labelText: 'Contraseña actual',
                helperText: 'Para cambiar tu correo de acceso.',
              ),
              validator: _required,
            ),
          ],
          const SizedBox(height: 24),
          FilledButton(
            onPressed: _sending ? null : _save,
            child: const Text('Guardar'),
          ),
        ],
      ),
    ),
  );

  String? _required(String? v) =>
      (v ?? '').trim().isEmpty ? 'Este campo es obligatorio.' : null;
}
