import 'package:asistcontrol/core/api/api_client.dart';
import 'package:asistcontrol/core/device/device_identity.dart';
import 'package:asistcontrol/core/device/push_tokens.dart';
import 'package:asistcontrol/core/storage/secure_store.dart';
import 'package:asistcontrol/features/auth/session_controller.dart';
import 'package:asistcontrol/features/kiosk/kiosk_screen.dart';
import 'package:asistcontrol/features/kiosk/kiosk_service.dart';
import 'package:asistcontrol/models/current_user.dart';
import 'package:asistcontrol/models/punch_result.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';

class _FakeKiosk extends KioskService {
  _FakeKiosk(super.api);

  final calls = <String>[];

  @override
  Future<PunchResult> punchWithPin(String employeeNumber, String pin) async {
    calls.add('pin:$employeeNumber:$pin');
    return PunchResult(
      employeeName: 'Ana López',
      deferred: false,
      type: 'check_in',
      localTime: '09:00',
    );
  }

  @override
  Future<PunchResult> punchWithQr(String qr) async {
    calls.add('qr:$qr');
    return PunchResult(
      employeeName: 'Ana López',
      deferred: false,
      type: 'check_in',
      localTime: '09:00',
    );
  }
}

void main() {
  test('los permisos llegan de /me y habilitan el modo kiosko', () {
    final admin = CurrentUser.fromJson({
      'id': 1,
      'role': 'admin',
      'role_label': 'Administrador',
      'permissions': ['employees.view', 'kiosk.operate'],
    });
    final employee = CurrentUser.fromJson({
      'id': 2,
      'role': 'employee',
      'permissions': [],
    });

    expect(admin.role, 'admin');
    expect(admin.canUseKiosk, isTrue);
    expect(employee.canUseKiosk, isFalse);
  });

  testWidgets('el modo kiosko checa con QR y con número + PIN', (tester) async {
    final store = SecureStore();
    final api = ApiClient(store);
    final session = SessionController(
      store: store,
      api: api,
      device: DeviceIdentity(store),
      push: PushTokens(),
    );
    final kiosk = _FakeKiosk(api);
    late ValueChanged<String> scan;

    await tester.pumpWidget(
      MaterialApp(
        home: KioskScreen(
          session: session,
          service: kiosk,
          scanner: (onCode) {
            scan = onCode;
            return const SizedBox();
          },
        ),
      ),
    );

    scan('badge-token-123');
    await tester.pump();
    expect(find.text('Ana López'), findsOneWidget);
    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle();

    await tester.tap(find.text('Número + PIN'));
    await tester.pumpAndSettle();
    await tester.enterText(
      find.byKey(const Key('kiosk-employee-number')),
      '42',
    );
    for (final digit in ['1', '3', '5', '7', '9', '0']) {
      await tester.tap(find.text(digit));
      await tester.pump();
    }
    await tester.pump();
    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle();

    expect(kiosk.calls, ['qr:badge-token-123', 'pin:42:135790']);
  });
}
