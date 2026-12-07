import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import 'package:image_picker/image_picker.dart';
import 'package:intl/intl.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/api/api_client.dart';
import '../../core/widgets.dart';
import 'requests_api.dart';

/// Formulario para pedir vacaciones, un permiso, una justificación o home office.
/// [types] limita lo que se puede elegir (p. ej. los 4 tipos de permiso).
class RequestFormScreen extends StatefulWidget {
  const RequestFormScreen({
    super.key,
    required this.api,
    required this.types,
    this.title = 'Nueva solicitud',
    this.initialDate,
    this.attendanceRecordId,
  });

  final ApiClient api;
  final List<String> types;
  final String title;
  final DateTime? initialDate;

  /// Justificación de una checada concreta (retardo o falta del calendario).
  final int? attendanceRecordId;

  @override
  State<RequestFormScreen> createState() => _RequestFormScreenState();
}

class _RequestFormScreenState extends State<RequestFormScreen> {
  final _form = GlobalKey<FormState>();
  final _reason = TextEditingController();
  final _comment = TextEditingController();
  late String _type = widget.types.first;
  late DateTime? _from = widget.initialDate;
  DateTime? _to;
  TimeOfDay? _time;
  XFile? _file;
  bool _sending = false;

  /// Inicio de registro: antes no hay días que pedir ni justificar.
  /// null = aún no checa (solo de hoy en adelante). El backend también lo valida.
  DateTime? _trackedSince;

  @override
  void initState() {
    super.initState();
    widget.api
        .get('me')
        .then((response) {
          final employee = (response.data as Map)['employee'] as Map?;
          if (mounted) {
            setState(
              () => _trackedSince = DateTime.tryParse(
                employee?['tracked_since'] as String? ?? '',
              ),
            );
          }
        })
        .catchError((_) {});
  }

  bool get _usesRange => const {
    'vacation',
    'leave',
    'leave_unpaid',
    'home_office',
    'justification',
  }.contains(_type);
  bool get _usesTime =>
      const {'late_arrival', 'early_departure'}.contains(_type);
  bool get _allowsAttachment =>
      const {
        'justification',
        'late_arrival',
        'early_departure',
        'leave',
        'leave_unpaid',
      }.contains(_type);

  int get _days =>
      _from == null ? 0 : (_to ?? _from!).difference(_from!).inDays + 1;

  @override
  void dispose() {
    _reason.dispose();
    _comment.dispose();
    super.dispose();
  }

  Future<void> _pickDate({required bool start}) async {
    final now = DateTime.now();
    final today = DateTime(now.year, now.month, now.day);
    var firstDate = _type == 'justification'
        ? today.subtract(const Duration(days: 60))
        : today.subtract(const Duration(days: 7));
    final since = _trackedSince ?? today;
    if (since.isAfter(firstDate)) firstDate = since.isAfter(today) ? today : since;
    final lastDate = today.add(const Duration(days: 365));
    var initial = (start ? _from : _to) ?? _from ?? today;
    // El selector truena si la fecha inicial queda fuera del rango
    if (initial.isBefore(firstDate)) initial = firstDate;
    if (initial.isAfter(lastDate)) initial = lastDate;
    final picked = await showDatePicker(
      context: context,
      initialDate: initial,
      firstDate: firstDate,
      lastDate: lastDate,
    );
    if (picked == null) return;
    setState(() {
      if (start) {
        _from = picked;
        if (_to != null && _to!.isBefore(picked)) _to = null;
      } else {
        _to = picked;
      }
    });
  }

  Future<void> _pickFile() async {
    final result = await FilePicker.pickFiles(
      type: FileType.custom,
      allowedExtensions: ['jpg', 'jpeg', 'png', 'pdf'],
    );
    final file = result.firstOrNull;
    if (file == null) return;
    if (await file.xFile.length() > 5 * 1024 * 1024) {
      if (mounted) showMessage(context, 'El archivo pesa más de 5 MB.');
      return;
    }
    setState(() => _file = file.xFile);
  }

  /// Foto en el momento con la cámara trasera (receta, la avería del metro).
  Future<void> _takePhoto() async {
    final photo = await ImagePicker().pickImage(
      source: ImageSource.camera,
      preferredCameraDevice: CameraDevice.rear,
      imageQuality: 70,
      maxWidth: 1600,
    );
    if (photo == null) return;
    setState(() => _file = photo);
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    if (_from == null) {
      showMessage(context, 'Elige la fecha.');
      return;
    }
    if (_usesTime && _time == null) {
      showMessage(context, 'Elige la hora.');
      return;
    }
    if (_type == 'vacation' && _to == null) {
      showMessage(context, 'Elige la fecha de fin.');
      return;
    }

    setState(() => _sending = true);
    final comment = _comment.text.trim();
    final ok = await runAction(
      context,
      () => RequestsApi(widget.api).create(
        type: _type,
        startsOn: ymd(_from!),
        endsOn: _usesRange && _to != null ? ymd(_to!) : null,
        expectedTime: _time == null
            ? null
            : '${_time!.hour.toString().padLeft(2, '0')}:${_time!.minute.toString().padLeft(2, '0')}',
        reason: comment.isEmpty
            ? _reason.text.trim()
            : '${_reason.text.trim()}\n\n$comment',
        attendanceRecordId: widget.attendanceRecordId,
        attachmentPath: _allowsAttachment ? _file?.path : null,
      ),
      success: 'Solicitud enviada. Te avisaremos cuando la revisen.',
    );
    if (!mounted) return;
    setState(() => _sending = false);
    if (ok) Navigator.of(context).pop(true);
  }

