import 'package:flutter/material.dart';
import 'package:go_router/go_router.dart';
import 'package:intl/intl.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';
import 'package:url_launcher/url_launcher.dart';

import '../../core/api/api_client.dart';
import '../../core/api/api_exception.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// Un aviso completo (al tocar su notificación o en la lista). Abrirlo lo marca leído,
/// así sube el "Lo leyeron" del panel y deja de contar en la campana.
class AnnouncementScreen extends StatelessWidget {
  const AnnouncementScreen({super.key, required this.api, required this.id});

  final ApiClient api;
  final int id;

  Future<Map<String, dynamic>> _load() async {
    try {
      final data =
          (await api.get('notifications/$id')).data as Map<String, dynamic>;
      if (data['read_at'] == null) {
        api.post('notifications/$id/read').ignore();
      }
      return data;
    } on ApiException catch (e) {
      // Ya no es destinatario, se borró o aún no se publica
      if (e.status == 404) {
        throw ApiException('Este aviso ya no está disponible.', status: 404);
      }
      rethrow;
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Aviso')),
    body: AsyncBody<Map<String, dynamic>>(
      load: _load,
      builder: (context, aviso, _) {
        final text = Theme.of(context).textTheme;
        final date = DateTime.parse(
          (aviso['publish_at'] ?? aviso['created_at']) as String,
        ).toLocal();
        final link = aviso['link_url'] as String?;
        return ListView(
          padding: const EdgeInsets.all(20),
          children: [
            Text(aviso['title'] as String, style: text.headlineSmall),
            const SizedBox(height: 6),
            Text(
              DateFormat("d 'de' MMMM y, HH:mm", 'es').format(date),
              style: text.bodySmall?.copyWith(
                color: BrandColors.of(context).neutrals.muted,
              ),
            ),
            const SizedBox(height: 20),
            SelectableText(aviso['body'] as String, style: text.bodyLarge),
            if (link != null && link.isNotEmpty) ...[
              const SizedBox(height: 24),
              FilledButton.icon(
                onPressed: () => _openLink(context, link),
                icon: const Icon(LucideIcons.externalLink, size: 18),
                label: const Text('Abrir enlace'),
              ),
            ],
          ],
        );
      },
    ),
  );
}

/// Bandeja de avisos del empleado: todos los que le llegaron, leídos o no,
/// de 25 en 25. Tocar uno abre el aviso completo (y lo marca leído).
class AnnouncementsScreen extends StatefulWidget {
  const AnnouncementsScreen({super.key, required this.api});

  final ApiClient api;

  @override
  State<AnnouncementsScreen> createState() => _AnnouncementsScreenState();
}

class _AnnouncementsScreenState extends State<AnnouncementsScreen> {
  final _items = <Map<String, dynamic>>[];
  int _page = 0;
  int _lastPage = 1;
  bool _loadingMore = false;
  int _version = 0;

  /// Primera página (también al volver de un aviso, para que salga leído).
  Future<List<Map<String, dynamic>>> _load() async {
    final data = (await widget.api.get('notifications?page=1')).data as Map;
    _items
      ..clear()
      ..addAll((data['data'] as List).cast<Map<String, dynamic>>());
    _page = 1;
    _lastPage = (data['last_page'] as num?)?.toInt() ?? 1;
    return _items;
  }

