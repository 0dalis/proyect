import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';

import '../../core/ads.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../../models/current_user.dart';
import '../admin/admin_screens.dart';
import '../auth/session_controller.dart';
import '../profile/profile_screen.dart';
import '../punch/punch_screen.dart';
import '../requests/request_screens.dart';

/// Entrada del menú ☰. [team] separa lo del equipo (aprobar, gráficas) de lo personal.
class AppModule {
  const AppModule(this.label, this.icon, this.route, {this.team = false});

  final String label;
  final IconData icon;
  final String route;
  final bool team;
}

/// Lo que ve cada usuario en el menú, según su ficha de empleado, los módulos
/// de la empresa y sus permisos. Notificaciones no va aquí: está en la campana.
List<AppModule> modulesFor(CurrentUser user) {
  final isEmployee = user.employee != null;

  return [
    if (isEmployee) ...const [
      AppModule('Vacaciones', Icons.beach_access_outlined, '/vacations'),
      AppModule('Permisos', Icons.assignment_outlined, '/leaves'),
      AppModule(
        'Justificaciones',
        Icons.fact_check_outlined,
        '/justifications',
      ),
      AppModule('Home Office', Icons.home_work_outlined, '/home-office'),
      AppModule('Historial', Icons.history, '/history'),
      AppModule('Eventos', Icons.event_outlined, '/events'),
    ],
    if (isEmployee && user.bonusesEnabled)
      const AppModule('Bonos', Icons.emoji_events_outlined, '/bonuses'),
    if (user.canApprove)
      const AppModule(
        'Aprobaciones',
        Icons.approval_outlined,
        '/approvals',
        team: true,
      ),
    // Sin ficha, el equipo de hoy ya es su pantalla principal
    if (user.canSeeTeam && isEmployee)
      const AppModule(
        'Equipo de hoy',
        Icons.groups_outlined,
        '/team',
        team: true,
      ),
    if (user.canSeeCharts)
      const AppModule(
        'Gráficas',
        Icons.insert_chart_outlined,
        '/charts',
        team: true,
      ),
    if (user.canUseKiosk)
      const AppModule(
        'Modo kiosko',
        Icons.qr_code_scanner,
        '/kiosk',
        team: true,
      ),
  ];
}

/// Pantalla principal "menos es más": arriba ☰, la empresa y la campana;
/// abajo solo Checar · Solicitudes · Perfil. Quien no tiene ficha de empleado
/// (dueño o RH que no checan) abre en Equipo de hoy, sin barra inferior.
class HomeShell extends StatefulWidget {
  const HomeShell({super.key, required this.session});

  final SessionController session;

  @override
  State<HomeShell> createState() => _HomeShellState();
}

class _HomeShellState extends State<HomeShell> {
  int _index = 0;
  int _unread = 0;
  Timer? _poll;

  @override
  void initState() {
    super.initState();
    _refreshUnread();
    if (widget.session.user?.showAds ?? false) AdsService.instance.prepare();
    // La campana se actualiza sola mientras la app está abierta
    _poll = Timer.periodic(const Duration(minutes: 1), (_) => _refreshUnread());
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final notice = widget.session.consumeNotice();
      if (notice != null && mounted) showMessage(context, notice);
    });
  }

  @override
  void dispose() {
    _poll?.cancel();
    super.dispose();
  }

  Future<void> _refreshUnread() async {
    try {
      final data =
          (await widget.session.api.get('panel-notifications/unread')).data
              as Map;
      if (mounted) {
        setState(() => _unread = (data['unread'] as num?)?.toInt() ?? 0);
      }
    } catch (_) {
      // Sin red: se queda el último número
    }
  }

  @override
  Widget build(BuildContext context) {
    final session = widget.session;
    final user = session.user!;
    final api = session.api;
    final isEmployee = user.employee != null;

    final tabs = <(String, IconData, IconData, Widget)>[
      (
        'Checar',
        Icons.fingerprint,
        Icons.fingerprint,
        PunchScreen(session: session),
      ),
      (
        'Solicitudes',
        Icons.description_outlined,
        Icons.description,
        MyRequestsTab(api: api),
      ),
      (
        'Perfil',
        Icons.person_outline,
        Icons.person,
        ProfileScreen(session: session),
      ),
    ];
    final index = _index.clamp(0, tabs.length - 1);

    return Scaffold(
      drawer: AppDrawer(session: session),
      appBar: AppBar(
        leading: Builder(
          builder: (context) => IconButton(
            tooltip: 'Menú',
            icon: const Icon(Icons.menu),
            onPressed: () => Scaffold.of(context).openDrawer(),
          ),
        ),
        title: isEmployee && index != 0
            ? Text(tabs[index].$1)
            : _CompanyTitle(session: session),
        actions: [
          IconButton(
            tooltip: _unread > 0
                ? 'Notificaciones, $_unread sin leer'
                : 'Notificaciones',
            icon: Badge(
              isLabelVisible: _unread > 0,
              label: Text('$_unread'),
              child: const Icon(Icons.notifications_none),
            ),
            onPressed: () async {
              await context.push('/notifications');
              _refreshUnread();
            },
          ),
        ],
      ),
      body: !isEmployee
          ? TeamScreen(api: api, embedded: true)
          : Column(
              children: [
                // Plan Free: banner y oferta de quitar anuncios (desaparece al ganar días sin anuncios)
                if (user.showAds) AdStrip(session: session),
                Expanded(
                  child: IndexedStack(
                    index: index,
                    children: [for (final t in tabs) t.$4],
                  ),
                ),
              ],
            ),
      bottomNavigationBar: !isEmployee
          ? null
          : NavigationBar(
              selectedIndex: index,
              height: 68,
              labelBehavior: NavigationDestinationLabelBehavior.alwaysShow,
              onDestinationSelected: (i) => setState(() => _index = i),
              destinations: [
                for (final t in tabs)
                  NavigationDestination(
                    icon: Icon(t.$2),
                    selectedIcon: Icon(t.$3),
                    label: t.$1,
                  ),
              ],
            ),
    );
  }
}

