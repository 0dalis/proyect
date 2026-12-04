import 'package:asistcontrol/features/history/history_api.dart';
import 'package:flutter_test/flutter_test.dart';

AttendanceStats _stats(int worked, int absences, {int lates = 0}) =>
    AttendanceStats({
      'worked_days': worked,
      'unjustified_absences': absences,
      'lates': lates,
    }, const [], DateTime(2026, 1, 1));

void main() {
  test('asistencia = días que vino / días laborables transcurridos', () {
    // Día 3 del mes: vino 1 y faltó 2
    final s = _stats(1, 2);
    expect(s.attendance!.round(), 33);
    expect(s.attendanceMessage, contains('33% de asistencia'));
    expect(s.attendanceMessage, contains('justificar tus 2 faltas'));
  });

  test('sin faltas el mensaje depende de los retardos', () {
    expect(_stats(3, 0).attendance, 100);
    expect(_stats(3, 0).attendanceMessage, startsWith('¡Excelente!'));
    expect(_stats(3, 0, lates: 1).attendanceMessage, contains('1 retardo'));
    expect(_stats(2, 1).attendanceMessage, contains('justificar tu falta'));
  });

  test('sin días que contar no hay porcentaje', () {
    expect(_stats(0, 0).attendance, isNull);
    expect(_stats(0, 0).attendanceMessage, 'Aún no hay registros este mes.');
  });

  test('sin inicio de registro no se habla de faltas', () {
    final s = AttendanceStats(const {}, const [], null);
    expect(s.attendanceMessage, 'Tu registro empieza con tu primera checada.');
  });
}
