import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';

/// Token de Firebase Cloud Messaging para recibir push del backend.
///
/// Se usa el token de registro clásico (getToken / onTokenRefresh): es el que
/// acepta la API HTTP v1 de FCM con `message.token` (backend: FcmPush). El
/// register()/onRegistered de firebase_messaging 17 entrega un Firebase
/// Installation ID, que esa API no acepta.
///
/// Sin Firebase configurado (google-services.json) todo devuelve null y la app
/// funciona igual, solo sin push.
class PushTokens {
  bool _ready = false;

  Future<bool> _init() async {
    if (_ready) return true;
    try {
      if (Firebase.apps.isEmpty) {
        await Firebase.initializeApp();
      }
      // El token no depende del permiso (solo si se muestra): no se espera la respuesta
      FirebaseMessaging.instance.requestPermission().ignore();
      await _showWhileOpen();
      _ready = true;
    } catch (e) {
      debugPrint('[push] Firebase no está disponible: $e');
      _ready = false;
    }
    return _ready;
  }

  /// Android no muestra el push si la app está abierta: se pinta como
  /// notificación local con el mismo título y texto.
  Future<void> _showWhileOpen() async {
    final local = FlutterLocalNotificationsPlugin();
    await local.initialize(
      settings: const InitializationSettings(
        android: AndroidInitializationSettings('@mipmap/ic_launcher'),
      ),
    );
    const channel = AndroidNotificationDetails(
      'asistcontrol_avisos',
      'Avisos de AsistControl',
      channelDescription: 'Solicitudes, avisos y eventos de tu empresa',
      importance: Importance.high,
      priority: Priority.high,
    );
    FirebaseMessaging.onMessage.listen((message) {
      final notification = message.notification;
      if (notification == null) return;
      local
          .show(
            id: message.hashCode,
            title: notification.title,
            body: notification.body,
            notificationDetails: const NotificationDetails(android: channel),
          )
          .catchError(
            (Object e) => debugPrint('[push] no se pudo mostrar: $e'),
          );
    });
  }

  Future<String?> token() async {
    if (!await _init()) return null;
    try {
      // ignore: deprecated_member_use
      return await FirebaseMessaging.instance.getToken().timeout(
        const Duration(seconds: 15),
      );
    } catch (e) {
      // Sin red o sin Google Play Services: se entra igual, sin avisos push
      debugPrint('[push] no se obtuvo el token: $e');
      return null;
    }
  }

  /// Firebase puede renovar el token en cualquier momento; hay que avisarle al backend.
  Future<void> onRefresh(Future<void> Function(String token) send) async {
    if (!await _init()) return;
    // ignore: deprecated_member_use
    FirebaseMessaging.instance.onTokenRefresh.listen((token) {
      send(token).catchError(
        (Object e) =>
            debugPrint('[push] no se pudo registrar el token renovado: $e'),
      );
    });
  }
}
