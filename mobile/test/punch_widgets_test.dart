import 'package:asistcontrol/features/punch/biometric_button.dart';
import 'package:asistcontrol/features/punch/biometric_gate.dart';
import 'package:asistcontrol/features/punch/pin_pad.dart';
import 'package:asistcontrol/features/punch/punch_result_dialog.dart';
import 'package:asistcontrol/models/punch_result.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

class _FakeGate implements BiometricGate {
  _FakeGate(this.available);

  final bool available;

  @override
  Future<bool> isAvailable() async => available;

  @override
  Future<bool> unlock() async => true;
}

Widget _app(Widget child) => MaterialApp(
  home: Scaffold(body: Center(child: child)),
);

void main() {
  testWidgets('el teclado entrega el PIN al completar 6 dígitos', (
    tester,
  ) async {
    String? pin;
    await tester.pumpWidget(_app(PinPad(onCompleted: (value) => pin = value)));

    for (final digit in ['1', '2', '3', '4', '5', '6']) {
      await tester.tap(find.text(digit));
      await tester.pump();
    }

    expect(pin, '123456');
  });

  testWidgets('el resultado muestra nombre y hora y se cierra solo a los 3 s', (
    tester,
  ) async {
    await tester.pumpWidget(
      _app(
        Builder(
          builder: (context) => TextButton(
            onPressed: () => showPunchResult(
              context,
              PunchResult(
                employeeName: 'Ana López',
                deferred: false,
                type: 'check_in',
                localTime: '09:00',
              ),
            ),
            child: const Text('abrir'),
          ),
        ),
      ),
    );

    await tester.tap(find.text('abrir'));
    await tester.pump();
    expect(find.text('Ana López'), findsOneWidget);
    expect(find.text('Entrada 09:00'), findsOneWidget);

    await tester.pump(const Duration(seconds: 3));
    await tester.pumpAndSettle();
    expect(find.text('Ana López'), findsNothing);
  });

  testWidgets('el botón de huella solo aparece si el celular lo soporta', (
    tester,
  ) async {
    await tester.pumpWidget(
      _app(BiometricButton(gate: _FakeGate(false), onPressed: () {})),
    );
    await tester.pumpAndSettle();
    expect(find.byIcon(LucideIcons.fingerprint), findsNothing);

    await tester.pumpWidget(
      _app(
        BiometricButton(
          key: UniqueKey(),
          gate: _FakeGate(true),
          onPressed: () {},
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.byIcon(LucideIcons.fingerprint), findsOneWidget);
  });
}
