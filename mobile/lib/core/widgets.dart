import 'package:flutter/material.dart';
import 'package:intl/intl.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import 'api/api_client.dart';
import 'api/api_exception.dart';
import 'config.dart';
import 'theme.dart';

// ---------------------------------------------------------------------------
// Formatos (es_MX)
// ---------------------------------------------------------------------------

/// "2026-09-28" → DateTime local (mediodía, para no brincar de día por zona horaria).
DateTime parseDay(String ymd) => DateTime.parse('${ymd}T12:00:00');

String ymd(DateTime d) => DateFormat('yyyy-MM-dd').format(d);

String shortDate(String ymdText) =>
    DateFormat('d MMM', 'es_MX').format(parseDay(ymdText));

String capitalize(String text) =>
    text.isEmpty ? text : text[0].toUpperCase() + text.substring(1);

String longDate(DateTime d) =>
    capitalize(DateFormat("EEEE, d 'de' MMMM 'de' y", 'es_MX').format(d));

String greeting(DateTime now) => now.hour < 12
    ? '¡Buenos días'
    : (now.hour < 19 ? '¡Buenas tardes' : '¡Buenas noches');

String hoursLabel(int minutes) {
  final h = minutes ~/ 60;
  final m = minutes % 60;
  return [if (h > 0) '$h h', if (m > 0) '$m min'].join(' ').ifEmpty('0 min');
}

extension on String {
  String ifEmpty(String fallback) => isEmpty ? fallback : this;
}

// ---------------------------------------------------------------------------
// Estados de solicitudes y días
// ---------------------------------------------------------------------------

const requestStatusLabels = {
  'pending': 'En revisión',
  'approved': 'Aprobado',
  'rejected': 'Rechazado',
};

Color requestStatusColor(String status) => switch (status) {
  'approved' => StatusColors.onTime,
  'rejected' => StatusColors.absent,
  _ => StatusColors.pending,
};

const requestTypeLabels = {
  'vacation': 'Vacaciones',
  'leave': 'Falta con goce de sueldo',
  'leave_unpaid': 'Falta sin goce de sueldo',
  'late_arrival': 'Entrada tarde',
  'early_departure': 'Salida anticipada',
  'justification': 'Justificación',
  'home_office': 'Home office',
};

/// Pastilla de color con texto (estado de solicitud, de asistencia...).
class StatusBadge extends StatelessWidget {
  const StatusBadge(this.label, this.color, {super.key});

  factory StatusBadge.request(String status) => StatusBadge(
    requestStatusLabels[status] ?? status,
    requestStatusColor(status),
  );

  final String label;
  final Color color;

  @override
  Widget build(BuildContext context) => Container(
    padding: const EdgeInsets.symmetric(horizontal: 8, vertical: 4),
    decoration: BoxDecoration(
      color: color.withValues(alpha: 0.12),
      borderRadius: BorderRadius.circular(Radii.tag),
    ),
    child: Row(
      mainAxisSize: MainAxisSize.min,
      children: [
        Container(
          width: 6,
          height: 6,
          decoration: BoxDecoration(
            color: color,
            borderRadius: BorderRadius.circular(2),
          ),
        ),
        const SizedBox(width: 6),
        Flexible(
          child: Text(
            label,
            overflow: TextOverflow.ellipsis,
            style: TextStyle(
              color: color,
              fontWeight: FontWeight.w600,
              fontSize: 12,
            ),
          ),
        ),
      ],
    ),
  );
}

// ---------------------------------------------------------------------------
// Contenedores
// ---------------------------------------------------------------------------

/// Tarjeta blanca redondeada de la maqueta con título opcional.
class SectionCard extends StatelessWidget {
  const SectionCard({
    super.key,
    this.title,
    this.trailing,
    required this.child,
    this.padding = const EdgeInsets.all(16),
  });

  final String? title;
  final Widget? trailing;
  final Widget child;
  final EdgeInsets padding;

