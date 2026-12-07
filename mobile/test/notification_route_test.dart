import 'package:asistcontrol/core/notification_route.dart';
import 'package:flutter_test/flutter_test.dart';

void main() {
  test('cada notificación abre su pantalla', () {
    // Push: todo llega como texto
    expect(
      notificationRoute({
        'type': 'announcement',
        'subject_type': 'announcement',
        'subject_id': '7',
      }),
      '/announcements/7',
    );
    expect(
      notificationRoute({
        'type': 'event',
        'subject_type': 'event',
        'subject_id': '3',
      }),
      '/events/3',
    );
    // Lista de la campana: el id es número
    expect(
      notificationRoute({
        'type': 'event',
        'subject_type': 'event',
        'subject_id': 3,
      }),
      '/events/3',
    );
    expect(
      notificationRoute({
        'type': 'request_submitted',
        'subject_type': 'request',
        'subject_id': '9',
      }),
      '/approvals',
    );
    expect(
      notificationRoute({
        'type': 'request_approved',
        'subject_type': 'request',
        'subject_id': '9',
      }),
      '/my-requests',
    );
    expect(
      notificationRoute({
        'type': 'request_rejected',
        'subject_type': 'request',
        'subject_id': '9',
      }),
      '/my-requests',
    );
    // Sin id, desconocido o de prueba: la lista
    expect(
      notificationRoute({
        'type': 'announcement',
        'subject_type': 'announcement',
        'subject_id': '',
      }),
      '/notifications',
    );
    expect(notificationRoute({'type': 'test'}), '/notifications');
    expect(notificationRoute({}), '/notifications');
  });
}
