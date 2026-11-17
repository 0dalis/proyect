import '../../core/api/api_client.dart';
import '../../models/punch_result.dart';
import '../punch/location_reader.dart';

/// Modo kiosko (permiso kiosk.operate): checa a otro empleado con el QR de su
/// credencial o con su número + PIN. El backend no valida geocerca aquí; la
/// ubicación solo queda como evidencia.
class KioskService {
  KioskService(this._api, [LocationReader? location])
    : _location = location ?? GeolocatorReader();

  final ApiClient _api;
  final LocationReader _location;

  Future<PunchResult> punchWithQr(String qr) =>
      _punch({'method': 'qr', 'qr': qr});

  Future<PunchResult> punchWithPin(String employeeNumber, String pin) =>
      _punch({'method': 'pin', 'employee_number': employeeNumber, 'pin': pin});

  Future<PunchResult> _punch(Map<String, dynamic> data) async {
    final location = await _location.current();
    final response = await _api.post('app/kiosk/punch', {
      ...data,
      'latitude': location?.latitude,
      'longitude': location?.longitude,
      'accuracy': location?.accuracy,
    });

    return PunchResult.fromJson(response.data as Map<String, dynamic>);
  }
}
