import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:mobile_scanner/mobile_scanner.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/api/api_exception.dart';
import '../../models/punch_result.dart';
import '../auth/session_controller.dart';
import '../punch/pin_pad.dart';
import '../punch/punch_result_dialog.dart';
import 'kiosk_service.dart';

/// Modo kiosko: el celular del admin checa a otros empleados escaneando el QR
/// de su credencial (generada en el panel) o con número de empleado + PIN.
class KioskScreen extends StatefulWidget {
  const KioskScreen({
    super.key,
    required this.session,
    this.service,
    this.scanner,
  });

  final SessionController session;
  final KioskService? service;

  /// Vista de la cámara; los tests la reemplazan (no hay cámara en el simulador de pruebas).
  final Widget Function(ValueChanged<String> onCode)? scanner;

  @override
  State<KioskScreen> createState() => _KioskScreenState();
}

class _KioskScreenState extends State<KioskScreen> {
  late final KioskService _service =
      widget.service ?? KioskService(widget.session.api);
  final _number = TextEditingController();
  bool _busy = false;

  @override
  void dispose() {
    _number.dispose();
    super.dispose();
  }

  Future<void> _punch(Future<PunchResult> Function() send) async {
    if (_busy) return;
    setState(() => _busy = true);
    try {
      final result = await send();
      if (!mounted) return;
      setState(() => _busy = false);
      await showPunchResult(context, result);
    } on ApiException catch (error) {
      _show(error.message);
    } catch (_) {
      _show('No se pudo registrar la asistencia. Intenta de nuevo.');
    } finally {
      if (mounted && _busy) setState(() => _busy = false);
    }
  }

  void _show(String message) {
    if (!mounted) return;
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(message)));
  }

  // Mientras se registra o se ve el resultado se ignoran más lecturas del mismo QR
  void _onCode(String code) => _punch(() => _service.punchWithQr(code));

  void _onPin(String pin) {
    final number = _number.text.trim();
    if (number.isEmpty) {
      _show('Escribe el número de empleado.');
      return;
    }
    _punch(() => _service.punchWithPin(number, pin))
        .then((_) => _number.clear());
  }

  @override
  Widget build(BuildContext context) {
    final user = widget.session.user;
    // Sin ficha de empleado el modo kiosko es su pantalla principal
    final standalone = user?.employee == null;

    return DefaultTabController(
      length: 2,
      child: Scaffold(
        appBar: AppBar(
          automaticallyImplyLeading: false,
          leading: standalone
              ? null
              : IconButton(
                  icon: const Icon(LucideIcons.arrowLeft),
                  onPressed: () => context.go('/'),
                ),
          title: Text('Modo kiosko · ${user?.companyName ?? ''}'),
          actions: [
            if (standalone)
              PopupMenuButton<String>(
                onSelected: (_) => widget.session.logout(),
                itemBuilder: (_) => const [
                  PopupMenuItem(value: 'logout', child: Text('Cerrar sesión')),
                ],
              ),
          ],
          bottom: const TabBar(
            tabs: [
              Tab(icon: Icon(LucideIcons.scanQrCode), text: 'Credencial QR'),
              Tab(icon: Icon(LucideIcons.grid3x3), text: 'Número + PIN'),
            ],
          ),
        ),
        // Sin SafeArea el texto de abajo queda debajo de los botones de Android
        body: SafeArea(
          top: false,
          child: Stack(
            children: [
              TabBarView(
                physics: const NeverScrollableScrollPhysics(),
                children: [
                  _QrTab(
                    paused: _busy,
                    scanner:
                        widget.scanner ??
                        (onCode) => _CameraScanner(onCode: onCode),
                    onCode: _onCode,
                  ),
                  SingleChildScrollView(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      children: [
                        TextField(
                          key: const Key('kiosk-employee-number'),
                          controller: _number,
                          decoration: const InputDecoration(
                            labelText: 'Número de empleado',
                            hintText: 'Ej. 6 o ALDE-0006',
                            border: OutlineInputBorder(),
                          ),
                        ),
                        const SizedBox(height: 24),
                        PinPad(enabled: !_busy, onCompleted: _onPin),
                      ],
                    ),
                  ),
                ],
              ),
              if (_busy)
                const ColoredBox(
                  color: Color(0x66000000),
                  child: Center(child: CircularProgressIndicator()),
                ),
            ],
          ),
        ),
      ),
    );
  }
}

class _QrTab extends StatelessWidget {
  const _QrTab({
    required this.paused,
    required this.scanner,
    required this.onCode,
  });

  final bool paused;
  final Widget Function(ValueChanged<String> onCode) scanner;
  final ValueChanged<String> onCode;

  @override
  Widget build(BuildContext context) => Column(
    children: [
      Expanded(
        child: scanner((code) {
          if (!paused) onCode(code);
        }),
      ),
      const Padding(
        padding: EdgeInsets.all(16),
        child: Text(
          'Apunta la cámara al código QR de la credencial',
          textAlign: TextAlign.center,
        ),
      ),
    ],
  );
}

class _CameraScanner extends StatefulWidget {
  const _CameraScanner({required this.onCode});

  final ValueChanged<String> onCode;

  @override
  State<_CameraScanner> createState() => _CameraScannerState();
}

class _CameraScannerState extends State<_CameraScanner> {
  final _controller = MobileScannerController(
    formats: const [BarcodeFormat.qrCode],
  );
  String? _last;
  DateTime _lastAt = DateTime(2000);

  @override
  void dispose() {
    _controller.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => MobileScanner(
    controller: _controller,
    onDetect: (capture) {
      final code = capture.barcodes.firstOrNull?.rawValue;
      if (code == null) return;
      // La cámara lee el mismo QR muchas veces por segundo
      final now = DateTime.now();
      if (code == _last &&
          now.difference(_lastAt) < const Duration(seconds: 5)) {
        return;
      }
      _last = code;
      _lastAt = now;
      widget.onCode(code);
    },
  );
}
