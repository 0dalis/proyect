import 'dart:convert';

import 'package:flutter/foundation.dart';

import '../../core/api/api_client.dart';
import '../../core/api/api_exception.dart';
import '../../core/device/device_identity.dart';
import '../../core/device/push_tokens.dart';
import '../../core/prefs.dart';
import '../../core/storage/secure_store.dart';
import '../../models/current_user.dart';

enum SessionStatus { loading, signedOut, firstAccess, ready }

/// 409 device_limit: el usuario ya tiene sesión en 2 celulares.
class DeviceLimitReached implements Exception {
  DeviceLimitReached(this.message, this.devices);

  final String message;
  final List<SessionDevice> devices;
}

class SessionDevice {
  SessionDevice({required this.name, this.platform, this.lastUsedAt});

  final String name;
  final String? platform;
  final DateTime? lastUsedAt;

  factory SessionDevice.fromJson(Map<String, dynamic> json) => SessionDevice(
    name: json['name'] as String? ?? 'Celular',
    platform: json['platform'] as String?,
    lastUsedAt: DateTime.tryParse('${json['last_used_at']}')?.toLocal(),
  );
}

/// Estado de la sesión de la app: login, primer acceso, cierre forzado.
class SessionController extends ChangeNotifier {
  SessionController({
    required this._store,
    required this.api,
    required this.device,
    required this._push,
  }) {
    api.onUnauthorized = (e) {
      if (_status == SessionStatus.signedOut) return;
      // session_idle: 15 días sin usar la app (el backend manda el mensaje)
      expire(
        e.code == 'device_session_ended'
            ? 'Tu sesión se cerró porque entraste en otro dispositivo o se revocó este celular.'
            : e.message,
      );
    };
  }

  final SecureStore _store;
  final PushTokens _push;
  final ApiClient api;
  final DeviceIdentity device;

  /// Tema y bloqueo con huella de este celular.
  late final AppPrefs prefs = AppPrefs(_store)..load();

  SessionStatus _status = SessionStatus.loading;
  CurrentUser? _user;
  String? _notice;
  bool _listeningPush = false;

  SessionStatus get status => _status;
  CurrentUser? get user => _user;
  String? get notice => _notice;

  String? consumeNotice() {
    final notice = _notice;
    _notice = null;
    return notice;
  }

  Future<void> restore() async {
    if (await _store.token() == null) {
      _set(SessionStatus.signedOut);
      return;
    }
    try {
      await refreshUser();
      _listenPush();
    } on ApiException catch (e) {
      // El 401 ya llamó a expire(). Sin red (o mantenimiento) se entra con los
      // datos guardados: la sesión solo se cierra cuando el backend lo dice.
      if (e.status == 401) return;
      final cached = await _store.user();
      if (cached == null) {
        _notice = e.message;
        _set(SessionStatus.signedOut);
        return;
      }
      _notice = 'Sin conexión, mostrando tus datos guardados.';
      _applyUser(
        CurrentUser.fromJson(jsonDecode(cached) as Map<String, dynamic>),
      );
      _listenPush();
    }
  }

  Future<void> login({
    required String companyCode,
    required String email,
    required String password,
    bool replaceOldest = false,
  }) async {
    final identity = await device.ensure();

    final dynamic body;
    try {
      body = (await api.post('app/login', {
        'email': email.trim(),
        'password': password,
        'company_code': companyCode.trim(),
        'device_name': await device.name(),
        'device_identifier': identity.identifier,
        'platform': device.platform,
        'public_key': identity.publicKey,
        'push_token': await _push.token(),
        'replace_oldest': replaceOldest,
      })).data;
    } on ApiException catch (e) {
      if (e.status == 409 && e.code == 'device_limit') {
        final devices = (e.data?['devices'] as List? ?? const [])
            .map((d) => SessionDevice.fromJson(d as Map<String, dynamic>))
            .toList();
        throw DeviceLimitReached(e.message, devices);
      }
      rethrow;
    }

    await _store.saveToken(body['token'] as String);
    await _saveUser(body['user'] as Map<String, dynamic>);
    _listenPush();
  }

  Future<void> completeFirstAccess({
    required String password,
    required String passwordConfirmation,
    required String pin,
    required String pinConfirmation,
  }) async {
    await api.post('me/first-access', {
      'password': password,
      'password_confirmation': passwordConfirmation,
      'pin': pin,
      'pin_confirmation': pinConfirmation,
    });
    await refreshUser();
  }

  Future<void> refreshUser() async {
    await _saveUser((await api.get('me')).data as Map<String, dynamic>);
  }

  Future<void> _saveUser(Map<String, dynamic> json) async {
    await _store.saveUser(jsonEncode(json));
    _applyUser(CurrentUser.fromJson(json));
  }

  Future<void> logout() async {
    try {
      await api.post('app/logout');
    } catch (_) {
      // Aunque falle (sin red), la sesión local se cierra
    }
    await _clear();
  }

  void expire(String message) {
    _notice = message;
    _clear();
  }

  Future<void> _clear() async {
    _user = null;
    _set(SessionStatus.signedOut);
    await _store.clearSession();
  }

  void _applyUser(CurrentUser user) {
    _user = user;
    _set(
      user.mustChangePassword ? SessionStatus.firstAccess : SessionStatus.ready,
    );
  }

  /// Avisa cuando la campana cambió: llegó un push con la app abierta o se leyó algo fuera de ella.
  Stream<void> get bellChanged => _push.received;
  void refreshBell() => _push.bellChanged();

  /// Notificación tocada (sus datos): la app abre la pantalla de lo que trata.
  Stream<Map<String, dynamic>> get pushOpened => _push.opened;

  void _listenPush() {
    if (_listeningPush) return;
    _listeningPush = true;
    _push.onRefresh((token) async {
      await api.put('devices/current/push-token', {'push_token': token});
    });
    // Sesión abierta antes de configurar Firebase (o token renovado): se manda al abrir la app
    _push
        .token()
        .then((token) async {
          if (token == null) return;
          await api.put('devices/current/push-token', {'push_token': token});
          debugPrint('[push] token registrado');
        })
        .catchError(
          (Object e) => debugPrint('[push] no se pudo registrar el token: $e'),
        );
  }

  void _set(SessionStatus status) {
    _status = status;
    notifyListeners();
  }
}
