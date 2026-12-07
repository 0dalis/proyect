import 'package:asistcontrol/core/api/api_client.dart';
import 'package:asistcontrol/core/storage/secure_store.dart';
import 'package:asistcontrol/core/theme.dart';
import 'package:asistcontrol/features/home/home_shell.dart';
import 'package:asistcontrol/features/punch/biometric_button.dart';
import 'package:asistcontrol/features/punch/biometric_gate.dart';
import 'package:asistcontrol/features/punch/pin_pad.dart';
import 'package:asistcontrol/features/punch/punch_screen.dart';
import 'package:asistcontrol/models/punch_result.dart';
import 'package:asistcontrol/features/profile/profile_screen.dart';
import 'package:asistcontrol/features/requests/request_form_screen.dart';
import 'package:asistcontrol/models/current_user.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:intl/date_symbol_data_local.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

CurrentUser _user(
  String role,
  List<String> permissions, {
  bool employee = true,
  bool bonuses = false,
  List<String> modules = const ['announcements', 'events'],
}) => CurrentUser.fromJson({
  'id': 1,
  'name': 'Odalis Reséndiz',
  'role': role,
  'permissions': permissions,
  'company': {
    'name': 'Empresa',
    'bonuses_enabled': bonuses,
    'modules': modules,
    'brand_color': '#0EA5E9',
  },
  if (employee) 'employee': {'id': 5, 'name': 'Odalis Reséndiz'},
});

List<String> _labels(CurrentUser user) =>
    modulesFor(user).map((m) => m.label).toList();

void main() {
  setUpAll(() => initializeDateFormatting('es_MX'));

  test('el empleado ve sus módulos; bonos solo si la empresa los activó', () {
    final labels = _labels(_user('employee', const []));
    expect(
      labels,
      containsAll([
        'Vacaciones',
        'Permisos',
        'Justificaciones',
        'Home Office',
        'Historial',
        'Avisos',
        'Noticias',
        'Eventos',
      ]),
    );
    // Plan sin avisos ni eventos (Básico): no aparecen secciones vacías
    expect(
      _labels(_user('employee', const [], modules: const [])),
      isNot(
        anyOf(contains('Avisos'), contains('Noticias'), contains('Eventos')),
      ),
    );
    expect(labels, isNot(contains('Bonos')));
    expect(labels, isNot(contains('Aprobaciones')));
    // Notificaciones vive en la campana, no en el menú
    expect(labels, isNot(contains('Notificaciones')));
    expect(
      _labels(_user('employee', const [], bonuses: true)),
      contains('Bonos'),
    );
  });

  test('el gerente aprueba y ve su equipo, pero no las gráficas', () {
    final labels = _labels(
      _user('manager', const [
        'employees.view',
        'requests.approve',
        'reports.view',
      ]),
    );
    expect(labels, containsAll(['Aprobaciones', 'Equipo de hoy']));
    expect(labels, isNot(contains('Gráficas')));
  });

  test('dueño y RH ven las gráficas', () {
    expect(
      _labels(
        _user('owner', const [
          'employees.view',
          'requests.approve',
          'reports.view',
        ], employee: false),
      ),
      contains('Gráficas'),
    );
    expect(
      _labels(_user('admin', const ['employees.view', 'reports.view'])),
      contains('Gráficas'),
    );
    // El dueño sin ficha de empleado no ve los módulos personales
    expect(
      _labels(_user('owner', const ['reports.view'], employee: false)),
      isNot(contains('Vacaciones')),
    );
  });

  test(
    'el color de la empresa pinta la app; si es inválido se usa el índigo',
    () {
      expect(brandFromHex('#0EA5E9'), const Color(0xFF0EA5E9));
      expect(brandFromHex(null), kBrandBlue);
      expect(brandFromHex('azul'), kBrandBlue);
      expect(_user('employee', const []).brandColor, '#0EA5E9');
    },
  );

  test('días laborales en texto', () {
    expect(workdaysLabel([1, 2, 3, 4, 5]), 'Lunes a Viernes');
    expect(workdaysLabel([1, 3, 5]), 'Lun, Mié, Vie');
  });

  testWidgets(
    'el formulario pide hora para entrada tarde y permite adjunto en permisos',
    (tester) async {
      final api = ApiClient(SecureStore());
      await tester.pumpWidget(
        MaterialApp(
          home: RequestFormScreen(
            api: api,
            types: const ['late_arrival', 'leave'],
          ),
        ),
      );

      expect(find.text('Hora a la que llegarás'), findsOneWidget);
      expect(find.text('Adjuntar archivo (opcional)'), findsNothing);

      await tester.tap(find.byType(DropdownButtonFormField<String>));
      await tester.pumpAndSettle();
      await tester.tap(find.text('Falta con goce de sueldo').last);
      await tester.pumpAndSettle();

      expect(find.text('Hora a la que llegarás'), findsNothing);
      expect(find.text('Adjuntar archivo (opcional)'), findsOneWidget);
    },
  );

  test(
    'anuncio tras checar: solo plan Free y solo si la checada quedó registrada',
    () {
      final free = CurrentUser.fromJson({'id': 1, 'show_ads': true});
      final paid = CurrentUser.fromJson({'id': 2, 'show_ads': false});
      PunchResult result({bool deferred = false, bool duplicate = false}) =>
          PunchResult(
            employeeName: 'Lucía',
            deferred: deferred,
            duplicate: duplicate,
            type: 'check_in',
            localTime: '08:57',
          );

      expect(shouldShowPunchAd(free, result()), isTrue);
      expect(shouldShowPunchAd(paid, result()), isFalse);
      expect(
        shouldShowPunchAd(free, result(deferred: true)),
        isFalse,
      ); // en cola (202)
      expect(
        shouldShowPunchAd(free, result(duplicate: true)),
        isFalse,
      ); // ya estaba registrada
      expect(shouldShowPunchAd(null, result()), isFalse);
    },
  );

  testWidgets(
    'la huella va abajo a la derecha del teclado, del tamaño de una tecla',
    (tester) async {
      await tester.pumpWidget(
        MaterialApp(
          home: Scaffold(
            body: Center(
              child: PinPad(
                onCompleted: (_) {},
                trailing: BiometricButton(gate: _Gate(), onPressed: () {}),
              ),
            ),
          ),
        ),
      );
      await tester.pumpAndSettle();

      final finger = tester.getRect(
        find.byIcon(LucideIcons.fingerprint).hitTestable(),
      );
      final zero = tester.getRect(find.text('0'));
      final backspace = tester.getRect(find.byIcon(LucideIcons.delete));
      final keySize = tester.getSize(
        find
            .ancestor(of: find.text('0'), matching: find.byType(SizedBox))
            .first,
      );
      final fingerKey = tester.getSize(
        find
            .ancestor(
              of: find.byIcon(LucideIcons.fingerprint),
              matching: find.byType(SizedBox),
            )
            .first,
      );

      expect(
        finger.center.dx,
        greaterThan(zero.center.dx),
      ); // a la derecha del 0
      expect(
        backspace.center.dx,
        lessThan(zero.center.dx),
      ); // borrar a la izquierda
      expect(
        (finger.center.dy - zero.center.dy).abs(),
        lessThan(1),
      ); // misma fila
      expect(fingerKey, keySize);
    },
  );
}

class _Gate implements BiometricGate {
  @override
  Future<bool> isAvailable() async => true;

  @override
  Future<bool> unlock() async => true;
}
