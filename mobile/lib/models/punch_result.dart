/// Respuesta de POST /api/attendance/punch.
///
/// - 201 / 200: registrada al momento (200 = ya estaba registrada).
/// - 202: el sistema está saturado o en mantenimiento; la checada quedó en
///   cola con su hora real ([deferred] = true, solo trae nombre y mensaje).
class PunchResult {
  PunchResult({
    required this.employeeName,
    required this.deferred,
    this.type,
    this.localTime,
    this.statusLabel,
    this.minutesLate = 0,
    this.duplicate = false,
    this.message,
  });

  final String employeeName;
  final bool deferred;

  /// check_in | check_out
  final String? type;

  /// Hora en la oficina (HH:mm).
  final String? localTime;
  final String? statusLabel;
  final int minutesLate;
  final bool duplicate;
  final String? message;

  bool get isCheckIn => type == 'check_in';

  factory PunchResult.fromJson(Map<String, dynamic> json) {
    final employee = json['employee'] as Map<String, dynamic>? ?? const {};

    return PunchResult(
      employeeName: employee['name'] as String? ?? '',
      deferred: json['deferred'] as bool? ?? false,
      type: json['type'] as String?,
      localTime: json['local_time'] as String?,
      statusLabel: json['status_label'] as String?,
      minutesLate: json['minutes_late'] as int? ?? 0,
      duplicate: json['duplicate'] as bool? ?? false,
      message: json['message'] as String?,
    );
  }
}
