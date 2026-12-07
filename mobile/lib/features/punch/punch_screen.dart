import 'dart:async';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:intl/intl.dart';
import 'package:uuid/uuid.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/ads.dart';
import '../../core/api/api_exception.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../../models/current_user.dart';
import '../../models/punch_result.dart';
import '../auth/session_controller.dart';
import '../history/history_api.dart';
import '../requests/requests_api.dart';
import 'biometric_button.dart';
import 'biometric_gate.dart';
import 'location_reader.dart';
import 'pin_pad.dart';
import 'punch_service.dart';
import 'punch_success_screen.dart';

/// Anuncio de pantalla completa después de checar: solo plan Free y solo si la
/// checada quedó registrada de verdad (no en cola ni repetida).
bool shouldShowPunchAd(CurrentUser? user, PunchResult result) =>
    (user?.showAds ?? false) && !result.deferred && !result.duplicate;

/// Pestaña Checar (pantalla principal): saludo, reloj, a qué hora entra hoy,
/// el teclado del PIN con la tecla de huella / Face ID y cómo va su día.
/// Al registrar se abre "Asistencia registrada".
class PunchScreen extends StatefulWidget {
  const PunchScreen({
    super.key,
    required this.session,
    this.gate,
    this.location,
  });

  final SessionController session;
  final BiometricGate? gate;
  final LocationReader? location;

  @override
  State<PunchScreen> createState() => _PunchScreenState();
}

class _PunchScreenState extends State<PunchScreen> {
  late final BiometricGate _gate = widget.gate ?? LocalAuthGate();
  late final LocationReader _location = widget.location ?? GeolocatorReader();
  late final PunchService _service = PunchService(
    widget.session.api,
    widget.session.device,
  );

  late Timer _clock;
  DateTime _now = DateTime.now();
  bool _localeReady = false;
  bool _busy = false;

  /// "Entrada 09:00" del turno de hoy; null si hoy descansa o no se pudo leer.
  String? _shiftToday;

  /// Último registro de hoy (o null si aún no checa).
  AttendanceDay? _today;

  @override
  void initState() {
    super.initState();
    _loadToday();
    _clock = Timer.periodic(
      const Duration(seconds: 1),
      (_) => setState(() => _now = DateTime.now()),
    );
    initializeDateFormatting('es_MX').then((_) {
      if (mounted) setState(() => _localeReady = true);
    });
    // "Sin conexión, mostrando tus datos guardados"
    WidgetsBinding.instance.addPostFrameCallback((_) {
      final notice = widget.session.consumeNotice();
      if (notice != null) _showError(notice);
    });
  }

  /// Turno de hoy y lo que ya registró; si falla, simplemente no se muestra.
  Future<void> _loadToday() async {
    if (widget.session.user?.employee == null) return;
    try {
      final api = widget.session.api;
      final results = await Future.wait([
        RequestsApi(api).summary(),
        HistoryApi(api).stats('week', DateTime.now()),
      ]);
      final shift =
          (results[0] as Map<String, dynamic>)['shift']
              as Map<String, dynamic>?;
      final today = (results[1] as AttendanceStats).days
          .where((d) => d.date == ymd(DateTime.now()))
          .firstOrNull;
      final works = (shift?['weekdays'] as List? ?? const [])
          .map((d) => (d as num).toInt())
          .contains(DateTime.now().weekday);
      if (!mounted) return;
      setState(() {
        _shiftToday = shift == null || !works
            ? null
            : '${shift['starts_at']}'.substring(0, 5);
        _today = today;
      });
    } catch (_) {
      // Sin red: el teclado funciona igual
    }
  }

  @override
  void dispose() {
    _clock.cancel();
    super.dispose();
  }

