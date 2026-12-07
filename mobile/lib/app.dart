import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:go_router/go_router.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import 'core/brand_mark.dart';
import 'core/notification_route.dart';
import 'core/theme.dart';
import 'features/admin/admin_screens.dart';
import 'features/admin/charts_screen.dart';
import 'features/auth/first_access_screen.dart';
import 'features/auth/login_screen.dart';
import 'features/auth/session_controller.dart';
import 'features/bonuses/bonuses_screen.dart';
import 'features/events/events_screen.dart';
import 'features/history/history_screen.dart';
import 'features/home/home_shell.dart';
import 'features/home_office/home_office_screen.dart';
import 'features/kiosk/kiosk_screen.dart';
import 'features/notifications/announcement_screen.dart';
import 'features/notifications/notifications_screen.dart';
import 'features/punch/biometric_gate.dart';
import 'features/requests/request_screens.dart';
import 'features/settings/settings_screen.dart';

/// Rutas según el estado de la sesión: cargando, login, primer acceso o la app.
class AsistControlApp extends StatefulWidget {
  const AsistControlApp({super.key, required this.session, this.gate});

  final SessionController session;
  final BiometricGate? gate;

  @override
  State<AsistControlApp> createState() => _AsistControlAppState();
}

class _AsistControlAppState extends State<AsistControlApp>
    with WidgetsBindingObserver {
  SessionController get session => widget.session;

  /// Con "Abrir con huella" activo, la app pide desbloqueo al abrir y al volver después de un rato.
  bool _locked = true;
  DateTime? _pausedAt;

  late final GoRouter _router = GoRouter(
    initialLocation: '/splash',
    refreshListenable: session,
    redirect: (context, state) {
      final user = session.user;
      final location = state.matchedLocation;
      final target = switch (session.status) {
        SessionStatus.loading => '/splash',
        SessionStatus.signedOut => '/login',
        SessionStatus.firstAccess => '/first-access',
        // Dueño o admin sin ficha de empleado y sin otra cosa que hacer: el kiosko es su inicio
        SessionStatus.ready =>
          user?.employee == null &&
                  (user?.canUseKiosk ?? false) &&
                  !(user?.canApprove ?? false)
              ? '/kiosk'
              : '/',
      };
      if (session.status == SessionStatus.ready) {
        // Ya dentro: cualquier pantalla de la app, salvo las de entrada
        const entry = {'/splash', '/login', '/first-access'};
        if (location == '/kiosk' && !(user?.canUseKiosk ?? false)) {
          return target;
        }
        return entry.contains(location) ? target : null;
      }
      return location == target ? null : target;
    },
    routes: [
      GoRoute(
        path: '/splash',
        builder: (_, _) => _Splash(session: session),
      ),
      GoRoute(
        path: '/login',
        builder: (_, _) => LoginScreen(session: session),
      ),
      GoRoute(
        path: '/first-access',
        builder: (_, _) => FirstAccessScreen(session: session),
      ),
      GoRoute(
        path: '/',
        builder: (_, _) => HomeShell(session: session),
      ),
      // Checar ahora es la pantalla principal
      GoRoute(path: '/punch', redirect: (_, _) => '/'),
      GoRoute(
        path: '/kiosk',
        builder: (_, _) => KioskScreen(session: session),
      ),
      GoRoute(
        path: '/vacations',
        builder: (_, _) => VacationsScreen(api: session.api),
      ),
      GoRoute(
        path: '/leaves',
        builder: (_, _) => LeavesScreen(api: session.api),
      ),
      GoRoute(
        path: '/justifications',
        builder: (_, _) => JustificationsScreen(api: session.api),
      ),
      GoRoute(
        path: '/home-office',
        builder: (_, _) => HomeOfficeScreen(api: session.api),
      ),
      GoRoute(
        path: '/history',
        builder: (_, _) => HistoryScreen(api: session.api, showBack: true),
      ),
      GoRoute(
        path: '/notifications',
        builder: (_, _) =>
            NotificationsScreen(api: session.api, showBack: true),
      ),
      GoRoute(
        path: '/events',
        builder: (_, _) => EventsScreen(api: session.api),
      ),
      // Destinos al tocar una notificación (core/notification_route.dart)
      GoRoute(
        path: '/events/:id',
        builder: (_, state) => EventByIdScreen(
          api: session.api,
          id: int.tryParse(state.pathParameters['id']!) ?? 0,
        ),
      ),
      GoRoute(
        path: '/announcements',
        builder: (_, _) => AnnouncementsScreen(api: session.api),
      ),
      GoRoute(
        path: '/news',
        builder: (_, _) => NewsScreen(api: session.api),
      ),
      GoRoute(
        path: '/announcements/:id',
        builder: (_, state) => AnnouncementScreen(
          api: session.api,
          id: int.tryParse(state.pathParameters['id']!) ?? 0,
        ),
      ),
      GoRoute(
        path: '/my-requests',
        builder: (_, _) => Scaffold(
          appBar: AppBar(title: const Text('Mis solicitudes')),
          body: MyRequestsTab(api: session.api),
        ),
      ),
      GoRoute(
        path: '/bonuses',
        builder: (_, _) => BonusesScreen(api: session.api),
      ),
      GoRoute(
        path: '/approvals',
        builder: (_, _) => ApprovalsScreen(
          api: session.api,
          isOwner: session.user?.isOwner ?? false,
        ),
      ),
      GoRoute(
        path: '/team',
        builder: (_, _) => TeamScreen(api: session.api),
      ),
      GoRoute(
        path: '/charts',
        builder: (_, _) => ChartsScreen(api: session.api),
      ),
      GoRoute(
        path: '/settings',
        builder: (_, _) => SettingsScreen(session: session, gate: widget.gate),
      ),
    ],
  );

  /// Notificación tocada: su pantalla se abre en cuanto la sesión esté lista
  /// (la app pudo abrirse desde la notificación y aún estar cargando o en el login).
  StreamSubscription<Map<String, dynamic>>? _opens;
  String? _pendingRoute;

  void _openPending() {
    final route = _pendingRoute;
    if (route == null || session.status != SessionStatus.ready) return;
    _pendingRoute = null;
    WidgetsBinding.instance.addPostFrameCallback((_) async {
      await _router.push(route);
      session.refreshBell(); // lo que se leyó ahí ya no cuenta en la campana
    });
  }

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _opens = session.pushOpened.listen((data) {
      _pendingRoute = notificationRoute(data);
      _openPending();
    });
    session.addListener(_openPending);
  }

  @override
  void dispose() {
    _opens?.cancel();
    session.removeListener(_openPending);
    WidgetsBinding.instance.removeObserver(this);
    _router.dispose();
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.paused) _pausedAt = DateTime.now();
    // Más de 2 minutos fuera: se vuelve a pedir la huella
    if (state == AppLifecycleState.resumed &&
        _pausedAt != null &&
        DateTime.now().difference(_pausedAt!).inMinutes >= 2) {
      setState(() => _locked = true);
    }
  }

  @override
  Widget build(BuildContext context) => ListenableBuilder(
    listenable: Listenable.merge([session, session.prefs]),
    builder: (context, _) {
      final brand = brandFromHex(session.user?.brandColor);
      final needsUnlock =
          _locked &&
          session.prefs.appLock &&
          session.status == SessionStatus.ready;

      return MaterialApp.router(
        title: 'AsistControl',
        debugShowCheckedModeBanner: false,
        theme: buildTheme(brand, Brightness.light),
        darkTheme: buildTheme(brand, Brightness.dark),
        themeMode: session.prefs.themeMode,
        locale: const Locale('es', 'MX'),
        supportedLocales: const [Locale('es', 'MX')],
        localizationsDelegates: GlobalMaterialLocalizations.delegates,
        routerConfig: _router,
        builder: (context, child) => needsUnlock
            ? _LockScreen(
                gate: widget.gate ?? LocalAuthGate(),
                onUnlocked: () => setState(() => _locked = false),
                session: session,
              )
            : child!,
      );
    },
  );
}

