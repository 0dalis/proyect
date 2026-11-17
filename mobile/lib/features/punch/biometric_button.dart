import 'package:flutter/material.dart';

import 'biometric_gate.dart';

/// Botón flotante de huella / Face ID. No aparece si el celular no tiene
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
        if (snapshot.data != true) return const SizedBox(width: 92, height: 92);

        // Tecla redonda del teclado, junto al 0 (como el desbloqueo del celular)
        final primary = Theme.of(context).colorScheme.primary;
        return Padding(
          padding: const EdgeInsets.all(8),
          child: SizedBox.square(
            dimension: 76,
            child: Tooltip(
              message: 'Registrar con huella o rostro',
              child: FilledButton(
                style: FilledButton.styleFrom(
                  shape: const CircleBorder(),
                  padding: EdgeInsets.zero,
                  minimumSize: const Size.square(76),
                  backgroundColor: primary,
                ),
                onPressed: widget.onPressed,
                child: const Icon(
                  Icons.fingerprint,
                  size: 38,
                  color: Colors.white,
                ),
              ),
            ),
          ),
        );
      },
    );
  }
}