  Future<void> _more() async {
    setState(() => _loadingMore = true);
    try {
      final data =
          (await widget.api.get('notifications?page=${_page + 1}')).data as Map;
      _items.addAll((data['data'] as List).cast<Map<String, dynamic>>());
      _page++;
    } on ApiException catch (e) {
      if (mounted) showMessage(context, e.message);
    } finally {
      if (mounted) setState(() => _loadingMore = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Avisos')),
    body: AsyncBody<List<Map<String, dynamic>>>(
      key: ValueKey(_version),
      load: _load,
      builder: (context, items, _) => items.isEmpty
          ? ListView(
              children: const [
                EmptyState(
                  icon: LucideIcons.megaphone,
                  message: 'Aún no te han enviado avisos.',
                ),
              ],
            )
          : ListView.separated(
              padding: const EdgeInsets.all(16),
              itemCount: items.length + (_page < _lastPage ? 1 : 0),
              separatorBuilder: (_, _) => const SizedBox(height: 8),
              itemBuilder: (context, i) {
                if (i == items.length) {
                  return Center(
                    child: _loadingMore
                        ? const Padding(
                            padding: EdgeInsets.all(8),
                            child: CircularProgressIndicator(),
                          )
                        : TextButton(
                            onPressed: _more,
                            child: const Text('Ver avisos anteriores'),
                          ),
                  );
                }
                final item = items[i];
                final unread = (item['pivot'] as Map?)?['read_at'] == null;
                return Card(
                  child: ListTile(
                    leading: Icon(
                      LucideIcons.megaphone,
                      color: unread
                          ? Theme.of(context).colorScheme.primary
                          : BrandColors.of(context).neutrals.muted,
                    ),
                    title: Text(
                      item['title'] as String,
                      style: TextStyle(
                        fontWeight: unread ? FontWeight.w700 : FontWeight.w500,
                      ),
                    ),
                    subtitle: Text(
                      '${_date(item)} · ${item['body']}',
                      maxLines: 2,
                      overflow: TextOverflow.ellipsis,
                    ),
                    trailing: unread
                        ? Icon(
                            Icons.circle,
                            size: 10,
                            color: Theme.of(context).colorScheme.primary,
                            semanticLabel: 'Sin leer',
                          )
                        : null,
                    onTap: () async {
                      await context.push('/announcements/${item['id']}');
                      if (mounted) setState(() => _version++);
                    },
                  ),
                );
              },
            ),
    ),
  );
}

/// "6 dic" del aviso (cuando se publicó o, si no era programado, se creó).
String _date(Map<String, dynamic> item) => DateFormat('d MMM', 'es').format(
  DateTime.parse((item['publish_at'] ?? item['created_at']) as String)
      .toLocal(),
);

/// "Noticias empresa": lo que RH publicó para el kiosko, visible para todos
/// hasta su fecha de término. Se lee completo aquí mismo.
class NewsScreen extends StatelessWidget {
  const NewsScreen({super.key, required this.api});

  final ApiClient api;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Noticias')),
    body: AsyncBody<List<Map<String, dynamic>>>(
      load: () async =>
          ((await api.get('news')).data as List).cast<Map<String, dynamic>>(),
      builder: (context, items, _) => items.isEmpty
          ? ListView(
              children: const [
                EmptyState(
                  icon: LucideIcons.newspaper,
                  message: 'No hay noticias de la empresa por ahora.',
                ),
              ],
            )
          : ListView.separated(
              padding: const EdgeInsets.all(16),
              itemCount: items.length,
              separatorBuilder: (_, _) => const SizedBox(height: 12),
              itemBuilder: (context, i) {
                final item = items[i];
                final text = Theme.of(context).textTheme;
                final link = item['link_url'] as String?;
                return Card(
                  child: Padding(
                    padding: const EdgeInsets.all(16),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(item['title'] as String, style: text.titleMedium),
                        const SizedBox(height: 2),
                        Text(
                          _date(item),
                          style: text.bodySmall?.copyWith(
                            color: BrandColors.of(context).neutrals.muted,
                          ),
                        ),
                        const SizedBox(height: 10),
                        SelectableText(item['body'] as String),
                        if (link != null && link.isNotEmpty)
                          Padding(
                            padding: const EdgeInsets.only(top: 8),
                            child: TextButton.icon(
                              onPressed: () => _openLink(context, link),
                              icon: const Icon(
                                LucideIcons.externalLink,
                                size: 16,
                              ),
                              label: const Text('Abrir enlace'),
                            ),
                          ),
                      ],
                    ),
                  ),
                );
              },
            ),
    ),
  );
}

/// Abre el enlace de un aviso en el navegador.
Future<void> _openLink(BuildContext context, String link) async {
  final uri = Uri.tryParse(link);
  final opened =
      uri != null &&
      await launchUrl(
        uri,
        mode: LaunchMode.externalApplication,
      ).catchError((_) => false);
  if (!opened && context.mounted) {
    showMessage(context, 'No se pudo abrir el enlace.');
  }
}
