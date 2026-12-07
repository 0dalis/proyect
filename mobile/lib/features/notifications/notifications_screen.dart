import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/api/api_client.dart';
import '../../core/notification_route.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// 15. Notificaciones (la misma campana del panel): solicitudes aprobadas o
/// rechazadas, avisos y eventos. Pestañas Todas / Pendientes / Leídas.
class NotificationsScreen extends StatefulWidget {
  const NotificationsScreen({
    super.key,
    required this.api,
    this.onChanged,
    this.showBack = false,
  });

  final ApiClient api;

  /// Avisa al shell para actualizar el número de la campana.
  final VoidCallback? onChanged;
  final bool showBack;

  @override
  State<NotificationsScreen> createState() => _NotificationsScreenState();
}

class _NotificationsScreenState extends State<NotificationsScreen> {
  int _tab = 0;
  int _version = 0;

  Future<List<Map<String, dynamic>>> _load() async {
    final data =
        (await widget.api.get(
              'panel-notifications?per_page=50${_tab == 1 ? '&unread=1' : ''}',
            )).data
            as Map;
    final items = (data['data'] as List).cast<Map<String, dynamic>>();
    return _tab == 2
        ? items.where((n) => n['read_at'] != null).toList()
        : items;
  }

  /// Marca leída y abre lo que trata (el aviso, el evento, la solicitud) si tiene pantalla.
  Future<void> _open(Map<String, dynamic> item) async {
    await _read(item);
    final route = notificationRoute(item);
    if (route == '/notifications' || !mounted) return;
    await context.push(route);
    widget.onChanged?.call();
    if (mounted) setState(() => _version++);
  }

  Future<void> _read(Map<String, dynamic> item) async {
    if (item['read_at'] != null) return;
    await runAction(
      context,
      () => widget.api.post('panel-notifications/${item['id']}/read'),
    );
    widget.onChanged?.call();
    setState(() => _version++);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(
      title: const Text('Notificaciones'),
      automaticallyImplyLeading: widget.showBack,
    ),
    body: Column(
      children: [
        Padding(
          padding: const EdgeInsets.symmetric(horizontal: 16),
          child: SegmentedButton<int>(
            segments: const [
              ButtonSegment(value: 0, label: Text('Todas')),
              ButtonSegment(value: 1, label: Text('Pendientes')),
              ButtonSegment(value: 2, label: Text('Leídas')),
            ],
            selected: {_tab},
            onSelectionChanged: (s) => setState(() => _tab = s.first),
          ),
        ),
        Expanded(
          child: AsyncBody<List<Map<String, dynamic>>>(
            key: ValueKey('$_tab-$_version'),
            load: _load,
            builder: (context, items, _) => items.isEmpty
                ? ListView(
                    children: const [
                      EmptyState(
                        icon: LucideIcons.bell,
                        message: 'No tienes notificaciones.',
                      ),
                    ],
                  )
                : ListView.separated(
                    padding: const EdgeInsets.all(16),
                    itemCount: items.length,
                    separatorBuilder: (_, _) => const SizedBox(height: 8),
                    itemBuilder: (context, i) => _NotificationTile(
                      item: items[i],
                      onTap: () => _open(items[i]),
                    ),
                  ),
          ),
        ),
        SafeArea(
          top: false,
          child: Padding(
            padding: const EdgeInsets.all(16),
            child: FilledButton(
              onPressed: () async {
                if (await runAction(
                  context,
                  () => widget.api.post('panel-notifications/read-all'),
                )) {
                  widget.onChanged?.call();
                  setState(() => _version++);
                }
              },
              child: const Text('Marcar todas como leídas'),
            ),
          ),
        ),
      ],
    ),
  );
}

class _NotificationTile extends StatelessWidget {
  const _NotificationTile({required this.item, required this.onTap});

  final Map<String, dynamic> item;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) {
    final (icon, color) = switch (item['type']) {
      'request_approved' => (LucideIcons.circleCheck, StatusColors.onTime),
      'request_rejected' => (LucideIcons.circleX, StatusColors.absent),
      'request_submitted' => (LucideIcons.clock, StatusColors.pending),
      'event' => (LucideIcons.calendar, StatusColors.excused),
      _ => (LucideIcons.megaphone, Theme.of(context).colorScheme.primary),
    };
    final unread = item['read_at'] == null;
    final created = DateTime.tryParse('${item['created_at']}')?.toLocal();

    return Card(
      child: ListTile(
        onTap: onTap,
        leading: CircleAvatar(
          backgroundColor: color.withValues(alpha: 0.12),
          child: Icon(icon, color: color),
        ),
        title: Text(
          item['title'] as String? ?? '',
          style: TextStyle(
            fontWeight: unread ? FontWeight.w700 : FontWeight.w500,
          ),
        ),
        subtitle: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            if ((item['body'] as String?)?.isNotEmpty ?? false)
              Text(
                item['body'] as String,
                maxLines: 3,
                overflow: TextOverflow.ellipsis,
              ),
            if (created != null)
              Text(
                DateFormat("d MMM, HH:mm", 'es_MX').format(created),
                style: TextStyle(
                  fontSize: 11,
                  color: Theme.of(context).colorScheme.outline,
                ),
              ),
          ],
        ),
        trailing: unread
            ? Container(
                width: 10,
                height: 10,
                decoration: BoxDecoration(color: color, shape: BoxShape.circle),
              )
            : null,
      ),
    );
  }
}
