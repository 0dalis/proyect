import 'package:flutter/material.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/api/api_client.dart';
import '../../core/theme.dart';
import '../../core/widgets.dart';

/// 14. Bonos: avance de cada bono visible para el empleado (me/bonus-progress).
class BonusesScreen extends StatelessWidget {
  const BonusesScreen({super.key, required this.api});

  final ApiClient api;

  @override
  Widget build(BuildContext context) => Scaffold(
    appBar: AppBar(title: const Text('Bonos')),
    body: AsyncBody<List<Map<String, dynamic>>>(
      load: () async {
        final data = (await api.get('me/bonus-progress')).data;
        final list = data is Map
            ? (data['data'] ?? data['rules'] ?? const [])
            : data;
        return (list as List).cast<Map<String, dynamic>>();
      },
      builder: (context, rules, _) {
        if (rules.isEmpty) {
          return ListView(
            children: const [
              EmptyState(
                icon: LucideIcons.trophy,
                message: 'Tu empresa aún no tiene bonos visibles para ti.',
              ),
            ],
          );
        }
        final onTrack = rules.where((r) => r['status'] == 'on_track').toList();

        return ListView(
          padding: const EdgeInsets.all(16),
          children: [
            if (onTrack.isNotEmpty)
              Container(
                padding: const EdgeInsets.all(18),
                decoration: BoxDecoration(
                  color: StatusColors.onTime,
                  borderRadius: BorderRadius.circular(20),
                ),
                child: Row(
                  children: [
                    Expanded(
                      child: Column(
                        crossAxisAlignment: CrossAxisAlignment.start,
                        children: [
                          Text(
                            onTrack.first['name'] as String? ?? 'Bono',
                            style: const TextStyle(
                              color: Colors.white,
                              fontWeight: FontWeight.w800,
                              fontSize: 18,
                            ),
                          ),
                          const SizedBox(height: 4),
                          const Text(
                            '¡Felicidades! Vas en camino de ganarlo este periodo.',
                            style: TextStyle(color: Colors.white),
                          ),
                        ],
                      ),
                    ),
                    const Icon(
                      LucideIcons.trophy,
                      color: Colors.amberAccent,
                      size: 48,
                    ),
                  ],
                ),
              ),
            const SizedBox(height: 16),
            for (final rule in rules) ...[
              _RuleCard(rule: rule),
              const SizedBox(height: 12),
            ],
            Text(
              'Sigue cuidando tu puntualidad y asistencia para seguir obteniendo tus bonos.',
              textAlign: TextAlign.center,
              style: TextStyle(
                color: Theme.of(context).colorScheme.outline,
                fontSize: 12,
              ),
            ),
          ],
        );
      },
    ),
  );
}

class _RuleCard extends StatelessWidget {
  const _RuleCard({required this.rule});

  final Map<String, dynamic> rule;

  @override
  Widget build(BuildContext context) {
    final status = rule['status'] as String? ?? 'pending';
    final (label, color) = switch (status) {
      'on_track' => ('Vas en camino', StatusColors.onTime),
      'lost' => ('No otorgado', StatusColors.absent),
      'no_data' => ('Sin datos aún', StatusColors.rest),
      'not_eligible' => ('No aplica', StatusColors.rest),
      _ => ('En curso', StatusColors.pending),
    };
    // Entró a media ventana: se le exige y paga en proporción a los días que cubre
    final coverage = rule['coverage'] as Map?;
    final value = rule['value'];
    final limit = rule['limit'];
    final amount = rule['amount_now'] ?? rule['amount_next'];

    return SectionCard(
      title: rule['name'] as String? ?? 'Bono',
      trailing: StatusBadge(label, color),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          if (status == 'no_data')
            const Text('Tu avance empieza a contar con tu primera checada.'),
          if (status == 'not_eligible')
            const Text(
              'Este bono solo se gana trabajando el periodo completo.',
            ),
          if (coverage != null && status != 'no_data')
            Text(
              'Proporcional: ${coverage['covered']} de ${coverage['total']} días',
              style: const TextStyle(fontWeight: FontWeight.w600),
            ),
          if (rule['metric_label'] != null)
            Text(
              '${rule['metric_label']}: ${value ?? 0}${limit != null ? ' (límite $limit)' : ''}',
            ),
          if (rule['window'] is Map)
            Text(
              'Periodo: ${(rule['window'] as Map)['label'] ?? '${(rule['window'] as Map)['from']} – ${(rule['window'] as Map)['to']}'}',
              style: TextStyle(
                color: Theme.of(context).colorScheme.outline,
                fontSize: 12,
              ),
            ),
          if (amount != null) ...[
            const SizedBox(height: 6),
            Text(
              rule['amount_type'] == 'percent'
                  ? '$amount% de tu sueldo'
                  : '\$$amount',
              style: TextStyle(fontWeight: FontWeight.w700, color: color),
            ),
          ],
        ],
      ),
    );
  }
}
