import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:image_picker/image_picker.dart';

import 'package:intl/intl.dart';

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
        padding: const EdgeInsets.fromLTRB(16, 8, 16, 32),
        children: [
          // Encabezado compacto
          Row(
            children: [
              Stack(
                children: [
                  UserAvatar(
                    api: _api,
                    name: user.name,
                    url: user.avatarUrl,
                    radius: 34,
                  ),
                  Positioned(
                    right: -6,
                    bottom: -6,
                    child: IconButton(
                      tooltip: 'Cambiar foto',
                      visualDensity: VisualDensity.compact,
                      style: IconButton.styleFrom(
                        backgroundColor: scheme.surface,
                      ),
                      icon: Icon(
                        Icons.photo_camera_outlined,
                        size: 16,
                        color: scheme.primary,
                      ),
                      onPressed: _changePhoto,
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
                        fontWeight: FontWeight.w800,
                      ),
                    ),
                    Text(user.email, style: TextStyle(color: scheme.outline)),
                    Text(
                      user.companyName,
                      style: TextStyle(color: scheme.outline, fontSize: 12),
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
            _InfoSection(session: widget.session),
          ],
          const _Label('Cuenta'),
          Card(
            child: Column(
              children: [
                if (user.employee != null)
                  _Action(
                    icon: Icons.pin_outlined,
                    label: 'Cambiar PIN',
                    onTap: () => Navigator.of(context).push(
                      MaterialPageRoute(
                        builder: (_) =>
                            ChangePinScreen(session: widget.session),
                      ),
                    ),
                  ),
                _Action(
                  icon: Icons.edit_outlined,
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
                  icon: Icons.settings_outlined,
                  label: 'Configuración',
                  onTap: () => context.push('/settings'),
                ),
                _Action(
                  icon: Icons.logout,
                  label: 'Cerrar sesión',
                  color: StatusColors.absent,
                  onTap: () => confirmLogout(context, widget.session),
                ),
              ],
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
    padding: const EdgeInsets.fromLTRB(4, 24, 4, 8),
    child: Text(
      text.toUpperCase(),
      style: TextStyle(
        fontSize: 11,
        fontWeight: FontWeight.w700,
        letterSpacing: 0.8,
        color: Theme.of(context).colorScheme.outline,
      ),
    ),
  );
}

class _Action extends StatelessWidget {
  const _Action({
    required this.icon,
    required this.label,
    required this.onTap,
    this.color,
  });

  final IconData icon;
  final String label;
  final VoidCallback onTap;
  final Color? color;

  @override
  Widget build(BuildContext context) => ListTile(
    leading: Icon(
      icon,
      color: color ?? Theme.of(context).colorScheme.onSurfaceVariant,
    ),
    title: Text(label, style: TextStyle(color: color)),
    trailing: color == null ? const Icon(Icons.chevron_right) : null,
    onTap: onTap,
  );
}

/// Sección que carga sus datos y se oculta si falla o si [build] devuelve null (no aplica).
class _Section<T> extends StatefulWidget {
  const _Section({
    required this.title,
    required this.load,
    required this.build,
    this.action,
  });

  final String title;
  final Future<T> Function() load;
  final Widget? Function(BuildContext context, T data) build;

  /// Texto y ruta del enlace a la derecha del título ("Ver historial").
  final (String, String)? action;

  @override
  State<_Section<T>> createState() => _SectionState<T>();
}

class _SectionState<T> extends State<_Section<T>> {
  late final Future<T> _future = widget.load();

  @override
  Widget build(BuildContext context) => FutureBuilder<T>(
    future: _future,
    builder: (context, snapshot) {
      if (!snapshot.hasData) return const SizedBox.shrink();
      final body = widget.build(context, snapshot.data as T);
      if (body == null) return const SizedBox.shrink();
      return Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          Row(
            children: [
              Expanded(child: _Label(widget.title)),
              if (widget.action != null)
                Padding(
                  padding: const EdgeInsets.only(top: 16),
                  child: TextButton(
                    onPressed: () => context.push(widget.action!.$2),
                    child: Text(widget.action!.$1),
                  ),
                ),
            ],
          ),
          Card(
            child: Padding(padding: const EdgeInsets.all(16), child: body),
          ),
        ],
      );
    },
  );
}

class _MonthSection extends StatelessWidget {
  const _MonthSection({required this.api});

  final ApiClient api;

  @override
  Widget build(BuildContext context) => _Section<AttendanceStats>(
    title: 'Este mes',
    action: ('Ver historial', '/history'),
    load: () => HistoryApi(api).stats('month', DateTime.now()),
    build: (context, stats) {
      final punctuality = stats.punctuality;
      Widget count(String label, int value, Color color) => Expanded(
        child: Column(
          children: [
            Text(
              '$value',
              style: TextStyle(
                fontSize: 22,
                fontWeight: FontWeight.w800,
                color: color,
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
        ),
      );
      return Row(
        children: [
          SizedBox.square(
            dimension: 64,
            child: Stack(
              alignment: Alignment.center,
              children: [
                CircularProgressIndicator(
                  value: (punctuality ?? 0) / 100,
                  strokeWidth: 6,
                  color: StatusColors.onTime,
                  backgroundColor: Theme.of(context).colorScheme.outlineVariant,
                ),
                Text(
                  punctuality == null ? '—' : '${punctuality.round()}%',
                  style: const TextStyle(fontWeight: FontWeight.w800),
                ),
              ],
            ),
          ),
          const SizedBox(width: 12),
          count('Puntuales', stats.metric('on_time'), StatusColors.onTime),
          count('Tardes', stats.metric('lates'), StatusColors.late),
          count(
            'Faltas',
            stats.metric('unjustified_absences'),
            StatusColors.absent,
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
                  style: const TextStyle(
                    fontSize: 24,
                    fontWeight: FontWeight.w800,
                  ),
                ),
                TextSpan(
                  text: entitled == 0
                      ? ' días disponibles'
                      : ' de $entitled días disponibles',
                ),
              ],
            ),
          ),
          if (entitled > 0) ...[
            const SizedBox(height: 8),
            ClipRRect(
              borderRadius: BorderRadius.circular(6),
              child: LinearProgressIndicator(
                value: available / entitled,
                minHeight: 6,
              ),
            ),
          ],
          const SizedBox(height: 12),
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
    load: () async =>
        ((await api.get('my-events')).data as Map)['data'] as List? ?? const [],
    build: (context, events) {
      final next = events
          .cast<Map<String, dynamic>>()
          .where((e) => e['is_past'] != true)
          .firstOrNull;
      if (next == null) return null;
      final starts = DateTime.parse(next['starts_at'] as String).toLocal();
      return InkWell(
        onTap: () => Navigator.of(context).push(
          MaterialPageRoute(
            builder: (_) => EventDetailScreen(api: api, event: next),
          ),
        ),
        child: Row(
          children: [
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    '${next['title']}',
                    style: const TextStyle(fontWeight: FontWeight.w600),
                  ),
                  Text(
                    capitalize(
                      DateFormat("EEE d MMM, HH:mm", 'es_MX').format(starts),
                    ),
                    style: TextStyle(
                      fontSize: 12,
                      color: Theme.of(context).colorScheme.outline,
                    ),
                  ),
                ],
              ),
            ),
            if (next['response'] == null)
              const StatusBadge('Confirma', StatusColors.pending),
          ],
        ),
      );
    },
  );
}

/// Turno, horario, días, oficina y código, plegados para no saturar.
class _InfoSection extends StatelessWidget {
  const _InfoSection({required this.session});

  final SessionController session;

  @override
  Widget build(
    BuildContext context,
  ) => _Section<(Map<String, dynamic>, Map<String, dynamic>)>(
    title: 'Mi información',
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
    build: (context, data) {
      final (summary, profile) = data;
      final shift = summary['shift'] as Map<String, dynamic>?;
      final user = session.user!;
      return Theme(
        data: Theme.of(context).copyWith(dividerColor: Colors.transparent),
        child: ExpansionTile(
          tilePadding: EdgeInsets.zero,
          childrenPadding: EdgeInsets.zero,
          title: Text(
            [
              if (profile['position'] != null) profile['position'],
              if (shift != null) shift['name'],
            ].join(' · ').ifEmptyThen('Ver mis datos'),
            style: const TextStyle(fontWeight: FontWeight.w600),
          ),
          children: [
            if (user.employee?.employeeCode != null)
              InfoRow('Código de empleado', user.employee!.employeeCode!),
            if (summary['area'] != null) InfoRow('Área', '${summary['area']}'),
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
      );
    },
  );
}

extension on String {
  String ifEmptyThen(String fallback) => isEmpty ? fallback : this;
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