  Future<void> _punch(
    Future<PunchResult> Function(String clientUuid, Location? location) send,
  ) async {
    if (_busy) return;
    setState(() => _busy = true);

    final clientUuid = const Uuid().v4();
    try {
      final location = await _location.current();
      final result = await send(clientUuid, location);
      if (!mounted) return;
      setState(() => _busy = false);

      final withAd = shouldShowPunchAd(widget.session.user, result);
      final route = Navigator.of(context).push(
        MaterialPageRoute(
          builder: (_) => PunchSuccessScreen(
            result: result,
            onAddPhoto:
                result.deferred ||
                    result.duplicate ||
                    !(widget.session.user?.canAddPunchPhoto ?? false)
                ? null
                : () => _takePhoto(clientUuid),
            footer: withAd
                ? RewardedOfferButton(session: widget.session)
                : null,
          ),
        ),
      );
      // Primero se ve la confirmación; el anuncio sale encima y al cerrarlo vuelve a verse
      if (withAd) {
        await Future<void>.delayed(const Duration(seconds: 1));
        await AdsService.instance.showInterstitial();
      }
      await route;
      _loadToday();
    } on ApiException catch (error) {
      _showError(error.message);
    } catch (_) {
      _showError('No se pudo registrar tu asistencia. Intenta de nuevo.');
    } finally {
      if (mounted && _busy) setState(() => _busy = false);
    }
  }

  /// Foto opcional de su lugar de trabajo (cámara trasera, nunca galería), ligada a la checada.
  Future<bool> _takePhoto(String clientUuid) async {
    final photo = await ImagePicker().pickImage(
      source: ImageSource.camera,
      preferredCameraDevice: CameraDevice.rear,
      imageQuality: 70,
      maxWidth: 1280,
    );
    if (photo == null || !mounted) return false;
    return runAction(context, () => _service.uploadPhoto(clientUuid, photo));
  }

