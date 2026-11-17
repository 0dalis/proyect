import 'package:flutter/material.dart';
import 'package:intl/date_symbol_data_local.dart';

import 'app.dart';
import 'core/api/api_client.dart';
import 'core/device/device_identity.dart';
import 'core/device/push_tokens.dart';
import 'core/storage/secure_store.dart';
import 'features/auth/session_controller.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await initializeDateFormatting('es_MX');

  final store = SecureStore();
  final session = SessionController(
    store: store,
    api: ApiClient(store),
    device: DeviceIdentity(store),
    push: PushTokens(),
  );
  // Sin bloquear: mientras tanto se ve el splash
  session.restore();

  runApp(AsistControlApp(session: session));
}
