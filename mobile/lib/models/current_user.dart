/// Usuario de la sesión (GET /api/me, CurrentUserResource de Laravel).
class CurrentUser {
  CurrentUser({
    required this.id,
    required this.name,
    required this.email,
    required this.mustChangePassword,
    required this.companyName,
    this.role = 'employee',
    this.roleLabel = '',
    this.permissions = const [],
    this.employee,
    this.companyCode,
    this.logoUrl,
    this.avatarUrl,
    this.brandColor,
    this.bonusesEnabled = false,
    this.modules = const [],
    this.punchPhotoDays = 0,
    this.showAds = false,
    this.adFreeUntil,
  });

  final int id;
  final String name;
  final String email;

  /// owner | admin | manager | employee
  final String role;
  final String roleLabel;

  /// Permisos del rol (el dueño los recibe todos), p. ej. kiosk.operate.
  final List<String> permissions;

  bool can(String permission) => permissions.contains(permission);

  bool get isOwner => role == 'owner';

  /// Checar a otros empleados con su credencial QR o número + PIN.
  bool get canUseKiosk => can('kiosk.operate');

  /// Bandeja de aprobación: vacaciones o el resto de solicitudes.
  bool get canApprove => can('requests.approve') || can('vacations.approve');

  /// Equipo de hoy: quien ve a otros empleados (dueño, admin, gerente).
  bool get canSeeTeam => role != 'employee' && can('employees.view');

  /// Gráficas: dueño y RH de toda la empresa; el gerente, de sus áreas (lo filtra el servidor).
  bool get canSeeCharts => isOwner || can('reports.view');

  /// Contraseña temporal: debe cambiarla y crear su PIN antes de seguir.
  final bool mustChangePassword;
  final String companyName;
  final String? companyCode;

  /// Rutas relativas del backend (/api/...); se completan con AppConfig.fileUrl.
  final String? logoUrl;
  final String? avatarUrl;

  /// Color de la app que eligió la empresa (#RRGGBB); null = índigo de AsistControl.
  final String? brandColor;
  final bool bonusesEnabled;

  /// Módulos del plan de la empresa (announcements, events…): qué secciones ve.
  final List<String> modules;

  /// Días que el plan guarda la foto del lugar de trabajo; 0 = su plan no la incluye (Free).
  final int punchPhotoDays;
  bool get canAddPunchPhoto => punchPhotoDays > 0;

  /// Plan Free: ve publicidad (lo decide el backend). Dueño y RH nunca.
  final bool showAds;

  /// Días sin anuncios ganados con el video recompensado.
  final DateTime? adFreeUntil;

  /// null si el usuario no está ligado a un empleado (dueño o admin).
  final EmployeeInfo? employee;

  String get firstName => name.trim().split(' ').first;

  factory CurrentUser.fromJson(Map<String, dynamic> json) {
    final employee = json['employee'] as Map<String, dynamic>?;
    final company = json['company'] as Map<String, dynamic>? ?? const {};

    return CurrentUser(
      id: json['id'] as int,
      name: json['name'] as String? ?? '',
      email: json['email'] as String? ?? '',
      mustChangePassword: json['must_change_password'] as bool? ?? false,
      companyName: company['name'] as String? ?? '',
      companyCode: company['code'] as String?,
      logoUrl: company['logo_url'] as String?,
      brandColor: company['brand_color'] as String?,
      // Además del módulo, que haya algún bono que este empleado pueda ver
      bonusesEnabled:
          (company['bonuses_enabled'] as bool? ?? false) &&
          (employee?['has_visible_bonuses'] as bool? ?? true),
      modules: (company['modules'] as List? ?? const []).cast<String>(),
      punchPhotoDays: company['punch_photo_days'] as int? ?? 0,
      avatarUrl: json['avatar_url'] as String?,
      showAds: json['show_ads'] as bool? ?? false,
      adFreeUntil: DateTime.tryParse('${json['ad_free_until'] ?? ''}')
          ?.toLocal(),
      role: json['role'] as String? ?? 'employee',
      roleLabel: json['role_label'] as String? ?? '',
      permissions: (json['permissions'] as List? ?? const [])
          .map((p) => '$p')
          .toList(),
      employee: employee == null ? null : EmployeeInfo.fromJson(employee),
    );
  }
}

class EmployeeInfo {
  EmployeeInfo({
    required this.id,
    required this.name,
    this.employeeCode,
    this.officeName,
    this.officeTimezone,
    this.hasPin = true,
    this.trackedSince,
  });

  final int id;
  final String name;
  final String? employeeCode;

  /// Oficina asignada en el panel ("Oficina CDMX").
  final String? officeName;
  final String? officeTimezone;
  final bool hasPin;

  /// Desde cuándo hay datos suyos (inicio de registro); null = aún no checa.
  /// No se puede pedir ni ver nada antes.
  final DateTime? trackedSince;

  factory EmployeeInfo.fromJson(Map<String, dynamic> json) {
    final office = json['office'] as Map<String, dynamic>?;

    return EmployeeInfo(
      id: json['id'] as int,
      name: json['name'] as String? ?? '',
      employeeCode: json['employee_code'] as String?,
      officeName: office?['name'] as String?,
      officeTimezone: office?['timezone'] as String?,
      hasPin: json['has_pin'] as bool? ?? true,
      trackedSince: DateTime.tryParse(json['tracked_since'] as String? ?? ''),
    );
  }
}
