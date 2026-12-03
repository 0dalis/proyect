import 'package:flutter/material.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/theme.dart';
import 'biometric_gate.dart';
import 'pin_pad.dart';

/// Tecla de huella / Face ID. No aparece si el celular no tiene
/// biometría ni bloqueo de pantalla: ahí solo se usa el teclado.
class BiometricButton extends StatefulWidget {
  const BiometricButton({
    super.key,
    required this.gate,
    required this.onPressed,
  });

  final BiometricGate gate;
  final VoidCallback? onPressed;

  @override
  State<BiometricButton> createState() => _BiometricButtonState();
}

class _BiometricButtonState extends State<BiometricButton> {
  late final Future<bool> _available = widget.gate.isAvailable();

  @override
  Widget build(BuildContext context) {
    return FutureBuilder<bool>(
      future: _available,
      builder: (context, snapshot) {
        // Sin huella ni bloqueo: el hueco se queda para que el 0 no se recorra
        if (snapshot.data != true) {
          return const SizedBox(height: PadKey.height);
        }

        // Tecla sólida del color de la empresa, junto al 0
        final brand = BrandColors.of(context);
        return Tooltip(
          message: 'Registrar con huella o rostro',
          child: PadKey(
            semantics: 'Registrar con huella o rostro',
            color: brand.brand,
            foreground: brand.onBrand,
            onPressed: widget.onPressed,
            child: const Icon(LucideIcons.fingerprint, size: 28),
          ),
        );
      },
    );
  }
}
