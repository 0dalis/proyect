import 'package:flutter/material.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/theme.dart';
import '../../core/widgets.dart';
import '../auth/session_controller.dart';
import '../punch/biometric_gate.dart';

/// 19. Configuración: datos de la empresa (solo lectura; el logo y el color se
/// cambian en el panel web) y preferencias de este celular.
/// 20. Abrir la app con huella / Face ID.
class SettingsScreen extends StatelessWidget {
  const SettingsScreen({super.key, required this.session, this.gate});

  final SessionController session;
  final BiometricGate? gate;

  @override
  Widget build(BuildContext context) {
    final user = session.user!;
    final prefs = session.prefs;
    final brand = brandFromHex(user.brandColor);

    return Scaffold(
      appBar: AppBar(title: const Text('Configuración')),
      body: ListenableBuilder(
        listenable: prefs,
        builder: (context, _) => ListView(
          padding: const EdgeInsets.all(16),
          children: [
            // Logo y color: solo a quien los administra le sirve verlos
            if (user.role != 'employee') ...[
              SectionCard(
                title: 'Personalización de la app',
                child: Column(
                  children: [
                    Row(
                      children: [
                        Container(
                          width: 56,
                          height: 56,
                          decoration: BoxDecoration(
                            borderRadius: BorderRadius.circular(14),
                            color: brand.withValues(alpha: 0.1),
                          ),
                          clipBehavior: Clip.antiAlias,
                          child: AuthImage(
                            api: session.api,
                            url: user.logoUrl,
                            fit: BoxFit.contain,
                            fallback: Icon(LucideIcons.building, color: brand),
                          ),
                        ),
                        const SizedBox(width: 12),
                        Expanded(
                          child: Text(
                            'Logo de la empresa',
                            style: TextStyle(
                              color: Theme.of(context).colorScheme.outline,
                            ),
                          ),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    Row(
                      children: [
                        Expanded(
                          child: Text(
                            'Color principal',
                            style: TextStyle(
                              color: Theme.of(context).colorScheme.outline,
                            ),
                          ),
                        ),
                        Container(
                          width: 22,
                          height: 22,
                          decoration: BoxDecoration(
                            color: brand,
                            borderRadius: BorderRadius.circular(6),
                          ),
                        ),
                        const SizedBox(width: 8),
                        Text(
                          user.brandColor?.toUpperCase() ?? '#4F46E5',
                          style: const TextStyle(fontFamily: 'monospace'),
                        ),
                      ],
                    ),
                    const SizedBox(height: 8),
                    Text(
                      user.isOwner
                          ? 'Cámbialos en el panel web: Configuración.'
                          : 'Los define tu empresa desde el panel web.',
                      style: TextStyle(
                        fontSize: 12,
                        color: Theme.of(context).colorScheme.outline,
                      ),
                    ),
                  ],
                ),
              ),
              const SizedBox(height: 16),
            ],
            SectionCard(
              title: 'Información de la empresa',
              child: Column(
                children: [
                  InfoRow('Nombre', user.companyName),
                  if (user.companyCode != null)
                    InfoRow('Código de empresa', user.companyCode!),
                ],
              ),
            ),
            const SizedBox(height: 16),
            SectionCard(
              title: 'Este celular',
              child: Column(
                children: [
                  const Align(
                    alignment: Alignment.centerLeft,
                    child: Text('Tema'),
                  ),
                  const SizedBox(height: 8),
                  SegmentedButton<ThemeMode>(
                    segments: const [
                      ButtonSegment(
                        value: ThemeMode.system,
                        label: Text('Sistema'),
                      ),
                      ButtonSegment(
                        value: ThemeMode.light,
                        label: Text('Claro'),
                      ),
                      ButtonSegment(
                        value: ThemeMode.dark,
                        label: Text('Oscuro'),
                      ),
                    ],
                    selected: {prefs.themeMode},
                    onSelectionChanged: (s) => prefs.setThemeMode(s.first),
                  ),
                  const SizedBox(height: 8),
                  SwitchListTile(
                    contentPadding: EdgeInsets.zero,
                    title: const Text('Abrir con huella o Face ID'),
                    subtitle: const Text(
                      'Al abrir la app se pide tu huella, Face ID o el bloqueo del celular.',
                    ),
                    value: prefs.appLock,
                    onChanged: (enabled) async {
                      final auth = gate ?? LocalAuthGate();
                      if (enabled && !await auth.isAvailable()) {
                        if (context.mounted) {
                          showMessage(
                            context,
                            'Este celular no tiene huella, Face ID ni bloqueo de pantalla.',
                          );
                        }
                        return;
                      }
                      // Confirmar antes de activarlo: si no puede desbloquear, no se queda fuera
                      if (enabled && !await auth.unlock()) return;
                      await prefs.setAppLock(enabled);
                    },
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }
}
