import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:lucide_icons_flutter/lucide_icons.dart';

import '../../core/api/api_exception.dart';
import 'session_controller.dart';

/// Primer acceso con contraseña temporal: contraseña nueva y PIN de checada.
class FirstAccessScreen extends StatefulWidget {
  const FirstAccessScreen({super.key, required this.session});

  final SessionController session;

  @override
  State<FirstAccessScreen> createState() => _FirstAccessScreenState();
}

class _FirstAccessScreenState extends State<FirstAccessScreen> {
  final _form = GlobalKey<FormState>();
  final _password = TextEditingController();
  final _passwordConfirmation = TextEditingController();
  final _pin = TextEditingController();
  final _pinConfirmation = TextEditingController();
  bool _busy = false;
  String? _error;

  @override
  void dispose() {
    for (final c in [
      _password,
      _passwordConfirmation,
      _pin,
      _pinConfirmation,
    ]) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await widget.session.completeFirstAccess(
        password: _password.text,
        passwordConfirmation: _passwordConfirmation.text,
        pin: _pin.text,
        pinConfirmation: _pinConfirmation.text,
      );
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
    if (mounted) setState(() => _busy = false);
  }

  String? _validatePassword(String? value) {
    final v = value ?? '';
    if (v.length < 8) return 'Usa al menos 8 caracteres.';
    if (!RegExp(r'[A-Za-z]').hasMatch(v) || !RegExp(r'\d').hasMatch(v)) {
      return 'Combina letras y números.';
    }
    return null;
  }

  Widget _pinField(
    TextEditingController controller,
    String label, {
    String? Function(String?)? validator,
  }) => TextFormField(
    controller: controller,
    enabled: !_busy,
    obscureText: true,
    keyboardType: TextInputType.number,
    maxLength: 6,
    inputFormatters: [FilteringTextInputFormatter.digitsOnly],
    decoration: InputDecoration(
      labelText: label,
      prefixIcon: const Icon(LucideIcons.grid3x3),
      border: const OutlineInputBorder(),
    ),
    validator: validator,
  );

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);

    return Scaffold(
      appBar: AppBar(
        title: const Text('Configura tu cuenta'),
        actions: [
          TextButton(
            onPressed: _busy ? null : widget.session.logout,
            child: const Text('Cerrar sesión'),
          ),
        ],
      ),
      body: SafeArea(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: Form(
            key: _form,
            child: Column(
              crossAxisAlignment: CrossAxisAlignment.stretch,
              children: [
                Text(
                  'Tu contraseña es temporal. Elige una nueva y crea el PIN de 6 dígitos '
                  'con el que vas a checar.',
                  style: theme.textTheme.bodyMedium,
                ),
                const SizedBox(height: 24),
                TextFormField(
                  controller: _password,
                  enabled: !_busy,
                  obscureText: true,
                  decoration: const InputDecoration(
                    labelText: 'Contraseña nueva',
                    helperText: 'Mínimo 8 caracteres, con letras y números',
                    prefixIcon: Icon(LucideIcons.lock),
                    border: OutlineInputBorder(),
                  ),
                  validator: _validatePassword,
                ),
                const SizedBox(height: 16),
                TextFormField(
                  controller: _passwordConfirmation,
                  enabled: !_busy,
                  obscureText: true,
                  decoration: const InputDecoration(
                    labelText: 'Confirma la contraseña',
                    prefixIcon: Icon(LucideIcons.lock),
                    border: OutlineInputBorder(),
                  ),
                  validator: (v) => v == _password.text
                      ? null
                      : 'Las contraseñas no coinciden.',
                ),
                const SizedBox(height: 24),
                _pinField(
                  _pin,
                  'PIN de 6 dígitos',
                  validator: (v) => (v ?? '').length == 6
                      ? null
                      : 'El PIN debe tener 6 dígitos.',
                ),
                const SizedBox(height: 8),
                _pinField(
                  _pinConfirmation,
                  'Confirma el PIN',
                  validator: (v) =>
                      v == _pin.text ? null : 'Los PIN no coinciden.',
                ),
                if (_error != null) ...[
                  const SizedBox(height: 8),
                  Text(
                    _error!,
                    style: TextStyle(color: theme.colorScheme.error),
                    textAlign: TextAlign.center,
                  ),
                ],
                const SizedBox(height: 24),
                FilledButton(
                  onPressed: _busy ? null : _submit,
                  style: FilledButton.styleFrom(
                    minimumSize: const Size.fromHeight(52),
                  ),
                  child: _busy
                      ? const SizedBox.square(
                          dimension: 20,
                          child: CircularProgressIndicator(strokeWidth: 2),
                        )
                      : const Text('Guardar y continuar'),
                ),
              ],
            ),
          ),
        ),
      ),
    );
  }
}
