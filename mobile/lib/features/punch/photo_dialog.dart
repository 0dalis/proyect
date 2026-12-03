import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

/// Foto opcional que complementa la checada. Omitirla no afecta el registro.
Future<void> showOptionalPhoto(
  BuildContext context, {
  required Future<void> Function(XFile photo) upload,
}) async {
  final take = await showDialog<bool>(
    context: context,
    builder: (dialogContext) => AlertDialog(
      icon: const Icon(LucideIcons.camera, size: 48),
      title: Row(
        children: [
          const Expanded(child: Text('¿Agregar una foto a tu registro?')),
          IconButton(
            tooltip: 'Cerrar',
            icon: const Icon(LucideIcons.x),
            onPressed: () => Navigator.of(dialogContext).pop(false),
          ),
        ],
      ),
      content: const Text(
        'Es opcional. Complementa tu registro de asistencia.',
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.of(dialogContext).pop(false),
          child: const Text('Omitir'),
        ),
        FilledButton.icon(
          onPressed: () => Navigator.of(dialogContext).pop(true),
          icon: const Icon(LucideIcons.camera),
          label: const Text('Tomar foto'),
        ),
      ],
    ),
  );

  if (take != true || !context.mounted) return;

  final messenger = ScaffoldMessenger.of(context);
  try {
    final photo = await ImagePicker().pickImage(
      source: ImageSource.camera,
      preferredCameraDevice: CameraDevice.front,
      imageQuality: 70,
      maxWidth: 1280,
    );
    if (photo == null) return;

    await upload(photo);
    messenger.showSnackBar(
      const SnackBar(content: Text('Foto agregada a tu registro')),
    );
  } catch (_) {
    messenger.showSnackBar(
      const SnackBar(
        content: Text(
          'No se pudo subir la foto. Tu asistencia sí quedó registrada.',
        ),
      ),
    );
  }
}
