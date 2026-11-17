import 'package:dio/dio.dart';

/// Error de la API con el mensaje listo para mostrar.
class ApiException implements Exception {
  ApiException(this.message, {this.status, this.code, this.data});

  final String message;
  final int? status;

  /// Código del backend: device_limit, device_session_ended, employee_locked...
  final String? code;
  final Map<String, dynamic>? data;

  factory ApiException.from(DioException error) {
    final response = error.response;

    if (response == null) {
      return ApiException(
        'Sin conexión. Revisa tu internet e intenta de nuevo.',
      );
    }

    final body = response.data is Map<String, dynamic>
        ? response.data as Map<String, dynamic>
        : <String, dynamic>{};
    final status = response.statusCode;

    String message;
    final errors = body['errors'];
    if (status == 422 && errors is Map && errors.isNotEmpty) {
      // El primer error de validación, igual que el panel
      final first = errors.values.first;
      message = first is List && first.isNotEmpty ? '${first.first}' : '$first';
    } else if (body['message'] is String &&
        (body['message'] as String).isNotEmpty) {
      message = body['message'] as String;
    } else if (status == 503) {
      message = 'Mantenimiento programado. Intenta de nuevo en unos minutos.';
    } else if (status == 429) {
      message = 'Demasiados intentos. Espera un momento.';
    } else {
      message = 'Ocurrió un error inesperado. Intenta de nuevo.';
    }

    return ApiException(
      message,
      status: status,
      code: body['code'] as String?,
      data: body,
    );
  }

  @override
  String toString() => message;
}
