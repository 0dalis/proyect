import 'package:flutter/material.dart';
import 'package:flutter/services.dart';

import '../../core/config.dart';

/// Teclado numérico grande para checar con el PIN de 6 dígitos.
class PinPad extends StatefulWidget {
  const PinPad({
    super.key,
    required this.onCompleted,
    this.enabled = true,
    this.trailing,
  });

  final ValueChanged<String> onCompleted;
  final bool enabled;

  /// Tecla de abajo a la derecha (la huella / Face ID); vacía si es null.
  final Widget? trailing;

  @override
  State<PinPad> createState() => _PinPadState();
}

class _PinPadState extends State<PinPad> {
  String _pin = '';

  void _tap(String digit) {
    if (!widget.enabled || _pin.length >= AppConfig.pinLength) return;
    HapticFeedback.selectionClick();
    setState(() => _pin += digit);

    if (_pin.length == AppConfig.pinLength) {
      final pin = _pin;
      setState(() => _pin = '');
      widget.onCompleted(pin);
    }
  }

  void _delete() {
    if (!widget.enabled || _pin.isEmpty) return;
    HapticFeedback.selectionClick();
    setState(() => _pin = _pin.substring(0, _pin.length - 1));
  }

  @override
  Widget build(BuildContext context) {
    final colors = Theme.of(context).colorScheme;

    Widget key(String digit) => _PadButton(
      label: Text(digit, style: Theme.of(context).textTheme.headlineMedium),
      semantics: digit,
      onPressed: widget.enabled ? () => _tap(digit) : null,
    );

    return Column(
      mainAxisSize: MainAxisSize.min,
      children: [
        Semantics(
          label: 'PIN: ${_pin.length} de ${AppConfig.pinLength} dígitos',
          child: Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [
              for (var i = 0; i < AppConfig.pinLength; i++)
                Container(
                  margin: const EdgeInsets.symmetric(horizontal: 8),
                  width: 16,
                  height: 16,
                  decoration: BoxDecoration(
                    shape: BoxShape.circle,
                    color: i < _pin.length
                        ? colors.primary
                        : Colors.transparent,
                    border: Border.all(color: colors.primary, width: 2),
                  ),
                ),
            ],
          ),
        ),
        const SizedBox(height: 24),
        for (final row in const [
          ['1', '2', '3'],
          ['4', '5', '6'],
          ['7', '8', '9'],
        ])
          Row(
            mainAxisAlignment: MainAxisAlignment.center,
            children: [for (final d in row) key(d)],
          ),
        Row(
          mainAxisAlignment: MainAxisAlignment.center,
          children: [
            // Borrar a la izquierda; la huella / Face ID abajo a la derecha
            _PadButton(
              label: const Icon(Icons.backspace_outlined),
              semantics: 'Borrar',
              onPressed: widget.enabled ? _delete : null,
            ),
            key('0'),
            widget.trailing ?? const SizedBox(width: _PadButton.size + 16),
          ],
        ),
      ],
    );
  }
}

class _PadButton extends StatelessWidget {
  const _PadButton({
    required this.label,
    required this.semantics,
    required this.onPressed,
  });

  static const size = 76.0;

  final Widget label;
  final String semantics;
  final VoidCallback? onPressed;

  @override
  Widget build(BuildContext context) {
    return Padding(
      padding: const EdgeInsets.all(8),
      child: SizedBox(
        width: size,
        height: size,
        child: Semantics(
          button: true,
          label: semantics,
          excludeSemantics: true,
          child: FilledButton.tonal(
            style: FilledButton.styleFrom(
              shape: const CircleBorder(),
              padding: EdgeInsets.zero,
            ),
            onPressed: onPressed,
            child: label,
          ),
        ),
      ),
    );
  }
}
