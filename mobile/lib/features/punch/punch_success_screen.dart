import 'package:flutter/material.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../../models/punch_result.dart';

/// 5. Asistencia registrada: hora grande, estado y resumen. "Agregar foto" es
/// opcional (evidencia de la checada) y "Continuar" vuelve al inicio.
class PunchSuccessScreen extends StatefulWidget {
  const PunchSuccessScreen({
    super.key,
    required this.result,
    this.onAddPhoto,
    this.footer,
  });

  final PunchResult result;

  /// Toma la foto y la sube; null si no aplica (checada en cola o duplicada).
  final Future<bool> Function()? onAddPhoto;

  /// Plan Free: la oferta de quitar los anuncios viendo un video.
  final Widget? footer;

  @override
  State<PunchSuccessScreen> createState() => _PunchSuccessScreenState();
}

class _PunchSuccessScreenState extends State<PunchSuccessScreen> {
  bool _photoSent = false;

  @override
  Widget build(BuildContext context) {
    final r = widget.result;
    final late = r.minutesLate > 0;
    final color = r.deferred
        ? StatusColors.pending
        : (late ? StatusColors.late : StatusColors.onTime);
    final message = r.deferred
        ? (r.message ??
              'Tu registro quedó guardado y se procesará en unos minutos.')
        : r.duplicate
        ? 'Ya tenías este registro; no se duplicó.'
        : late
        ? 'Llegaste ${r.minutesLate} min tarde. ¡Mañana a tiempo!'
        : r.isCheckIn
        ? 'Excelente trabajo. Llegaste puntual. ¡Sigue así!'
        : '¡Buen trabajo hoy! Descansa.';

    return Scaffold(
      backgroundColor: color.withValues(alpha: 0.08),
      body: SafeArea(
        child: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(
            children: [
              const Spacer(),
              Container(
                width: 120,
                height: 120,
                decoration: BoxDecoration(
                  color: color,
                  shape: BoxShape.circle,
                  boxShadow: [
                    BoxShadow(
                      color: color.withValues(alpha: 0.35),
                      blurRadius: 30,
                    ),
                  ],
                ),
                child: Icon(
                  r.deferred ? LucideIcons.clock : LucideIcons.check,
                  color: Colors.white,
                  size: 72,
                ),
              ),
              const SizedBox(height: 24),
              Text(
                r.deferred
                    ? 'Registro en proceso'
                    : (r.isCheckIn
                          ? '¡Entrada registrada!'
                          : '¡Salida registrada!'),
                textAlign: TextAlign.center,
                style: TextStyle(
                  fontSize: 24,
                  fontWeight: FontWeight.w800,
                  color: color,
                ),
              ),
              if (r.localTime != null)
                Text(
                  r.localTime!,
                  style: const TextStyle(
                    fontSize: 44,
                    fontWeight: FontWeight.w800,
                  ),
                ),
              Text(
                longDate(DateTime.now()),
                style: TextStyle(color: Theme.of(context).colorScheme.outline),
              ),
              const SizedBox(height: 20),
              Container(
                width: double.infinity,
                padding: const EdgeInsets.all(14),
                decoration: BoxDecoration(
                  color: color.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(16),
                ),
                child: Text(
                  message,
                  textAlign: TextAlign.center,
                  style: TextStyle(color: color, fontWeight: FontWeight.w600),
                ),
              ),
              if (!r.deferred && r.statusLabel != null) ...[
                const SizedBox(height: 16),
                SectionCard(
                  title: 'Resumen del día',
                  child: Row(
                    children: [
                      Expanded(
                        child: InfoRow(
                          r.isCheckIn ? 'Entrada' : 'Salida',
                          r.localTime ?? '—',
                        ),
                      ),
                      const SizedBox(width: 16),
                      Expanded(child: InfoRow('Estado', r.statusLabel!)),
                    ],
                  ),
                ),
              ],
              const Spacer(),
              if (widget.onAddPhoto != null && !_photoSent)
                TextButton.icon(
                  onPressed: () async {
                    if (await widget.onAddPhoto!()) {
                      setState(() => _photoSent = true);
                    }
                  },
                  icon: const Icon(LucideIcons.camera),
                  label: const Text('Foto de tu lugar de trabajo (opcional)'),
                ),
              if (_photoSent) const Text('Foto agregada.'),
              ?widget.footer,
              const SizedBox(height: 8),
              FilledButton(
                onPressed: () => Navigator.of(context).pop(),
                child: const Text('Continuar'),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