  void _showError(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(message)));
  }

  Future<void> _punchWithDevice(int employeeId) async {
    // Solo desbloquea la acción; el dato biométrico no sale del celular
    if (!await _gate.unlock()) return;
    await _punch(
      (uuid, location) => _service.punchWithDevice(
        employeeId,
        clientUuid: uuid,
        location: location,
      ),
    );
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.session.user;
    final employee = user?.employee;
    final text = Theme.of(context).textTheme;
    final outline = Theme.of(context).colorScheme.outline;

    final date = _localeReady
        ? DateFormat("EEEE d 'de' MMMM", 'es_MX').format(_now)
        : '';
    final dateLabel = date.isEmpty
        ? ''
        : date[0].toUpperCase() + date.substring(1);

    if (employee == null) {
      return const Center(
        child: Text(
          'Tu usuario no está ligado a un empleado',
          textAlign: TextAlign.center,
        ),
      );
    }

    final brand = BrandColors.of(context);
    final n = brand.neutrals;
    final onBrand = brand.onBrand;
    final soft = onBrand.withValues(alpha: 0.78);

    return Stack(
      children: [
        // El fondo blanco llena lo que la hoja no cubre al subir 24 px
        ColoredBox(
          color: n.surface,
          child: SingleChildScrollView(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                // Encabezado del color de la empresa, unido a la barra superior
                // Franja corta: la identidad de la empresa sin ocupar media pantalla
                Container(
                  color: brand.brand,
                  padding: const EdgeInsets.fromLTRB(24, 0, 24, 36),
                  child: DefaultTextStyle.merge(
                    style: TextStyle(color: onBrand),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          '${greeting(_now)}, ${user?.firstName ?? ''}',
                          style: TextStyle(fontSize: 15, color: soft),
                        ),
                        const SizedBox(height: 2),
                        Text.rich(
                          TextSpan(
                            text: DateFormat('HH:mm').format(_now),
                            children: [
                              TextSpan(
                                text: DateFormat(':ss').format(_now),
                                style: TextStyle(
                                  fontSize: 22,
                                  fontWeight: FontWeight.w500,
                                  letterSpacing: 0,
                                  color: onBrand.withValues(alpha: 0.55),
                                ),
                              ),
                            ],
                          ),
                          style: const TextStyle(
                            fontSize: 56,
                            fontWeight: FontWeight.w700,
                            height: 1.05,
                            letterSpacing: -1.5,
                            fontFeatures: [FontFeature.tabularFigures()],
                          ),
                        ),
                        Text(
                          dateLabel,
                          style: TextStyle(fontSize: 15, color: soft),
                        ),
                        const SizedBox(height: 10),
                        Container(
                          padding: const EdgeInsets.symmetric(
                            horizontal: 10,
                            vertical: 6,
                          ),
                          decoration: BoxDecoration(
                            color: onBrand.withValues(alpha: 0.12),
                            borderRadius: BorderRadius.circular(8),
                          ),
                          child: Row(
                            mainAxisSize: MainAxisSize.min,
                            children: [
                              Icon(LucideIcons.clock, size: 15, color: onBrand),
                              const SizedBox(width: 8),
                              Flexible(
                                child: Text(
                                  [
                                    if (_shiftToday != null)
                                      'Entrada $_shiftToday'
                                    else if (_today == null)
                                      'Hoy no tienes turno',
                                    ?employee.officeName,
                                  ].join(' · '),
                                  style: const TextStyle(
                                    fontSize: 13,
                                    fontWeight: FontWeight.w500,
                                  ),
                                ),
                              ),
                            ],
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
                // Hoja blanca que sube sobre el encabezado
                Transform.translate(
                  offset: const Offset(0, -24),
                  child: Container(
                    decoration: BoxDecoration(
                      color: n.surface,
                      borderRadius: const BorderRadius.vertical(
                        top: Radius.circular(16),
                      ),
                    ),
                    padding: const EdgeInsets.fromLTRB(20, 22, 20, 8),
                    child: Column(
                      children: [
                        Text(
                          'Ingresa tu PIN',
                          style: text.titleSmall?.copyWith(
                            fontWeight: FontWeight.w600,
                            fontSize: 15,
                          ),
                        ),
                        Text(
                          'o usa tu huella para checar',
                          style: text.bodySmall?.copyWith(
                            color: outline,
                            fontSize: 13,
                          ),
                        ),
                        const SizedBox(height: 18),
                        PinPad(
                          enabled: !_busy,
                          trailing: BiometricButton(
                            gate: _gate,
                            onPressed: _busy
                                ? null
                                : () => _punchWithDevice(employee.id),
                          ),
                          onCompleted: (pin) => _punch(
                            (uuid, location) => _service.punchWithPin(
                              pin,
                              clientUuid: uuid,
                              location: location,
                            ),
                          ),
                        ),
                        const SizedBox(height: 16),
                        ConstrainedBox(
                          constraints: const BoxConstraints(maxWidth: 360),
                          child: _TodayStatus(today: _today),
                        ),
                      ],
                    ),
                  ),
                ),
              ],
            ),
          ),
        ),
        if (_busy)
          const ColoredBox(
            color: Color(0x66000000),
            child: Center(child: CircularProgressIndicator()),
          ),
      ],
    );
  }
}

/// Lo que ya registró hoy, bajo el teclado; nada si aún no checa.
class _TodayStatus extends StatelessWidget {
  const _TodayStatus({required this.today});

  final AttendanceDay? today;

  @override
  Widget build(BuildContext context) {
    final day = today;
    if (day == null || day.checkIn == null) return const SizedBox.shrink();
    final outline = Theme.of(context).colorScheme.outline;
    final late = day.status == 'late';

    return Container(
      padding: const EdgeInsets.symmetric(horizontal: 14, vertical: 12),
      decoration: BoxDecoration(
        borderRadius: BorderRadius.circular(Radii.card),
        border: Border.all(color: BrandColors.of(context).neutrals.line),
      ),
      child: Row(
        children: [
          Expanded(
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  day.checkOut != null
                      ? 'Jornada registrada'
                      : 'Entrada registrada',
                  style: const TextStyle(fontWeight: FontWeight.w600),
                ),
                Text(
                  day.checkOut != null
                      ? 'Entrada ${day.checkIn} · Salida ${day.checkOut}'
                      : 'Hoy a las ${day.checkIn}',
                  style: TextStyle(fontSize: 12, color: outline),
                ),
              ],
            ),
          ),
          StatusBadge(
            late ? 'Tarde' : 'Puntual',
            late ? StatusColors.late : StatusColors.onTime,
          ),
        ],
      ),
    );
  }
}
