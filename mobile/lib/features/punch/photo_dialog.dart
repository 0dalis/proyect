import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';

/// Foto opcional que complementa la checada. Omitirla no afecta el registro.
Future<void> showOptionalPhoto(
  BuildContext context, {
  required Future<void> Function(XFile photo) upload,
}) async {
  final take = await showDialog<bool>(
    context: context,
    builder: (dialogContext) => AlertDialog(
      icon: const Icon(Icons.photo_camera_outlined, size: 48),
      title: Row(
        children: [
          const Expanded(child: Text('¿Agregar una foto a tu registro?')),
          IconButton(
            tooltip: 'Cerrar',
            icon: const Icon(Icons.close),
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
          icon: const Icon(Icons.camera_alt),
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
