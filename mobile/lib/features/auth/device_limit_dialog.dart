import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import 'session_controller.dart';

/// "Tienes tu sesión abierta en 2 dispositivos". Devuelve true si el
/// empleado decide continuar aquí (se cierra la sesión del más antiguo).
class DeviceLimitDialog extends StatelessWidget {
  const DeviceLimitDialog({super.key, required this.devices});

  final List<SessionDevice> devices;

  static Future<bool> show(
    BuildContext context,
    List<SessionDevice> devices,
  ) async =>
      await showDialog<bool>(
        context: context,
        barrierDismissible: false,
        builder: (_) => DeviceLimitDialog(devices: devices),
      ) ??
      false;

  @override
  Widget build(BuildContext context) {
    final format = DateFormat("d 'de' MMMM, HH:mm", 'es_MX');

    return AlertDialog(
      icon: const Icon(LucideIcons.monitorSmartphone),
      title: const Text('Tienes tu sesión abierta en 2 dispositivos'),
      content: Column(
        mainAxisSize: MainAxisSize.min,
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          for (final device in devices)
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: Icon(
                device.platform == 'ios'
                    ? LucideIcons.smartphone
                    : LucideIcons.smartphone,
              ),
              title: Text(device.name),
              subtitle: device.lastUsedAt == null
                  ? null
                  : Text('Último uso: ${format.format(device.lastUsedAt!)}'),
            ),
          const SizedBox(height: 8),
          const Text(
            'Para entrar aquí, cierra sesión en alguno de ellos, o continúa y se '
            'cerrará automáticamente la sesión del dispositivo más antiguo.',
          ),
        ],
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(context).pop(false),
          child: const Text('Cancelar'),
        ),
        FilledButton(
          onPressed: () => Navigator.of(context).pop(true),
          child: const Text('Continuar aquí'),
        ),
      ],
    );
  }
}
