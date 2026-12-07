import 'dart:async';

import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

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
      AppModule('Vacaciones', LucideIcons.palmtree, '/vacations'),
      AppModule('Permisos', LucideIcons.clipboardList, '/leaves'),
      AppModule(
        'Justificaciones',
        LucideIcons.clipboardCheck,
        '/justifications',
      ),
      AppModule('Home Office', LucideIcons.house, '/home-office'),
      AppModule('Historial', LucideIcons.history, '/history'),
    ],
    // Avisos y eventos son de Plus y Premium: sin el módulo no hay nada que ver
    if (isEmployee && user.modules.contains('announcements'))
      const AppModule('Avisos', LucideIcons.megaphone, '/announcements'),
    if (user.modules.contains('announcements'))
      const AppModule('Noticias', LucideIcons.newspaper, '/news'),
    if (isEmployee && user.modules.contains('events'))
      const AppModule('Eventos', LucideIcons.calendarDays, '/events'),
    if (isEmployee && user.bonusesEnabled)
      const AppModule('Bonos', LucideIcons.trophy, '/bonuses'),
    if (user.canApprove)
      const AppModule(
        'Aprobaciones',
        LucideIcons.stamp,
        '/approvals',
        team: true,
      ),
    // Sin ficha, el equipo de hoy ya es su pantalla principal
    if (user.canSeeTeam && isEmployee)
      const AppModule('Equipo de hoy', LucideIcons.users, '/team', team: true),
    if (user.canSeeCharts)
      const AppModule(
        'Gráficas',
        LucideIcons.chartColumn,
        '/charts',
        team: true,
      ),
    if (user.canUseKiosk)
      const AppModule(
        'Modo kiosko',
        LucideIcons.scanQrCode,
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

class _HomeShellState extends State<HomeShell> with WidgetsBindingObserver {
  int _index = 0;
  int _unread = 0;
  final _opened = {0};
  StreamSubscription<void>? _pushes;

  @override
  void initState() {
    super.initState();
    _refreshUnread();
    if (widget.session.user?.showAds ?? false) AdsService.instance.prepare();
    // Sin polling: la campana se actualiza al abrir, al volver a primer plano y al salir de notificaciones
    WidgetsBinding.instance.addObserver(this);
    // Y al llegar un push con la app abierta (aviso, evento, solicitud…)
    _pushes = widget.session.bellChanged.listen((_) => _refreshUnread());
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final notice = widget.session.consumeNotice();
      if (notice != null && mounted) showMessage(context, notice);
    });
  }

  @override
  void dispose() {
    WidgetsBinding.instance.removeObserver(this);
    _pushes?.cancel();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) _refreshUnread();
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
        LucideIcons.fingerprint,
        LucideIcons.fingerprint,
        PunchScreen(session: session),
      ),
      (
        'Solicitudes',
        LucideIcons.fileText,
        LucideIcons.fileText,
        MyRequestsTab(api: api),
      ),
      (
        'Perfil',
        LucideIcons.user,
        LucideIcons.user,
        ProfileScreen(session: session),
      ),
    ];
    final index = _index.clamp(0, tabs.length - 1);
    // En Checar la barra es del color de la empresa y se une al encabezado de la hora
    final onPunch = isEmployee && index == 0;
    final brand = BrandColors.of(context);

    return Scaffold(
      drawer: AppDrawer(session: session),
      appBar: AppBar(
        backgroundColor: onPunch ? brand.brand : null,
        foregroundColor: onPunch ? brand.onBrand : null,
        titleSpacing: 4,
        titleTextStyle: isEmployee && !onPunch
            ? Theme.of(context).appBarTheme.titleTextStyle
                  ?.copyWith(fontSize: 24, letterSpacing: -0.5)
            : null,
        leading: Builder(
          builder: (context) => IconButton(
            tooltip: 'Menú',
            icon: const Icon(LucideIcons.menu),
            onPressed: () => Scaffold.of(context).openDrawer(),
          ),
        ),
        title: isEmployee && !onPunch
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
              child: const Icon(LucideIcons.bell),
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
                    // Una pestaña carga sus datos hasta que se abre por primera vez
                    children: [
                      for (final (i, t) in tabs.indexed)
                        _opened.contains(i) ? t.$4 : const SizedBox.shrink(),
                    ],
                  ),
                ),
              ],
            ),
      bottomNavigationBar: !isEmployee
          ? null
          : _TabBar(
              index: index,
              tabs: [for (final t in tabs) (t.$1, t.$2)],
              onSelected: (i) => setState(() {
                _index = i;
                _opened.add(i);
              }),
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
    final color = DefaultTextStyle.of(context).style.color ?? Colors.black;
    final initials = user.companyName
        .trim()
        .split(RegExp(r'\s+'))
        .take(2)
        .map((p) => p.isEmpty ? '' : p[0])
        .join()
        .toUpperCase();
    final badge = Container(
      width: 30,
      height: 30,
      alignment: Alignment.center,
      decoration: BoxDecoration(
        color: color.withValues(alpha: 0.14),
        borderRadius: BorderRadius.circular(8),
      ),
      child: Text(
        initials,
        style: const TextStyle(fontSize: 12, fontWeight: FontWeight.w800),
      ),
    );
    return Row(
      children: [
        ClipRRect(
          borderRadius: BorderRadius.circular(8),
          child: user.logoUrl == null
              ? badge
              : SizedBox.square(
                  dimension: 30,
                  child: AuthImage(
                    api: session.api,
                    url: user.logoUrl,
                    fit: BoxFit.contain,
                    fallback: badge,
                  ),
                ),
        ),
        const SizedBox(width: 10),
        Flexible(
          child: Text(
            user.companyName,
            overflow: TextOverflow.ellipsis,
            style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
          ),
        ),
      ],
    );
  }
}

