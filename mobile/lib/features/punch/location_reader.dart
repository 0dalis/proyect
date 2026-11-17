import 'package:geolocator/geolocator.dart';

typedef Location = ({double latitude, double longitude, double accuracy});

/// Ubicación para la geocerca de la oficina.
abstract class LocationReader {
  Future<Location?> current();
}

class GeolocatorReader implements LocationReader {
  /// null si el GPS está apagado, se niega el permiso o tarda demasiado;
  /// el backend decide si la checada procede sin ubicación.
  @override
  Future<Location?> current() async {
    try {
      if (!await Geolocator.isLocationServiceEnabled()) return null;

      var permission = await Geolocator.checkPermission();
      if (permission == LocationPermission.denied) {
        permission = await Geolocator.requestPermission();
      }
      if (permission == LocationPermission.denied ||
          permission == LocationPermission.deniedForever) {
        return null;
      }

      final position = await Geolocator.getCurrentPosition(
        locationSettings: const LocationSettings(
          accuracy: LocationAccuracy.high,
          timeLimit: Duration(seconds: 10),
        ),
      );

      return (
        latitude: position.latitude,
        longitude: position.longitude,
        accuracy: position.accuracy,
      );
    } catch (_) {
      return null;
    }
  }
}
