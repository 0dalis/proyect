import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Datos sensibles en Keychain (iOS) / Keystore (Android).
///
/// El identificador y la llave del celular se conservan al cerrar sesión:
/// son del dispositivo, no de la sesión.
class SecureStore {
  SecureStore([FlutterSecureStorage? storage])
    : _storage = storage ?? const FlutterSecureStorage();

  final FlutterSecureStorage _storage;

  static const _token = 'session.token';
  static const _user = 'session.user';
  static const _deviceId = 'device.identifier';
  static const _privateKey = 'device.private_key';
  static const _publicKey = 'device.public_key';

  Future<String?> token() => _storage.read(key: _token);
  Future<void> saveToken(String token) =>
      _storage.write(key: _token, value: token);

  /// Último /me (JSON), para abrir la app sin conexión.
  Future<String?> user() => _storage.read(key: _user);
  Future<void> saveUser(String json) => _storage.write(key: _user, value: json);

  Future<void> clearSession() async {
    await _storage.delete(key: _token);
    await _storage.delete(key: _user);
  }

  /// Preferencias del celular que sobreviven al cerrar sesión (modo oscuro, bloqueo con huella).
  Future<String?> pref(String key) => _storage.read(key: 'pref.$key');
  Future<void> savePref(String key, String value) =>
      _storage.write(key: 'pref.$key', value: value);

  Future<String?> deviceId() => _storage.read(key: _deviceId);
  Future<void> saveDeviceId(String id) =>
      _storage.write(key: _deviceId, value: id);

  Future<String?> privateKey() => _storage.read(key: _privateKey);
  Future<String?> publicKey() => _storage.read(key: _publicKey);

  Future<void> saveKeys({
    required String privatePem,
    required String publicPem,
  }) async {
    await _storage.write(key: _privateKey, value: privatePem);
    await _storage.write(key: _publicKey, value: publicPem);
  }
}
