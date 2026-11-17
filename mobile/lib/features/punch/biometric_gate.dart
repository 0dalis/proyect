import 'package:local_auth/local_auth.dart';

/// Desbloqueo del celular (huella, Face ID o PIN/patrón del teléfono).
/// El dato biométrico nunca sale del celular: solo dispara la checada.
abstract class BiometricGate {
  Future<bool> isAvailable();
  Future<bool> unlock();
}

class LocalAuthGate implements BiometricGate {
  final _auth = LocalAuthentication();

  /// Biometría o bloqueo de pantalla configurado.
  @override
  Future<bool> isAvailable() async {
    try {
      return await _auth.isDeviceSupported();
    } catch (_) {
      return false;
    }
  }

  @override
  Future<bool> unlock() async {
    try {
      return await _auth.authenticate(
        localizedReason: 'Confirma que eres tú para registrar tu asistencia',
        biometricOnly: false,
        persistAcrossBackgrounding: true,
      );
    } catch (_) {
      return false;
    }
  }
}
