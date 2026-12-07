import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/api/api_client.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// 17. Eventos y capacitaciones a los que está invitado.
class EventsScreen extends StatefulWidget {
  const EventsScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<EventsScreen> createState() => _EventsScreenState();
}

class _EventsScreenState extends State<EventsScreen> {
  int _version = 0;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Eventos')),
    body: AsyncBody<List<Map<String, dynamic>>>(
      key: ValueKey(_version),
      load: () async =>
          (((await widget.api.get('my-events')).data as Map)['data'] as List)
              .cast<Map<String, dynamic>>(),
      builder: (context, events, _) => events.isEmpty
          ? ListView(
              children: const [
                EmptyState(
                  icon: LucideIcons.calendarDays,
                  message: 'No tienes eventos próximos.',
                ),
              ],
            )
          : ListView.separated(
              padding: const EdgeInsets.all(16),
              itemCount: events.length,
              separatorBuilder: (_, _) => const SizedBox(height: 12),
              itemBuilder: (context, i) {
                final event = events[i];
                final starts = DateTime.parse(event['starts_at'] as String)
                    .toLocal();
                return Card(
                  clipBehavior: Clip.antiAlias,
                  child: InkWell(
                    onTap: () async {
                      await Navigator.of(context).push(
                        MaterialPageRoute(
                          builder: (_) =>
                              EventDetailScreen(api: widget.api, event: event),
                        ),
                      );
                      setState(() => _version++);
                    },
                    child: Opacity(
                      opacity: event['is_past'] == true ? 0.6 : 1,
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Row(
                          children: [
                            _DateBox(date: starts),
                            const SizedBox(width: 12),
                            Expanded(
                              child: Column(
                                crossAxisAlignment: CrossAxisAlignment.start,
                                children: [
                                  Text(
                                    event['title'] as String,
                                    style: const TextStyle(
                                      fontWeight: FontWeight.w700,
                                    ),
                                  ),
                                  Text(
                                    [
                                      DateFormat(
                                        'HH:mm',
                                        'es_MX',
                                      ).format(starts),
                                      if (event['location'] != null)
                                        event['location'],
                                    ].join(' · '),
                                    style: TextStyle(
                                      color: Theme.of(context)
                                          .colorScheme
                                          .outline,
                                      fontSize: 12,
                                    ),
                                  ),
                                ],
                              ),
                            ),
                            _ResponseBadge(
                              response: event['response'] as String?,
                            ),
                          ],
                        ),
                      ),
                    ),
                  ),
                );
              },
            ),
    ),
  );
}

class _DateBox extends StatelessWidget {
  const _DateBox({required this.date});

  final DateTime date;

  @override
  Widget build(BuildContext context) {
    final primary = Theme.of(context).colorScheme.primary;
    return Container(
      width: 52,
      padding: const EdgeInsets.symmetric(vertical: 8),
      decoration: BoxDecoration(
        color: primary.withValues(alpha: 0.1),
        borderRadius: BorderRadius.circular(12),
      ),
      child: Column(
        children: [
          Text(
            '${date.day}',
            style: TextStyle(
              color: primary,
              fontSize: 20,
              fontWeight: FontWeight.w800,
            ),
          ),
          Text(
            DateFormat('MMM', 'es_MX').format(date).toUpperCase(),
            style: TextStyle(color: primary, fontSize: 11),
          ),
        ],
      ),
    );
  }
}

class _ResponseBadge extends StatelessWidget {
  const _ResponseBadge({required this.response});

  final String? response;

  @override
  Widget build(BuildContext context) => switch (response) {
    'going' => const StatusBadge('Asistiré', StatusColors.onTime),
    'not_going' => const StatusBadge('No asistiré', StatusColors.absent),
    _ => const StatusBadge('Sin confirmar', StatusColors.pending),
  };
}

class EventDetailScreen extends StatefulWidget {
  const EventDetailScreen({super.key, required this.api, required this.event});

  final ApiClient api;
  final Map<String, dynamic> event;

  @override
  State<EventDetailScreen> createState() => _EventDetailScreenState();
}

class _EventDetailScreenState extends State<EventDetailScreen> {
  late Map<String, dynamic> _event = widget.event;
  bool _sending = false;

  Future<void> _respond(String response, [String? reason]) async {
    setState(() => _sending = true);
    await runAction(
      context,
      () async {
        final data = (await widget.api.post('events/${_event['id']}/respond', {
          'response': response,
          'reason': reason,
        })).data;
        setState(() => _event = data as Map<String, dynamic>);
      },
      success: response == 'going'
          ? '¡Listo! Confirmaste tu asistencia.'
          : 'Avisamos que no podrás asistir.',
    );
    if (mounted) setState(() => _sending = false);
  }

