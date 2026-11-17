/// Configuración de la app. La URL de la API se cambia al compilar:
///
///   flutter run --dart-define=API_URL=https://api.asistcontrol.mx/api
///
/// Por defecto apunta al backend local visto desde el emulador de Android
/// (10.0.2.2 es el localhost de la PC).
class AppConfig {
  static const _apiUrl = String.fromEnvironment(
    'API_URL',
    defaultValue: 'http://10.0.2.2:8010/api',
  );

  /// Con `/` final: Dio pega 'app/login' tal cual y sin ella saldría /apiapp/login.
  static final apiUrl = _apiUrl.endsWith('/') ? _apiUrl : '$_apiUrl/';

  /// Origen del backend (sin /api/): las imágenes vienen como /api/... relativas.
  static final origin = Uri.parse(apiUrl)
      .replace(path: '')
      .toString()
      .replaceAll(RegExp(r'/$'), '');

  /// "/api/company/logo?v=..." → URL completa; null si no hay archivo.
  static String? fileUrl(String? relative) =>
      relative == null || relative.isEmpty
      ? null
      : (relative.startsWith('http') ? relative : '$origin$relative');

  /// Segundos que se ve el modal con el resultado de la checada.
  static const resultSeconds = 3;

  /// Largo del PIN de checada.
  static const pinLength = 6;
}
