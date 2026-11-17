import 'package:dio/dio.dart';
import 'package:image_picker/image_picker.dart';

import '../../core/api/api_client.dart';
import '../../core/device/device_identity.dart';
import '../../models/punch_result.dart';
import 'location_reader.dart';

/// Checadas de la app: con el PIN de 6 dígitos o firmadas por el celular
/// (después de huella / Face ID / PIN del teléfono).
class PunchService {
  PunchService(this._api, this._device);

  final ApiClient _api;
  final DeviceIdentity _device;

  Future<PunchResult> punchWithPin(
    String pin, {
    required String clientUuid,
    Location? location,
  }) async {
    final identifier = (await _device.ensure()).identifier;

    return _punch(
      {'method': 'pin', 'pin': pin, 'device_identifier': identifier},
      clientUuid,
      location,
    );
  }

  Future<PunchResult> punchWithDevice(
    int employeeId, {
    required String clientUuid,
    Location? location,
  }) async {
    final identifier = (await _device.ensure()).identifier;
    final signedAt = DateTime.now().millisecondsSinceEpoch ~/ 1000;
    final signature = await _device.sign('$employeeId|$identifier|$signedAt');

    return _punch(
      {
        'method': 'biometric',
        'device_identifier': identifier,
        'signed_at': signedAt,
        'signature': signature,
      },
      clientUuid,
      location,
    );
  }

  /// Foto opcional; se liga a la checada por el mismo client_uuid.
  Future<void> uploadPhoto(String clientUuid, XFile photo) async {
    await _api.post(
      'attendance/photo',
      FormData.fromMap({
        'client_uuid': clientUuid,
        'photo': await MultipartFile.fromFile(photo.path, filename: photo.name),
      }),
    );
  }

  Future<PunchResult> _punch(
    Map<String, dynamic> data,
    String clientUuid,
    Location? location,
  ) async {
    final response = await _api.post('attendance/punch', {
      ...data,
      'client_uuid': clientUuid,
      'latitude': location?.latitude,
      'longitude': location?.longitude,
      'accuracy': location?.accuracy,
    });

    return PunchResult.fromJson(response.data as Map<String, dynamic>);
  }
}