  @override
  Widget build(BuildContext context) {
    final dateFormat = DateFormat('d MMM y', 'es_MX');

    return Scaffold(
      appBar: AppBar(title: Text(widget.title)),
      body: Form(
        key: _form,
        child: ListView(
          padding: const EdgeInsets.all(16),
          children: [
            if (widget.types.length > 1) ...[
              DropdownButtonFormField<String>(
                initialValue: _type,
                decoration: const InputDecoration(labelText: 'Tipo'),
                items: [
                  for (final t in widget.types)
                    DropdownMenuItem(
                      value: t,
                      child: Text(requestTypeLabels[t] ?? t),
                    ),
                ],
                onChanged: (v) => setState(() => _type = v!),
              ),
              const SizedBox(height: 16),
            ],
            _DateField(
              label: _usesRange ? 'Fecha de inicio' : 'Fecha',
              value: _from == null ? null : dateFormat.format(_from!),
              onTap: () => _pickDate(start: true),
            ),
            if (_usesRange) ...[
              const SizedBox(height: 16),
              _DateField(
                label: _type == 'vacation'
                    ? 'Fecha de fin'
                    : 'Fecha de fin (opcional)',
                value: _to == null ? null : dateFormat.format(_to!),
                onTap: () => _pickDate(start: false),
              ),
              const SizedBox(height: 8),
              Text(
                'Días solicitados: $_days',
                style: const TextStyle(fontWeight: FontWeight.w600),
              ),
              if (_type == 'vacation' || _type == 'home_office')
                Text(
                  'Solo cuentan tus días laborables (sin descansos ni festivos).',
                  style: TextStyle(
                    fontSize: 12,
                    color: Theme.of(context).colorScheme.outline,
                  ),
                ),
            ],
            if (_usesTime) ...[
              const SizedBox(height: 16),
              _DateField(
                label: _type == 'late_arrival'
                    ? 'Hora a la que llegarás'
                    : 'Hora a la que saldrás',
                value: _time?.format(context),
                icon: LucideIcons.clock,
                onTap: () async {
                  final picked = await showTimePicker(
                    context: context,
                    initialTime: _time ?? const TimeOfDay(hour: 10, minute: 0),
                  );
                  if (picked != null) setState(() => _time = picked);
                },
              ),
            ],
            const SizedBox(height: 16),
            TextFormField(
              controller: _reason,
              maxLength: 300,
              decoration: const InputDecoration(
                labelText: 'Motivo',
                hintText: 'Describe el motivo',
              ),
              validator: (v) =>
                  (v ?? '').trim().isEmpty ? 'Escribe el motivo.' : null,
            ),
            TextFormField(
              controller: _comment,
              maxLines: 3,
              maxLength: 600,
              decoration: const InputDecoration(
                labelText: 'Comentario (opcional)',
              ),
            ),
            if (_allowsAttachment) ...[
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: _takePhoto,
                      icon: const Icon(LucideIcons.camera),
                      label: const Text('Tomar foto'),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: _pickFile,
                      icon: const Icon(LucideIcons.paperclip),
                      label: const Text('Elegir archivo'),
                    ),
                  ),
                ],
              ),
              if (_file != null)
                Row(
                  children: [
                    const Icon(LucideIcons.fileCheck, size: 16),
                    const SizedBox(width: 6),
                    Expanded(
                      child: Text(_file!.name, overflow: TextOverflow.ellipsis),
                    ),
                    IconButton(
                      tooltip: 'Quitar adjunto',
                      icon: const Icon(LucideIcons.x, size: 18),
                      onPressed: () => setState(() => _file = null),
                    ),
                  ],
                ),
              Padding(
                padding: const EdgeInsets.only(top: 4),
                child: Text(
                  'Opcional. Foto o PDF de hasta 5 MB (receta, comprobante).',
                  style: TextStyle(
                    fontSize: 12,
                    color: Theme.of(context).colorScheme.outline,
                  ),
                ),
              ),
            ],
            const SizedBox(height: 24),
            FilledButton(
              onPressed: _sending ? null : _submit,
              child: _sending
                  ? const SizedBox.square(
                      dimension: 22,
                      child: CircularProgressIndicator(
                        strokeWidth: 2.5,
                        color: Colors.white,
                      ),
                    )
                  : const Text('Enviar solicitud'),
            ),
          ],
        ),
      ),
    );
  }
}

class _DateField extends StatelessWidget {
  const _DateField({
    required this.label,
    required this.value,
    required this.onTap,
    this.icon = LucideIcons.calendar,
  });

  final String label;
  final String? value;
  final VoidCallback onTap;
  final IconData icon;

  @override
  Widget build(BuildContext context) => InkWell(
    onTap: onTap,
    borderRadius: BorderRadius.circular(14),
    child: InputDecorator(
      decoration: InputDecoration(labelText: label, suffixIcon: Icon(icon)),
      child: Text(
        value ?? 'Selecciona',
        style: TextStyle(
          color: value == null ? Theme.of(context).colorScheme.outline : null,
        ),
      ),
    ),
  );
}
