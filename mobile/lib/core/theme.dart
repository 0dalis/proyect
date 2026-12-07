import 'package:flutter/material.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

/// Azul de AsistControl, el mismo del panel web (--color-blue-600);
/// cada empresa puede cambiarlo en el panel (brand_color).
const kBrandBlue = Color(0xFF1E6EF4);

/// Colores de estado, iguales en toda la app (asistencia, solicitudes, calendario).
class StatusColors {
  static const onTime = Color(0xFF16A34A);
  static const late = Color(0xFFD97706);
  static const absent = Color(0xFFDC2626);
  static const excused = Color(0xFF6366F1);
  static const pending = Color(0xFFF59E0B);
  static const rest = Color(0xFF94A3B8);
}

/// Esquinas: solo dos medidas en toda la app (círculos únicamente en avatares).
class Radii {
  static const card = 12.0;
  static const control = 10.0;
  static const tag = 6.0;
}

/// Grises neutros: el color de la empresa ya no tiñe fondos ni tarjetas.
class Neutrals {
  const Neutrals._(this.bg, this.surface, this.line, this.key, this.muted);

  static const light = Neutrals._(
    Color(0xFFF6F7F9),
    Colors.white,
    Color(0xFFE5E7EB),
    Color(0xFFF1F3F6),
    Color(0xFF64748B),
  );
  static const dark = Neutrals._(
    Color(0xFF0B0F17),
    Color(0xFF141A24),
    Color(0xFF253041),
    Color(0xFF1C2431),
    Color(0xFF94A3B8),
  );

  final Color bg;
  final Color surface;
  final Color line;

  /// Fondo de teclas e iconos en caja.
  final Color key;
  final Color muted;
}

/// "#0EA5E9" → Color; null o inválido → azul de AsistControl.
Color brandFromHex(String? hex) {
  final value = int.tryParse((hex ?? '').replaceFirst('#', ''), radix: 16);
  return value == null || (hex ?? '').length != 7
      ? kBrandBlue
      : Color(0xFF000000 | value);
}

double _contrast(Color a, Color b) {
  final (x, y) = (a.computeLuminance(), b.computeLuminance());
  return (x > y ? x + 0.05 : y + 0.05) / (x > y ? y + 0.05 : x + 0.05);
}

/// Texto sobre el color de la empresa: blanco u oscuro, el que se lea mejor.
Color onBrandFor(Color brand) =>
    _contrast(brand, Colors.white) >= _contrast(brand, const Color(0xFF0B1220))
    ? Colors.white
    : const Color(0xFF0B1220);

/// El color de la empresa oscurecido (o aclarado en modo oscuro) hasta 4.5:1
/// sobre [surface]: para enlaces, iconos activos y botones con texto.
Color brandInkFor(Color brand, Color surface, {required bool dark}) {
  final target = dark ? Colors.white : Colors.black;
  var out = brand;
  for (var t = 0.05; _contrast(out, surface) < 4.5 && t <= 1; t += 0.05) {
    out = Color.lerp(brand, target, t)!;
  }
  return out;
}

/// El color de la empresa tal cual y sus derivados legibles.
class BrandColors extends ThemeExtension<BrandColors> {
  const BrandColors({
    required this.brand,
    required this.onBrand,
    required this.neutrals,
  });

  /// Color elegido por la empresa: encabezado de Checar, tecla de huella.
  final Color brand;

  /// Texto e iconos encima de [brand].
  final Color onBrand;
  final Neutrals neutrals;

  /// Sin el tema de la app (pruebas de widgets sueltos): azul y grises claros.
  static BrandColors of(BuildContext context) =>
      Theme.of(context).extension<BrandColors>() ??
      const BrandColors(
        brand: kBrandBlue,
        onBrand: Colors.white,
        neutrals: Neutrals.light,
      );

  @override
  BrandColors copyWith({Color? brand, Color? onBrand, Neutrals? neutrals}) =>
      BrandColors(
        brand: brand ?? this.brand,
        onBrand: onBrand ?? this.onBrand,
        neutrals: neutrals ?? this.neutrals,
      );

  @override
  BrandColors lerp(BrandColors? other, double t) => other == null
      ? this
      : BrandColors(
          brand: Color.lerp(brand, other.brand, t)!,
          onBrand: Color.lerp(onBrand, other.onBrand, t)!,
          neutrals: t < 0.5 ? neutrals : other.neutrals,
        );
}