/// 1. Splash: logo de la empresa (si ya entró antes) o el de AsistControl.
class _Splash extends StatelessWidget {
  const _Splash({required this.session});

  final SessionController session;

  @override
  Widget build(BuildContext context) {
    // Como el panel web: fondo neutro y el color de la empresa solo en el ícono
    final scheme = Theme.of(context).colorScheme;
    final n = BrandColors.of(context).neutrals;
    return Scaffold(
      backgroundColor: n.bg,
      body: SafeArea(
        child: Center(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              Container(
                width: 88,
                height: 88,
                decoration: BoxDecoration(
                  color: scheme.primary,
                  borderRadius: BorderRadius.circular(24),
                ),
                alignment: Alignment.center,
                child: BrandMark(size: 52, color: scheme.onPrimary),
              ),
              const SizedBox(height: 22),
              Text(
                session.user?.companyName ?? 'AsistControl',
                textAlign: TextAlign.center,
                style: TextStyle(
                  color: scheme.onSurface,
                  fontSize: 24,
                  fontWeight: FontWeight.w700,
                  letterSpacing: -0.3,
                ),
              ),
              const SizedBox(height: 4),
              Text(
                'Tu asistencia, sin complicaciones',
                style: TextStyle(color: n.muted, fontSize: 14),
              ),
              const SizedBox(height: 36),
              SizedBox.square(
                dimension: 22,
                child: CircularProgressIndicator(
                  strokeWidth: 2.5,
                  color: scheme.primary,
                ),
              ),
            ],
          ),
        ),
      ),
    );
  }
}

/// 20. Bloqueo con huella / Face ID al abrir la app.
class _LockScreen extends StatefulWidget {
  const _LockScreen({
    required this.gate,
    required this.onUnlocked,
    required this.session,
  });

  final BiometricGate gate;
  final VoidCallback onUnlocked;
  final SessionController session;

  @override
  State<_LockScreen> createState() => _LockScreenState();
}

class _LockScreenState extends State<_LockScreen> {
  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addPostFrameCallback((_) => _unlock());
  }

  Future<void> _unlock() async {
    if (await widget.gate.unlock()) widget.onUnlocked();
  }

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;
    return Scaffold(
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            children: [
              const Spacer(),
              Icon(LucideIcons.scanFace, size: 96, color: primary),
              const SizedBox(height: 16),
              const Text(
                'Acceso biométrico',
                style: TextStyle(fontSize: 22, fontWeight: FontWeight.w800),
              ),
              const SizedBox(height: 8),
              const Text(
                'Usa tu huella, Face ID o el bloqueo de tu celular para entrar.',
                textAlign: TextAlign.center,
              ),
              const Spacer(),
              FilledButton.icon(
                onPressed: _unlock,
                icon: const Icon(LucideIcons.fingerprint),
                label: const Text('Desbloquear'),
              ),
              TextButton(
                onPressed: widget.session.logout,
                child: const Text('Cerrar sesión'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
