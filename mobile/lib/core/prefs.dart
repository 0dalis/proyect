import 'package:flutter/material.dart';

import 'storage/secure_store.dart';

/// Preferencias del celular: tema (sistema, claro u oscuro) y abrir la app con
/// huella / Face ID. Se guardan cifradas y no se borran al cerrar sesión.
class AppPrefs extends ChangeNotifier {
  AppPrefs(this._store);

  final SecureStore _store;

  ThemeMode _themeMode = ThemeMode.system;
  bool _appLock = false;

  ThemeMode get themeMode => _themeMode;
  bool get appLock => _appLock;

  Future<void> load() async {
    _themeMode = switch (await _store.pref('theme')) {
      'light' => ThemeMode.light,
      'dark' => ThemeMode.dark,
      _ => ThemeMode.system,
    };
    _appLock = await _store.pref('app_lock') == '1';
    notifyListeners();
  }

  Future<void> setThemeMode(ThemeMode mode) async {
    _themeMode = mode;
    notifyListeners();
    await _store.savePref('theme', mode.name);
  }

  Future<void> setAppLock(bool enabled) async {
    _appLock = enabled;
    notifyListeners();
    await _store.savePref('app_lock', enabled ? '1' : '0');
  }
}
