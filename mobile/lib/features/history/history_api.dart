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
    );
  }
}

class AttendanceStats {
  AttendanceStats(this.metrics, this.days);

  final Map<String, dynamic> metrics;
  final List<AttendanceDay> days;

  int metric(String key) => (metrics[key] as num?)?.toInt() ?? 0;

  /// % de entradas a tiempo sobre los días trabajados; null si no trabajó.
  double? get punctuality {
    final worked = metric('worked_days');
    return worked == 0 ? null : metric('on_time') / worked * 100;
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