/// Barra inferior: línea fina arriba de la pestaña activa, sin burbuja.
class _TabBar extends StatelessWidget {
  const _TabBar({
    required this.index,
    required this.tabs,
    required this.onSelected,
  });

  final int index;
  final List<(String, IconData)> tabs;
  final ValueChanged<int> onSelected;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final n = BrandColors.of(context).neutrals;

    return DecoratedBox(
      decoration: BoxDecoration(
        color: n.surface,
        border: Border(top: BorderSide(color: n.line)),
      ),
      child: SafeArea(
        top: false,
        child: Row(
          children: [
            for (final (i, (label, icon)) in tabs.indexed)
              Expanded(
                child: Semantics(
                  selected: i == index,
                  button: true,
                  child: InkWell(
                    onTap: () => onSelected(i),
                    child: Stack(
                      alignment: Alignment.topCenter,
                      children: [
                        if (i == index)
                          FractionallySizedBox(
                            widthFactor: 0.4,
                            child: Container(
                              height: 2,
                              decoration: BoxDecoration(
                                color: scheme.primary,
                                borderRadius: const BorderRadius.vertical(
                                  bottom: Radius.circular(2),
                                ),
                              ),
                            ),
                          ),
                        Padding(
                          padding: const EdgeInsets.fromLTRB(0, 12, 0, 10),
                          child: Column(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(
                                icon,
                                size: 22,
                                color: i == index ? scheme.primary : n.muted,
                              ),
                              const SizedBox(height: 4),
                              Text(
                                label,
                                style: TextStyle(
                                  fontSize: 12,
                                  fontWeight: i == index
                                      ? FontWeight.w600
                                      : FontWeight.w500,
                                  color: i == index
                                      ? scheme.onSurface
                                      : n.muted,
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
          ],
        ),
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
                LucideIcons.settings,
                '/settings',
              ),
            ),
            ListTile(
              contentPadding: const EdgeInsets.symmetric(horizontal: 24),
              leading: const Icon(
                LucideIcons.logOut,
                color: StatusColors.absent,
              ),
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
