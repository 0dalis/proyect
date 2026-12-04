import 'dart:io';

import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';

import '../../core/api/api_client.dart';
import '../../core/widgets.dart';

/// Un día del historial (summaryDailyStatuses del backend).
class AttendanceDay {
  AttendanceDay({
    required this.date,
    required this.status,
    required this.justified,
    this.checkIn,
    this.checkOut,
    this.minutesLate = 0,
    this.overtimeMinutes = 0,
    this.checkInId,
    this.holiday,
    this.missingCheckOut = false,
  });

  final String date;

  /// on_time | late | absent | excused | holiday | rest | pending | not_employed
  final String status;
  final bool justified;
  final String? checkIn;
  final String? checkOut;
  final int minutesLate;
  final int overtimeMinutes;
  final int? checkInId;
  final String? holiday;

  /// Entró, no checó salida y ya cerró la ventana para checarla (solo aviso).
  final bool missingCheckOut;

  factory AttendanceDay.fromJson(Map<String, dynamic> json) {
    final records = (json['records'] as List? ?? const [])
        .cast<Map<String, dynamic>>();
    final checkIn = records.where((r) => r['type'] == 'check_in').firstOrNull;

    return AttendanceDay(
      date: json['date'] as String,
      status: json['status'] as String,
      justified: json['justified'] as bool? ?? false,
      checkIn: json['check_in'] as String?,
      checkOut: json['check_out'] as String?,
      minutesLate: json['minutes_late'] as int? ?? 0,
      overtimeMinutes: json['overtime_minutes'] as int? ?? 0,
      checkInId: checkIn?['id'] as int?,
      holiday: json['holiday'] as String?,
      missingCheckOut: json['missing_check_out'] as bool? ?? false,
    );
  }
}

class AttendanceStats {
  AttendanceStats(this.metrics, this.days, this.trackedSince);

  final Map<String, dynamic> metrics;
  final List<AttendanceDay> days;

  /// Inicio de registro: no hay datos antes. null = aún no checa.
  final DateTime? trackedSince;

  int metric(String key) => (metrics[key] as num?)?.toInt() ?? 0;

  /// % de días laborables del periodo (hasta hoy) en que sí vino; las faltas
  /// justificadas no cuentan en contra. null si aún no hay días que contar.
  double? get attendance {
    final worked = metric('worked_days');
    final absences = metric('unjustified_absences');
    final total = worked + absences;
    return total == 0 ? null : worked / total * 100;
  }

  /// Mensaje bajo el anillo de asistencia.
  String get attendanceMessage {
    final value = attendance;
    final absences = metric('unjustified_absences');
    final lates = metric('lates');
    if (trackedSince == null) {
      return 'Tu registro empieza con tu primera checada.';
    }
    if (value == null) return 'Aún no hay registros este mes.';
    if (absences > 0) {
      return 'Tienes ${value.round()}% de asistencia este mes. '
          'Contacta a tu administrador para justificar '
          '${absences == 1 ? 'tu falta' : 'tus $absences faltas'}.';
    }
    if (lates > 0) {
      return 'Has venido todos los días, con '
          '${lates == 1 ? '1 retardo' : '$lates retardos'}. ¡Cuida tu hora de entrada!';
    }
    return '¡Excelente! Asistencia perfecta y puntual este mes.';
  }
}

class HistoryApi {
  HistoryApi(this._api);

  final ApiClient _api;

  /// period: week | month | year
  Future<AttendanceStats> stats(String period, DateTime date) async {
    final data =
        (await _api.get('me/stats?period=$period&date=${ymd(date)}')).data
            as Map<String, dynamic>;
    return AttendanceStats(
      data['metrics'] as Map<String, dynamic>? ?? const {},
      (data['days'] as List? ?? const [])
          .map((d) => AttendanceDay.fromJson(d as Map<String, dynamic>))
          .toList(),
      DateTime.tryParse(data['tracked_since'] as String? ?? ''),
    );
  }

  /// Descarga el PDF del periodo y lo abre con el visor del celular.
  Future<void> openReport(String period, DateTime date) async {
    final bytes = await _api.download(
      'me/report.pdf?period=$period&date=${ymd(date)}',
      usePost: true,
    );
    final dir = await getTemporaryDirectory();
    final file = File('${dir.path}/reporte-asistencia-${ymd(date)}.pdf');
    await file.writeAsBytes(bytes, flush: true);
    await OpenFilex.open(file.path, type: 'application/pdf');
  }
}
