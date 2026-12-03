import 'package:asistcontrol/features/auth/device_limit_dialog.dart';
import 'package:asistcontrol/features/auth/session_controller.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';

void main() {
  setUpAll(() => initializeDateFormatting('es_MX'));

  testWidgets(
    'el aviso de 2 dispositivos lista ambos y permite continuar aquí',
    (tester) async {
      bool? answer;
      final devices = [
        SessionDevice(
          name: 'Samsung A54',
          platform: 'android',
          lastUsedAt: DateTime(2026, 10, 1, 9, 5),
        ),
        SessionDevice(
          name: 'iPhone de Ana',
          platform: 'ios',
          lastUsedAt: DateTime(2026, 10, 2, 18, 30),
        ),
      ];

      await tester.pumpWidget(
        MaterialApp(
          home: Builder(
            builder: (context) => TextButton(
              onPressed: () async =>
                  answer = await DeviceLimitDialog.show(context, devices),
              child: const Text('abrir'),
            ),
          ),
        ),
      );
      await tester.tap(find.text('abrir'));
      await tester.pumpAndSettle();

      expect(
        find.text('Tienes tu sesión abierta en 2 dispositivos'),
        findsOneWidget,
      );
      expect(find.text('Samsung A54'), findsOneWidget);
      expect(find.text('iPhone de Ana'), findsOneWidget);

      await tester.tap(find.text('Continuar aquí'));
      await tester.pumpAndSettle();

      expect(answer, isTrue);
    },
  );
}
