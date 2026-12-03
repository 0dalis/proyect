import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/config.dart';
import '../../core/theme.dart';

/// Teclado numérico para checar con el PIN de 6 dígitos: teclas cuadradas
/// en cuadrícula y el avance del PIN como rayitas.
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
    final scheme = Theme.of(context).colorScheme;
    final n = BrandColors.of(context).neutrals;

    Widget key(String digit) => PadKey(
      semantics: digit,
      onPressed: widget.enabled ? () => _tap(digit) : null,
      child: Text(
        digit,
        style: const TextStyle(fontSize: 26, fontWeight: FontWeight.w500),
      ),
    );

    Widget row(List<Widget> keys) => Row(
      children: [
        for (final (i, k) in keys.indexed) ...[
          if (i > 0) const SizedBox(width: 8),
          Expanded(child: k),
        ],
      ],
    );

    return ConstrainedBox(
      constraints: const BoxConstraints(maxWidth: 360),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Semantics(
            label: 'PIN: ${_pin.length} de ${AppConfig.pinLength} dígitos',
            child: Row(
              mainAxisAlignment: MainAxisAlignment.center,
              children: [
                for (var i = 0; i < AppConfig.pinLength; i++)
                  AnimatedContainer(
                    duration: const Duration(milliseconds: 120),
                    margin: const EdgeInsets.symmetric(horizontal: 5),
                    width: 30,
                    height: 4,
                    decoration: BoxDecoration(
                      color: i < _pin.length ? scheme.onSurface : n.line,
                      borderRadius: BorderRadius.circular(2),
                    ),
                  ),
              ],
            ),
          ),
          const SizedBox(height: 20),
          for (final digits in const [
            ['1', '2', '3'],
            ['4', '5', '6'],
            ['7', '8', '9'],
          ]) ...[
            row([for (final d in digits) key(d)]),
            const SizedBox(height: 8),
          ],
          // Borrar a la izquierda; la huella / Face ID abajo a la derecha
          row([
            PadKey(
              semantics: 'Borrar',
              ghost: true,
              onPressed: widget.enabled ? _delete : null,
              child: const Icon(LucideIcons.delete),
            ),
            key('0'),
            widget.trailing ?? const SizedBox(height: PadKey.height),
          ]),
        ],
      ),
    );
  }
}

/// Tecla del teclado: rectángulo de esquinas de 12 px. [color] la rellena
/// (la huella); [ghost] la deja sin fondo (borrar).
class PadKey extends StatelessWidget {
  const PadKey({
    super.key,
    required this.semantics,
    required this.onPressed,
    required this.child,
    this.ghost = false,
    this.color,
    this.foreground,
  });

  static const height = 60.0;

  final String semantics;
  final VoidCallback? onPressed;
  final Widget child;
  final bool ghost;
  final Color? color;
  final Color? foreground;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final n = BrandColors.of(context).neutrals;
    final fill = color ?? (ghost ? Colors.transparent : n.key);

    return SizedBox(
      height: height,
      child: Semantics(
        button: true,
        label: semantics,
        excludeSemantics: true,
        child: Material(
          color: fill,
          shape: RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(Radii.card),
            side: ghost || color != null
                ? BorderSide.none
                : BorderSide(color: n.line),
          ),
          clipBehavior: Clip.antiAlias,
          child: InkWell(
            onTap: onPressed,
            child: Center(
              child: IconTheme.merge(
                data: IconThemeData(
                  color: foreground ?? (ghost ? n.muted : scheme.onSurface),
                ),
                child: DefaultTextStyle.merge(
                  style: TextStyle(color: foreground ?? scheme.onSurface),
                  child: child,
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
