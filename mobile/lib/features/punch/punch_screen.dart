import 'dart:async';

import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:intl/intl.dart';
import 'package:uuid/uuid.dart';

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
            onAddPhoto: result.deferred || result.duplicate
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

  /// Foto opcional con la cámara frontal, ligada a la checada.
  Future<bool> _takePhoto(String clientUuid) async {
    final photo = await ImagePicker().pickImage(
      source: ImageSource.camera,
      preferredCameraDevice: CameraDevice.front,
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

    return Stack(
      children: [
        Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.fromLTRB(16, 8, 16, 24),
            child: Column(
              children: [
                Text(
                  '${greeting(_now)}, ${user?.firstName ?? ''}!',
                  style: text.titleLarge?.copyWith(fontWeight: FontWeight.w800),
                ),
                Text(
                  dateLabel,
                  style: text.bodyMedium?.copyWith(color: outline),
                ),
                const SizedBox(height: 4),
                Text(
                  DateFormat('HH:mm').format(_now),
                  style: text.displayLarge?.copyWith(
                    fontWeight: FontWeight.w700,
                    height: 1.1,
                  ),
                ),
                Text(
                  [
                    if (_shiftToday != null)
                      'Entrada $_shiftToday'
                    else if (_today == null)
                      'Hoy no tienes turno',
                    ?employee.officeName,
                  ].join(' · '),
                  style: text.bodyMedium?.copyWith(color: outline),
                ),
                const SizedBox(height: 24),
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
                _TodayStatus(today: _today),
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

/// Línea discreta bajo el teclado: lo que ya registró hoy.
class _TodayStatus extends StatelessWidget {
  const _TodayStatus({required this.today});

  final AttendanceDay? today;

  @override
  Widget build(BuildContext context) {
    final outline = Theme.of(context).colorScheme.outline;
    final day = today;
    if (day == null || day.checkIn == null) {
      return Text(
        'Ingresa tu PIN o usa tu huella para registrar',
        style: TextStyle(color: outline),
      );
    }
    final color = day.status == 'late'
        ? StatusColors.late
        : StatusColors.onTime;
    return Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Icon(Icons.check_circle, size: 18, color: color),
        const SizedBox(width: 6),
        Text(
          day.checkOut != null
              ? 'Entrada ${day.checkIn} · Salida ${day.checkOut}'
              : 'Entrada registrada ${day.checkIn}',
          style: TextStyle(color: color, fontWeight: FontWeight.w600),
        ),
      ],
    );
  }
}
