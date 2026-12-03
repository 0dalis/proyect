import 'package:dio/dio.dart';

import '../config.dart';
import '../storage/secure_store.dart';
import 'api_exception.dart';

/// Cliente de la API de AsistControl (Laravel).
///
/// Cada petición lleva el token, `X-Client: app` y `X-Device-Id`: el backend
/// solo acepta el token en el celular con el que se abrió la sesión. Un 401
/// (sesión vencida, cerrada desde otro celular o revocada) avisa a
/// [onUnauthorized] para limpiar y volver al login.
class ApiClient {
  ApiClient(this._store, {Dio? dio})
    : _dio =
          dio ??
          Dio(
            BaseOptions(
              baseUrl: AppConfig.apiUrl,
              connectTimeout: const Duration(seconds: 15),
              receiveTimeout: const Duration(seconds: 30),
              headers: {'Accept': 'application/json', 'X-Client': 'app'},
            ),
          ) {
    _dio.interceptors.add(
      InterceptorsWrapper(
        onRequest: (options, handler) async {
          final token = await _store.token();
          final deviceId = await _store.deviceId();
          if (token != null) options.headers['Authorization'] = 'Bearer $token';
          if (deviceId != null) options.headers['X-Device-Id'] = deviceId;
          handler.next(options);
        },
        onError: (error, handler) {
          final isLogin = error.requestOptions.path.contains('app/login');
          if (error.response?.statusCode == 401 && !isLogin) {
            onUnauthorized?.call(ApiException.from(error));
          }
          handler.next(error);
        },
      ),
    );
  }

  final Dio _dio;
  final SecureStore _store;

  void Function(ApiException error)? onUnauthorized;

  /// GETs en vuelo: dos pantallas que piden lo mismo a la vez comparten una sola petición.
  final _inflight = <String, Future<Response<dynamic>>>{};

  Future<Response<dynamic>> get(String path) =>
      _inflight[path] ??= _send(() => _dio.get(path))
          // Con llaves: remove() devuelve este mismo Future y whenComplete se esperaría a sí mismo
          .whenComplete(() {
            _inflight.remove(path);
          });

  Future<Response<dynamic>> post(String path, [Object? data]) =>
      _send(() => _dio.post(path, data: data));

  Future<Response<dynamic>> put(String path, [Object? data]) =>
      _send(() => _dio.put(path, data: data));

  Future<Response<dynamic>> delete(String path, [Object? data]) =>
      _send(() => _dio.delete(path, data: data));

  /// Archivo (PDF del reporte, adjuntos) como bytes.
  Future<List<int>> download(
    String path, {
    Object? data,
    bool usePost = false,
  }) async {
    final options = Options(
      responseType: ResponseType.bytes,
      headers: {'Accept': 'application/pdf,image/*,*/*'},
    );
    final response = await _send(
      () => usePost
          ? _dio.post(path, data: data, options: options)
          : _dio.get(path, options: options),
    );
    return response.data as List<int>;
  }

  /// Cabeceras para Image.network de archivos privados (logo, avatar, eventos).
  Future<Map<String, String>> authHeaders() async {
    final token = await _store.token();
    final deviceId = await _store.deviceId();
    return {
      if (token != null) 'Authorization': 'Bearer $token',
      'X-Device-Id': ?deviceId,
      'X-Client': 'app',
    };
  }

  Future<Response<dynamic>> _send(
    Future<Response<dynamic>> Function() request,
  ) async {
    try {
      return await request();
    } on DioException catch (error) {
      throw ApiException.from(error);
    }
  }
}