/// Logo de la empresa si lo tiene; si no, su nombre.
class _CompanyTitle extends StatelessWidget {
  const _CompanyTitle({required this.session});

  final SessionController session;

  @override
  Widget build(BuildContext context) {
    final user = session.user!;
    final name = Text(user.companyName, overflow: TextOverflow.ellipsis);
    if (user.logoUrl == null) return name;
    return SizedBox(
      height: 32,
      child: AuthImage(
        api: session.api,
        url: user.logoUrl,
        fit: BoxFit.contain,
        fallback: name,
      ),
    );
  }
}

/// Menú ☰: quién eres, tus trámites, lo del equipo (según permisos) y la cuenta.
class AppDrawer extends StatelessWidget {
  const AppDrawer({super.key, required this.session});

  final SessionController session;

  @override
  Widget build(BuildContext context) {
    final user = session.user!;
    final modules = modulesFor(user);
    final mine = modules.where((m) => !m.team).toList();
    final team = modules.where((m) => m.team).toList();
    final scheme = Theme.of(context).colorScheme;

    void go(String route) {
      Navigator.of(context).pop();
      context.push(route);
    }

    Widget section(String title) => Padding(
      padding: const EdgeInsets.fromLTRB(24, 16, 24, 4),
      child: Text(
        title.toUpperCase(),
        style: TextStyle(
          fontSize: 11,
          fontWeight: FontWeight.w700,
          letterSpacing: 0.8,
          color: scheme.outline,
        ),
      ),
    );

    Widget item(AppModule m) => ListTile(
      contentPadding: const EdgeInsets.symmetric(horizontal: 24),
      leading: Icon(m.icon, color: scheme.onSurfaceVariant),
      title: Text(m.label),
      onTap: () => go(m.route),
    );

    return Drawer(
      child: SafeArea(
        child: ListView(
          padding: EdgeInsets.zero,
          children: [
            Padding(
              padding: const EdgeInsets.fromLTRB(24, 20, 24, 12),
              child: Row(
                children: [
                  UserAvatar(
                    api: session.api,
                    name: user.name,
                    url: user.avatarUrl,
                    radius: 24,
                  ),
                  const SizedBox(width: 12),
                  Expanded(
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          user.name,
                          style: const TextStyle(fontWeight: FontWeight.w700),
                        ),
                        Text(
                          user.roleLabel.isEmpty ? user.email : user.roleLabel,
                          style: TextStyle(fontSize: 12, color: scheme.outline),
                          overflow: TextOverflow.ellipsis,
                        ),
                      ],
                    ),
                  ),
                ],
              ),
            ),
            const Divider(),
            if (mine.isNotEmpty) ...[
              section('Mis trámites'),
              for (final m in mine) item(m),
            ],
            if (team.isNotEmpty) ...[
              section('Mi equipo'),
              for (final m in team) item(m),
            ],
            section('Cuenta'),
            item(
              const AppModule(
                'Configuración',
                Icons.settings_outlined,
                '/settings',
              ),
            ),
            ListTile(
              contentPadding: const EdgeInsets.symmetric(horizontal: 24),
              leading: const Icon(Icons.logout, color: StatusColors.absent),
              title: const Text(
                'Cerrar sesión',
                style: TextStyle(color: StatusColors.absent),
              ),
              onTap: () {
                Navigator.of(context).pop();
                confirmLogout(context, session);
              },
            ),
          ],
        ),
      ),
    );
  }
}