  Future<void> _cannotGo() async {
    final controller = TextEditingController();
    final reason = await showDialog<String>(
      context: context,
      builder: (context) => AlertDialog(
        title: const Text('¿No puedes asistir?'),
        content: TextField(
          controller: controller,
          maxLength: 300,
          autofocus: true,
          decoration: const InputDecoration(labelText: 'Cuéntanos por qué'),
        ),
        actions: [
          TextButton(
            onPressed: () => Navigator.pop(context),
            child: const Text('Cancelar'),
          ),
          TextButton(
            onPressed: () => Navigator.pop(context, controller.text.trim()),
            child: const Text('Enviar'),
          ),
        ],
      ),
    );
    if (reason != null && reason.isNotEmpty) {
      await _respond('not_going', reason);
    }
  }

  @override
  Widget build(BuildContext context) {
    final starts = DateTime.parse(_event['starts_at'] as String).toLocal();
    final ends = _event['ends_at'] == null
        ? null
        : DateTime.parse(_event['ends_at'] as String).toLocal();
    final past = _event['is_past'] == true;

    return Scaffold(
      appBar: AppBar(title: const Text('Evento')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          if (_event['image_url'] != null)
            ClipRRect(
              borderRadius: BorderRadius.circular(18),
              child: AspectRatio(
                aspectRatio: 16 / 9,
                child: AuthImage(
                  api: widget.api,
                  url: _event['image_url'] as String?,
                ),
              ),
            ),
          const SizedBox(height: 16),
          Text(
            _event['title'] as String,
            style: const TextStyle(fontSize: 22, fontWeight: FontWeight.w800),
          ),
          const SizedBox(height: 12),
          SectionCard(
            child: Column(
              children: [
                InfoRow(
                  'Fecha',
                  capitalize(
                    DateFormat("EEEE d 'de' MMMM", 'es_MX').format(starts),
                  ),
                ),
                InfoRow(
                  'Horario',
                  '${DateFormat('HH:mm').format(starts)}${ends == null ? '' : ' – ${DateFormat('HH:mm').format(ends)}'}',
                ),
                if (_event['location'] != null)
                  InfoRow('Lugar', _event['location'] as String),
                InfoRow('Tu respuesta', switch (_event['response']) {
                  'going' => 'Asistiré',
                  'not_going' => 'No asistiré',
                  _ => 'Sin confirmar',
                }),
              ],
            ),
          ),
          if (_event['description'] != null) ...[
            const SizedBox(height: 16),
            SectionCard(
              title: 'Descripción',
              child: Text(_event['description'] as String),
            ),
          ],
          const SizedBox(height: 24),
          if (!past) ...[
            if (_event['response'] == 'going')
              // Ya confirmó: una etiqueta, no un botón apagado que parece error
              Container(
                padding: const EdgeInsets.symmetric(vertical: 14),
                decoration: BoxDecoration(
                  color: StatusColors.onTime.withValues(alpha: 0.12),
                  borderRadius: BorderRadius.circular(14),
                ),
                child: const Row(
                  mainAxisAlignment: MainAxisAlignment.center,
                  children: [
                    Icon(LucideIcons.circleCheck, color: StatusColors.onTime),
                    SizedBox(width: 8),
                    Text(
                      'Asistirás',
                      style: TextStyle(
                        color: StatusColors.onTime,
                        fontWeight: FontWeight.w700,
                      ),
                    ),
                  ],
                ),
              )
            else
              FilledButton(
                onPressed: _sending ? null : () => _respond('going'),
                child: const Text('Confirmar asistencia'),
              ),
            TextButton(
              onPressed: _sending ? null : _cannotGo,
              child: Text(
                _event['response'] == 'going'
                    ? '¿Cambió algo? No podré asistir'
                    : '¿No puedes asistir?',
              ),
            ),
          ] else
            const Text('Este evento ya pasó.', textAlign: TextAlign.center),
        ],
      ),
    );
  }
}

/// Un evento por su id (al tocar su notificación): se busca entre mis eventos.
class EventByIdScreen extends StatefulWidget {
  const EventByIdScreen({super.key, required this.api, required this.id});

  final ApiClient api;
  final int id;

  @override
  State<EventByIdScreen> createState() => _EventByIdScreenState();
}

class _EventByIdScreenState extends State<EventByIdScreen> {
  late final Future<Map<String, dynamic>?> _event = () async {
    final events =
        ((await widget.api.get('my-events')).data as Map)['data'] as List;
    return events
        .cast<Map<String, dynamic>>()
        .where((e) => e['id'] == widget.id)
        .firstOrNull;
  }();

  @override
  Widget build(BuildContext context) => FutureBuilder<Map<String, dynamic>?>(
    future: _event,
    builder: (context, snapshot) {
      final event = snapshot.data;
      if (event != null) {
        return EventDetailScreen(api: widget.api, event: event);
      }
      return Scaffold(
        appBar: AppBar(title: const Text('Evento')),
        body: snapshot.connectionState != ConnectionState.done
            ? const Center(child: CircularProgressIndicator())
            : EmptyState(
                icon: LucideIcons.calendarX,
                message: snapshot.hasError
                    ? 'No se pudo cargar. Revisa tu conexión.'
                    : 'Este evento ya no está disponible.',
              ),
      );
    },
  );
}