  @override
  Widget build(BuildContext context) => Card(
    child: Padding(
      padding: padding,
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.stretch,
        children: [
          if (title != null)
            Padding(
              padding: const EdgeInsets.only(bottom: 12),
              child: Row(
                children: [
                  Expanded(
                    child: Text(
                      title!,
                      style: const TextStyle(
                        fontWeight: FontWeight.w700,
                        fontSize: 16,
                      ),
                    ),
                  ),
                  ?trailing,
                ],
              ),
            ),
          child,
        ],
      ),
    ),
  );
}

/// Carga con FutureBuilder: spinner, error con "Reintentar" y deslizar para refrescar.
class AsyncBody<T> extends StatefulWidget {
  const AsyncBody({super.key, required this.load, required this.builder});

  final Future<T> Function() load;
  final Widget Function(
    BuildContext context,
    T data,
    Future<void> Function() reload,
  )
  builder;

  @override
  State<AsyncBody<T>> createState() => _AsyncBodyState<T>();
}

class _AsyncBodyState<T> extends State<AsyncBody<T>> {
  late Future<T> _future = widget.load();

  Future<void> _reload() async {
    final future = widget.load();
    setState(() => _future = future);
    await future.catchError((_) => null as T);
  }

  @override
  Widget build(BuildContext context) => FutureBuilder<T>(
    future: _future,
    builder: (context, snapshot) {
      if (snapshot.connectionState != ConnectionState.done) {
        return const Center(child: CircularProgressIndicator());
      }
      if (snapshot.hasError) {
        final error = snapshot.error;
        return EmptyState(
          icon: LucideIcons.cloudOff,
          message: error is ApiException
              ? error.message
              : 'No se pudo cargar. Revisa tu conexión.',
          action: TextButton(
            onPressed: _reload,
            child: const Text('Reintentar'),
          ),
        );
      }
      return RefreshIndicator(
        onRefresh: _reload,
        child: widget.builder(context, snapshot.data as T, _reload),
      );
    },
  );
}

class EmptyState extends StatelessWidget {
  const EmptyState({
    super.key,
    required this.icon,
    required this.message,
    this.action,
  });

  final IconData icon;
  final String message;
  final Widget? action;

  @override
  Widget build(BuildContext context) => Center(
    child: Padding(
      padding: const EdgeInsets.all(32),
      child: Column(
        mainAxisSize: MainAxisSize.min,
        children: [
          Icon(icon, size: 48, color: Theme.of(context).colorScheme.outline),
          const SizedBox(height: 12),
          Text(
            message,
            textAlign: TextAlign.center,
            style: TextStyle(color: Theme.of(context).colorScheme.outline),
          ),
          ?action,
        ],
      ),
    ),
  );
}

void showMessage(BuildContext context, String message) =>
    ScaffoldMessenger.of(context)
        .showSnackBar(SnackBar(content: Text(message)));

/// Ejecuta una acción con el error del backend como aviso; devuelve true si salió bien.
Future<bool> runAction(
  BuildContext context,
  Future<void> Function() action, {
  String? success,
}) async {
  try {
    await action();
    if (context.mounted && success != null) showMessage(context, success);
    return true;
  } on ApiException catch (e) {
    if (context.mounted) showMessage(context, e.message);
  } catch (_) {
    if (context.mounted) {
      showMessage(context, 'Algo salió mal. Intenta de nuevo.');
    }
  }
  return false;
}

// ---------------------------------------------------------------------------
// Imágenes privadas del backend (logo, avatar, eventos): llevan el token
// ---------------------------------------------------------------------------

class AuthImage extends StatelessWidget {
  const AuthImage({
    super.key,
    required this.api,
    required this.url,
    this.fit = BoxFit.cover,
    this.fallback,
  });

  final ApiClient api;
  final String? url;
  final BoxFit fit;
  final Widget? fallback;

