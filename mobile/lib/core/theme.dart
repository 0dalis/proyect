import 'package:flutter/material.dart';

/// Índigo de AsistControl; cada empresa puede cambiarlo en el panel (brand_color).
const kBrandIndigo = Color(0xFF4F46E5);

/// Colores de estado, iguales en toda la app (asistencia, solicitudes, calendario).
class StatusColors {
  static const onTime = Color(0xFF16A34A);
  static const late = Color(0xFFD97706);
  static const absent = Color(0xFFDC2626);
  static const excused = Color(0xFF6366F1);
  static const pending = Color(0xFFF59E0B);
  static const rest = Color(0xFF94A3B8);
}

/// "#0EA5E9" → Color; null o inválido → índigo de AsistControl.
Color brandFromHex(String? hex) {
  final value = int.tryParse((hex ?? '').replaceFirst('#', ''), radix: 16);
  return value == null || (hex ?? '').length != 7
      ? kBrandIndigo
      : Color(0xFF000000 | value);
}

/// Tema de la maqueta: tarjetas redondeadas sobre fondo gris muy claro.
ThemeData buildTheme(Color brand, Brightness brightness) {
  final scheme = ColorScheme.fromSeed(
    seedColor: brand,
    brightness: brightness,
  ).copyWith(primary: brand);
  final dark = brightness == Brightness.dark;

  return ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    scaffoldBackgroundColor: dark
        ? const Color(0xFF0F172A)
        : const Color(0xFFF5F6FB),
    appBarTheme: AppBarTheme(
      centerTitle: true,
      elevation: 0,
      scrolledUnderElevation: 0,
      backgroundColor: dark ? const Color(0xFF0F172A) : const Color(0xFFF5F6FB),
      titleTextStyle: TextStyle(
        fontSize: 18,
        fontWeight: FontWeight.w700,
        color: scheme.onSurface,
      ),
    ),
    cardTheme: CardThemeData(
      elevation: 0,
      margin: EdgeInsets.zero,
      color: dark ? const Color(0xFF1E293B) : Colors.white,
      shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(18)),
    ),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size.fromHeight(52),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
        textStyle: const TextStyle(fontSize: 16, fontWeight: FontWeight.w600),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        minimumSize: const Size.fromHeight(48),
        shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14)),
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: dark ? const Color(0xFF1E293B) : Colors.white,
      border: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: BorderSide(color: scheme.outlineVariant),
      ),
      enabledBorder: OutlineInputBorder(
        borderRadius: BorderRadius.circular(14),
        borderSide: BorderSide(color: scheme.outlineVariant),
      ),
    ),
    navigationBarTheme: NavigationBarThemeData(
      backgroundColor: dark ? const Color(0xFF1E293B) : Colors.white,
      indicatorColor: brand.withValues(alpha: 0.14),
    ),
  );
}