/// Tema de la app: fondo neutro, tarjetas blancas con borde fino, Outfit y
/// esquinas de 12/10 px. El color de la empresa solo marca lo principal.
ThemeData buildTheme(Color brand, Brightness brightness) {
  final dark = brightness == Brightness.dark;
  final n = dark ? Neutrals.dark : Neutrals.light;
  final text = dark ? const Color(0xFFE5E7EB) : const Color(0xFF0F172A);
  // primary = versión legible del color: botones, enlaces, seleccionados
  final ink = brandInkFor(brand, n.surface, dark: dark);

  final scheme = ColorScheme.fromSeed(seedColor: brand, brightness: brightness)
      .copyWith(
        primary: ink,
        onPrimary: onBrandFor(ink),
        primaryContainer: Color.alphaBlend(
          brand.withValues(alpha: 0.16),
          n.surface,
        ),
        onPrimaryContainer: ink,
        secondaryContainer: n.key,
        onSecondaryContainer: text,
        surface: n.surface,
        onSurface: text,
        onSurfaceVariant: n.muted,
        surfaceContainerLowest: n.surface,
        surfaceContainerLow: n.surface,
        surfaceContainer: n.surface,
        surfaceContainerHigh: n.key,
        surfaceContainerHighest: n.key,
        surfaceTint: Colors.transparent,
        outline: n.muted,
        outlineVariant: n.line,
      );

  final controlShape = RoundedRectangleBorder(
    borderRadius: BorderRadius.circular(Radii.control),
  );
  OutlineInputBorder inputBorder(Color color, [double width = 1]) =>
      OutlineInputBorder(
        borderRadius: BorderRadius.circular(Radii.control),
        borderSide: BorderSide(color: color, width: width),
      );

  return ThemeData(
    useMaterial3: true,
    colorScheme: scheme,
    fontFamily: 'Outfit',
    scaffoldBackgroundColor: n.bg,
    dividerColor: n.line,
    extensions: [
      BrandColors(brand: brand, onBrand: onBrandFor(brand), neutrals: n),
    ],
    actionIconTheme: ActionIconThemeData(
      backButtonIconBuilder: (_) => const Icon(LucideIcons.arrowLeft),
      drawerButtonIconBuilder: (_) => const Icon(LucideIcons.menu),
    ),
    appBarTheme: AppBarTheme(
      centerTitle: false,
      elevation: 0,
      scrolledUnderElevation: 0,
      backgroundColor: n.bg,
      foregroundColor: text,
      titleTextStyle: TextStyle(
        fontFamily: 'Outfit',
        fontSize: 20,
        fontWeight: FontWeight.w700,
        color: text,
      ),
    ),
    cardTheme: CardThemeData(
      elevation: 0,
      margin: EdgeInsets.zero,
      color: n.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(Radii.card),
        side: BorderSide(color: n.line),
      ),
    ),
    dividerTheme: DividerThemeData(color: n.line, space: 1, thickness: 1),
    filledButtonTheme: FilledButtonThemeData(
      style: FilledButton.styleFrom(
        minimumSize: const Size.fromHeight(52),
        shape: controlShape,
        textStyle: const TextStyle(
          fontFamily: 'Outfit',
          fontSize: 16,
          fontWeight: FontWeight.w600,
        ),
      ),
    ),
    outlinedButtonTheme: OutlinedButtonThemeData(
      style: OutlinedButton.styleFrom(
        minimumSize: const Size.fromHeight(48),
        shape: controlShape,
        side: BorderSide(color: n.line),
        textStyle: const TextStyle(
          fontFamily: 'Outfit',
          fontSize: 15,
          fontWeight: FontWeight.w600,
        ),
      ),
    ),
    textButtonTheme: TextButtonThemeData(
      style: TextButton.styleFrom(
        shape: controlShape,
        textStyle: const TextStyle(
          fontFamily: 'Outfit',
          fontWeight: FontWeight.w600,
        ),
      ),
    ),
    iconButtonTheme: IconButtonThemeData(
      style: IconButton.styleFrom(shape: controlShape),
    ),
    floatingActionButtonTheme: FloatingActionButtonThemeData(
      elevation: 0,
      highlightElevation: 0,
      backgroundColor: ink,
      foregroundColor: onBrandFor(ink),
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(Radii.card),
      ),
    ),
    segmentedButtonTheme: SegmentedButtonThemeData(
      style: SegmentedButton.styleFrom(
        shape: controlShape,
        side: BorderSide(color: n.line),
        selectedBackgroundColor: n.key,
        selectedForegroundColor: text,
        textStyle: const TextStyle(
          fontFamily: 'Outfit',
          fontWeight: FontWeight.w600,
        ),
      ),
    ),
    chipTheme: ChipThemeData(
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(Radii.control),
      ),
      side: BorderSide(color: n.line),
      backgroundColor: n.surface,
      selectedColor: n.key,
      labelStyle: TextStyle(
        fontFamily: 'Outfit',
        fontWeight: FontWeight.w600,
        color: text,
      ),
    ),
    inputDecorationTheme: InputDecorationTheme(
      filled: true,
      fillColor: n.surface,
      border: inputBorder(n.line),
      enabledBorder: inputBorder(n.line),
      focusedBorder: inputBorder(ink, 1.5),
    ),
    dialogTheme: DialogThemeData(
      backgroundColor: n.surface,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(Radii.card),
      ),
    ),
    bottomSheetTheme: BottomSheetThemeData(
      backgroundColor: n.surface,
      shape: const RoundedRectangleBorder(
        borderRadius: BorderRadius.vertical(top: Radius.circular(16)),
      ),
    ),
    snackBarTheme: SnackBarThemeData(
      behavior: SnackBarBehavior.floating,
      shape: RoundedRectangleBorder(
        borderRadius: BorderRadius.circular(Radii.control),
      ),
    ),
    drawerTheme: DrawerThemeData(
      backgroundColor: n.surface,
      shape: const RoundedRectangleBorder(),
    ),
    listTileTheme: ListTileThemeData(shape: controlShape, iconColor: text),
    progressIndicatorTheme: ProgressIndicatorThemeData(
      color: ink,
      linearTrackColor: n.line,
      borderRadius: BorderRadius.circular(2),
    ),
  );
}