  @override
  Widget build(BuildContext context) {
    final full = AppConfig.fileUrl(url);
    if (full == null) return fallback ?? const SizedBox.shrink();
    return FutureBuilder<Map<String, String>>(
      future: api.authHeaders(),
      builder: (_, snapshot) => snapshot.hasData
          ? Image.network(
              full,
              headers: snapshot.data,
              fit: fit,
              errorBuilder: (_, _, _) => fallback ?? const SizedBox.shrink(),
            )
          : fallback ?? const SizedBox.shrink(),
    );
  }
}

/// Avatar circular con foto o iniciales.
class UserAvatar extends StatelessWidget {
  const UserAvatar({
    super.key,
    required this.api,
    required this.name,
    this.url,
    this.radius = 24,
    this.square = false,
  });

  final ApiClient api;
  final String name;
  final String? url;
  final double radius;

  /// Cuadrado de esquinas de 12 px (encabezado de Perfil) en vez de círculo.
  final bool square;

  @override
  Widget build(BuildContext context) {
    final initials = name
        .trim()
        .split(RegExp(r'\s+'))
        .take(2)
        .map((p) => p.isEmpty ? '' : p[0])
        .join()
        .toUpperCase();
    final scheme = Theme.of(context).colorScheme;
    final shape = square
        ? RoundedRectangleBorder(
            borderRadius: BorderRadius.circular(Radii.card),
          )
        : const CircleBorder();
    final fallback = Container(
      width: radius * 2,
      height: radius * 2,
      alignment: Alignment.center,
      decoration: ShapeDecoration(color: scheme.primaryContainer, shape: shape),
      child: Text(
        initials,
        style: TextStyle(
          color: scheme.primary,
          fontWeight: FontWeight.w700,
          fontSize: radius * 0.65,
        ),
      ),
    );
    if (url == null) return fallback;
    return ClipPath(
      clipper: ShapeBorderClipper(shape: shape),
      child: SizedBox.square(
        dimension: radius * 2,
        child: AuthImage(api: api, url: url, fallback: fallback),
      ),
    );
  }
}

// ---------------------------------------------------------------------------
// Calendario mensual (vacaciones, justificaciones, home office, historial)
// ---------------------------------------------------------------------------

class CalendarDayStyle {
  const CalendarDayStyle({this.color, this.filled = true, this.icon});

  final Color? color;
  final bool filled;
  final IconData? icon;
}

class MonthCalendar extends StatelessWidget {
  const MonthCalendar({
    super.key,
    required this.month,
    required this.onMonthChanged,
    this.styleFor,
    this.onDayTap,
    this.legend = const [],
    this.canGoNext = true,
  });

  /// Cualquier día del mes que se muestra.
  final DateTime month;
  final ValueChanged<DateTime> onMonthChanged;
  final CalendarDayStyle? Function(DateTime day)? styleFor;
  final ValueChanged<DateTime>? onDayTap;
  final List<(String, Color)> legend;
  final bool canGoNext;

