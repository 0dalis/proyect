import 'dart:convert';
import 'dart:io';

import 'package:basic_utils/basic_utils.dart';
import 'package:device_info_plus/device_info_plus.dart';
import 'package:flutter/foundation.dart';
import 'package:uuid/uuid.dart';

import '../storage/secure_store.dart';

/// Identidad del celular: un identificador propio y un par de llaves RSA.
///
/// La llave pública se manda en el login; al checar con huella / Face ID la
/// app firma "{employee_id}|{device_identifier}|{signed_at}" y el backend
/// comprueba que la petición viene de este celular. El dato biométrico nunca
/// sale del teléfono: solo desbloquea la acción.
class DeviceIdentity {
  DeviceIdentity(this._store);

  final SecureStore _store;

  /// Crea el identificador y las llaves la primera vez.
  Future<({String identifier, String publicKey})> ensure() async {
    var identifier = await _store.deviceId();
    if (identifier == null) {
      identifier = const Uuid().v4();
      await _store.saveDeviceId(identifier);
    }

    var publicKey = await _store.publicKey();
    if (publicKey == null || await _store.privateKey() == null) {
      // Generar RSA 2048 tarda unos segundos: fuera del hilo de la interfaz
      final keys = await compute(_generateKeys, null);
      await _store.saveKeys(
        privatePem: keys.privatePem,
        publicPem: keys.publicPem,
      );
      publicKey = keys.publicPem;
    }

    return (identifier: identifier, publicKey: publicKey);
  }

  /// Firma SHA256 con RSA (PKCS#1 v1.5), en base64; la verifica openssl_verify.
  Future<String> sign(String payload) async {
    final pem = await _store.privateKey();
    if (pem == null) {
      throw StateError('El celular no tiene llave; vuelve a iniciar sesión.');
    }
    final key = CryptoUtils.rsaPrivateKeyFromPem(pem);
    final signature = CryptoUtils.rsaSign(
      key,
      Uint8List.fromList(utf8.encode(payload)),
    );

    return base64.encode(signature);
  }

  /// Nombre que ve el empleado en "tienes sesión en 2 dispositivos".
  Future<String> name() async {
    final info = DeviceInfoPlugin();
    try {
      if (Platform.isAndroid) {
        final android = await info.androidInfo;
        return '${android.manufacturer} ${android.model}'.trim();
      }
      if (Platform.isIOS) {
        final ios = await info.iosInfo;
        return ios.name;
      }
    } catch (_) {
      // Sin datos del equipo: nombre genérico
    }
    return 'Celular';
  }

  String? get platform => Platform.isAndroid
      ? 'android'
      : Platform.isIOS
      ? 'ios'
      : null;
}

({String privatePem, String publicPem}) _generateKeys(void _) {
  final pair = CryptoUtils.generateRSAKeyPair(keySize: 2048);

  return (
    privatePem: CryptoUtils.encodeRSAPrivateKeyToPem(
      pair.privateKey as RSAPrivateKey,
    ),
    publicPem: CryptoUtils.encodeRSAPublicKeyToPem(
      pair.publicKey as RSAPublicKey,
    ),
  );
}
