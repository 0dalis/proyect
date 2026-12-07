/// A qué pantalla lleva una notificación (push o de la lista) según de qué trata.
/// Lo que no tiene pantalla propia abre la lista de notificaciones.
String notificationRoute(Map<String, dynamic> data) {
  // En el push los valores llegan como texto; en la lista, como número
  final id = int.tryParse('${data['subject_id'] ?? ''}');
  return switch ((data['subject_type'], data['type'])) {
    ('announcement', _) when id != null => '/announcements/$id',
    ('event', _) when id != null => '/events/$id',
    (_, 'request_submitted') => '/approvals',
    (_, 'request_approved' || 'request_rejected') => '/my-requests',
    _ => '/notifications',
  };
}
