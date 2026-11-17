import 'package:dio/dio.dart';

import '../../core/api/api_client.dart';

/// Solicitud del empleado (vacaciones, permisos, justificaciones, home office).
class EmployeeRequestItem {
  EmployeeRequestItem({
    required this.id,
    required this.type,
    required this.status,
    required this.startsOn,
    this.endsOn,
    this.expectedTime,
    required this.reason,
    this.reviewNotes,
    this.attachmentUrl,
    this.employeeName,
    this.canReview = false,
  });

  final int id;
  final String type;
  final String status;
  final String startsOn;
  final String? endsOn;
  final String? expectedTime;
  final String reason;
  final String? reviewNotes;
  final String? attachmentUrl;
  final String? employeeName;
  final bool canReview;

  /// Días naturales del rango (los laborables los calcula el backend).
  int get days =>
      DateTime.parse(endsOn ?? startsOn)
          .difference(DateTime.parse(startsOn))
          .inDays +
      1;

  factory EmployeeRequestItem.fromJson(Map<String, dynamic> json) {
    final employee = json['employee'] as Map<String, dynamic>?;
    String? day(Object? v) => v == null ? null : '$v'.substring(0, 10);

    return EmployeeRequestItem(
      id: json['id'] as int,
      type: json['type'] as String,
      status: json['status'] as String? ?? 'pending',
      startsOn: day(json['starts_on'])!,
      endsOn: day(json['ends_on']),
      expectedTime: json['expected_time'] as String?,
      reason: json['reason'] as String? ?? '',
      reviewNotes: json['review_notes'] as String?,
      attachmentUrl: json['attachment_url'] as String?,
      employeeName: employee == null
          ? null
          : '${employee['first_name']} ${employee['last_name']}',
      canReview: json['can_review'] as bool? ?? false,
    );
  }
}

class RequestsApi {
  RequestsApi(this._api);

  final ApiClient _api;

  /// Las suyas (empleado) o las del equipo que puede revisar (RH, gerente).
  Future<List<EmployeeRequestItem>> list({
    String? type,
    String? status,
    int perPage = 50,
  }) async {
    final query = [
      'per_page=$perPage',
      if (type != null) 'type=$type',
      if (status != null) 'status=$status',
    ].join('&');
    final response = await _api.get('requests?$query');
    return ((response.data as Map)['data'] as List)
        .map((j) => EmployeeRequestItem.fromJson(j as Map<String, dynamic>))
        .toList();
  }

  Future<void> create({
    required String type,
    required String startsOn,
    String? endsOn,
    String? expectedTime,
    required String reason,
    int? attendanceRecordId,
    String? attachmentPath,
  }) async {
    await _api.post(
      'requests',
      FormData.fromMap({
        'type': type,
        'starts_on': startsOn,
        'ends_on': ?endsOn,
        'expected_time': ?expectedTime,
        'reason': reason,
        'attendance_record_id': ?attendanceRecordId,
        if (attachmentPath != null)
          'attachment': await MultipartFile.fromFile(attachmentPath),
      }),
    );
  }

  Future<void> review(int id, {required bool approve, String? notes}) =>
      _api.post('requests/$id/review', {
        'decision': approve ? 'approved' : 'rejected',
        'notes': notes,
      });

  /// Saldo de vacaciones y datos del turno (GET me/summary).
  Future<Map<String, dynamic>> summary() async =>
      (await _api.get('me/summary')).data as Map<String, dynamic>;
}