  @override
  Widget build(BuildContext context) {
    final first = DateTime(month.year, month.month, 1);
    final daysInMonth = DateTime(month.year, month.month + 1, 0).day;
    final lead = first.weekday - 1;
    final today = ymd(DateTime.now());
    final scheme = Theme.of(context).colorScheme;

    return Column(
      children: [
        Row(
          children: [
            IconButton(
              tooltip: 'Mes anterior',
              icon: const Icon(LucideIcons.chevronLeft),
              onPressed: () =>
                  onMonthChanged(DateTime(month.year, month.month - 1, 1)),
            ),
            Expanded(
              child: Text(
                capitalize(DateFormat('MMMM y', 'es_MX').format(first)),
                textAlign: TextAlign.center,
                style: const TextStyle(
                  fontWeight: FontWeight.w700,
                  fontSize: 16,
                ),
              ),
            ),
            IconButton(
              tooltip: 'Mes siguiente',
              icon: const Icon(LucideIcons.chevronRight),
              onPressed: canGoNext
                  ? () =>
                        onMonthChanged(DateTime(month.year, month.month + 1, 1))
                  : null,
            ),
          ],
        ),
        Row(
          children: [
            for (final d in const ['L', 'M', 'M', 'J', 'V', 'S', 'D'])
              Expanded(
                child: Center(
                  child: Text(
                    d,
                    style: TextStyle(
                      color: scheme.outline,
                      fontWeight: FontWeight.w600,
                      fontSize: 12,
                    ),
                  ),
                ),
              ),
          ],
        ),
        const SizedBox(height: 6),
        GridView.count(
          crossAxisCount: 7,
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          mainAxisSpacing: 4,
          crossAxisSpacing: 4,
          children: [
            for (var i = 0; i < lead; i++) const SizedBox.shrink(),
            for (var d = 1; d <= daysInMonth; d++)
              _DayCell(
                day: DateTime(month.year, month.month, d),
                style: styleFor?.call(DateTime(month.year, month.month, d)),
                isToday: ymd(DateTime(month.year, month.month, d)) == today,
                onTap: onDayTap,
              ),
          ],
        ),
        if (legend.isNotEmpty) ...[
          const SizedBox(height: 10),
          Wrap(
            spacing: 12,
            runSpacing: 6,
            alignment: WrapAlignment.center,
            children: [
              for (final (label, color) in legend)
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Container(
                      width: 8,
                      height: 8,
                      decoration: BoxDecoration(
                        color: color,
                        borderRadius: BorderRadius.circular(2),
                      ),
                    ),
                    const SizedBox(width: 4),
                    Text(label, style: const TextStyle(fontSize: 11)),
                  ],
                ),
            ],
          ),
        ],
      ],
    );
  }
}

class _DayCell extends StatelessWidget {
  const _DayCell({
    required this.day,
    this.style,
    required this.isToday,
    this.onTap,
  });

  final DateTime day;
  final CalendarDayStyle? style;
  final bool isToday;
  final ValueChanged<DateTime>? onTap;

  @override
  Widget build(BuildContext context) {
    final scheme = Theme.of(context).colorScheme;
    final color = style?.color;
    final filled = color != null && (style?.filled ?? true);

    return Semantics(
      button: onTap != null,
      label: DateFormat("d 'de' MMMM", 'es_MX').format(day),
      child: InkWell(
        borderRadius: BorderRadius.circular(8),
        onTap: onTap == null ? null : () => onTap!(day),
        child: Container(
          alignment: Alignment.center,
          decoration: BoxDecoration(
            borderRadius: BorderRadius.circular(8),
            color: filled ? color.withValues(alpha: 0.16) : null,
            border: isToday
                ? Border.all(color: scheme.onSurface, width: 1.5)
                : (color != null && !filled ? Border.all(color: color) : null),
          ),
          child: Text(
            '${day.day}',
            style: TextStyle(
              fontWeight: isToday || color != null
                  ? FontWeight.w700
                  : FontWeight.w400,
              color: color ?? scheme.onSurface,
            ),
          ),
        ),
      ),
    );
  }
}

/// Fila "Etiqueta ........ valor" para perfiles y detalles.
class InfoRow extends StatelessWidget {
  const InfoRow(this.label, this.value, {super.key});

  final String label;
  final String value;

  @override
  Widget build(BuildContext context) => Padding(
    padding: const EdgeInsets.symmetric(vertical: 8),
    child: Row(
      children: [
        Expanded(
          child: Text(
            label,
            style: TextStyle(color: Theme.of(context).colorScheme.outline),
          ),
        ),
        Flexible(
          child: Text(
            value,
            textAlign: TextAlign.end,
            style: const TextStyle(fontWeight: FontWeight.w600),
          ),
        ),
      ],
    ),
  );
}
