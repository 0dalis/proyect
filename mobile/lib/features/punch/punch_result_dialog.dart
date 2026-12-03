import 'dart:async';

import 'package:flutter/material.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/config.dart';
import '../../models/punch_result.dart';

/// Modal con el resultado de la checada; se cierra solo a los pocos segundos.
Future<void> showPunchResult(
  BuildContext context,
  PunchResult result, {
  Duration duration = const Duration(seconds: AppConfig.resultSeconds),
}) {
  return showDialog<void>(
    context: context,
    builder: (dialogContext) =>
        _AutoClose(duration: duration, child: _ResultView(result)),
  );
}

class _AutoClose extends StatefulWidget {
  const _AutoClose({required this.duration, required this.child});

  final Duration duration;
  final Widget child;

  @override
  State<_AutoClose> createState() => _AutoCloseState();
}

class _AutoCloseState extends State<_AutoClose> {
  late final Timer _timer;

  @override
  void initState() {
    super.initState();
    // Si el empleado ya lo cerró, el widget no está montado y no se hace pop
    _timer = Timer(widget.duration, () {
      if (mounted) Navigator.of(context).pop();
    });
  }

  @override
  void dispose() {
    _timer.cancel();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) => widget.child;
}

class _ResultView extends StatelessWidget {
  const _ResultView(this.result);

  final PunchResult result;

  @override
  Widget build(BuildContext context) {
    final text = Theme.of(context).textTheme;
    final colors = Theme.of(context).colorScheme;

    final String title;
    final String? detail;
    if (result.deferred) {
      title = 'Tu registro está en proceso';
      detail = result.message;
    } else {
      title =
          '${result.isCheckIn ? 'Entrada' : 'Salida'} ${result.localTime ?? ''}'
              .trim();
      detail = [
        if (result.statusLabel != null) result.statusLabel!,
        if (result.minutesLate > 0) '${result.minutesLate} min',
        if (result.duplicate) 'ya estaba registrada',
      ].join(' · ');
    }

    return AlertDialog(
      icon: Icon(
        result.deferred ? LucideIcons.clock : LucideIcons.circleCheck,
        size: 64,
        color: result.deferred ? colors.secondary : colors.primary,
      ),
      title: Text(result.employeeName, textAlign: TextAlign.center),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Text(title, style: text.headlineSmall, textAlign: TextAlign.center),
          if (detail != null && detail.isNotEmpty) ...[
            const SizedBox(height: 8),
            Text(detail, style: text.bodyLarge, textAlign: TextAlign.center),
          ],
        ],
      ),
    );
  }
}
