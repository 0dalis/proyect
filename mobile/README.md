# AsistControl Mobile

App de Flutter para los empleados (parte 1). El empleado entra con el código de su empresa, su correo y su contraseña, y registra su asistencia con su PIN de 6 dígitos o con la huella, el Face ID o el PIN/patrón del celular. Después puede agregar una foto opcional a su registro.

Habla con la API de Laravel de `backend/`.

## Requisitos

- Flutter 3.47 o mayor (`flutter doctor` sin errores para Android).
- Android Studio con un emulador de Android 6.0 (API 23) o mayor.
- Para iOS: una Mac con Xcode. El `ios/Podfile` aún no existe; se genera la primera vez que corres `flutter build ios` o `pod install` en la Mac. Ahí sube `platform :ios` a `'15.0'`, porque Firebase lo pide.
- El backend corriendo (ver el README de la raíz): `artisan serve`, `queue:work` y Redis.

## Correr la app

```bash
cd mobile
flutter pub get
flutter run --dart-define=API_URL=http://10.0.2.2:8010/api
```

`10.0.2.2` es el `localhost` de la PC visto desde el emulador de Android, y es el valor por defecto de `API_URL`.

**En un celular físico:** conecta el celular a la misma red Wi-Fi que la PC, arranca el backend escuchando en todas las interfaces y usa la IP de la PC.

```bash
# en backend/
../bin/php.cmd artisan serve --host=0.0.0.0 --port=8010

# en mobile/
flutter run --dart-define=API_URL=http://192.168.1.50:8010/api
```

En desarrollo, Android permite `http` sin cifrar solo en las compilaciones debug y profile (`android/app/src/debug/AndroidManifest.xml`). Las compilaciones release exigen `https`.

## Notificaciones push (Firebase)

Sin Firebase la app funciona igual: manda `push_token: null` y no recibe avisos. Para activarlo:

1. Crea un proyecto en https://console.firebase.google.com.
2. Instala las herramientas:
   ```bash
   npm install -g firebase-tools
   firebase login
   dart pub global activate flutterfire_cli
   ```
3. Desde `mobile/`, corre `flutterfire configure` y elige el proyecto, Android e iOS. Genera estos archivos:
   - `lib/firebase_options.dart`
   - `android/app/google-services.json`
   - `ios/Runner/GoogleService-Info.plist`

   También agrega el plugin `com.google.gms.google-services` a Gradle. Si no lo agrega, súmalo en `android/settings.gradle.kts` y en `android/app/build.gradle.kts`.
4. **iOS:** en Xcode activa *Push Notifications* y *Background Modes → Remote notifications*, y sube la llave APNs a Firebase.

Al iniciar sesión, la app manda su token de FCM al backend. Si Firebase lo renueva, lo actualiza con `PUT /api/devices/current/push-token`.

## Cómo funciona

- **Login:** se manda el código de empresa, el correo y la contraseña, junto con el identificador del celular, su llave pública y su token de push.
  - La primera vez, el celular genera un par de llaves RSA y las guarda en Keychain (iOS) o Keystore (Android).
  - Si la contraseña es temporal, la app pide una nueva y un PIN de 6 dígitos antes de seguir.
- **Máximo 2 celulares por usuario:**
  - Si ya hay sesión abierta en 2, el backend responde `409 device_limit` y la app muestra los dos celulares.
  - El empleado puede cerrar sesión en uno de ellos, o continuar en el nuevo. Si continúa, se cierra la sesión del más antiguo.
  - Cada petición manda `X-Device-Id`. Si la sesión se cerró en otro lado o un admin revocó el celular, el backend responde 401, la app borra la sesión y vuelve al login.
- **Checada:**
  - **Con PIN:** el empleado teclea su PIN de 6 dígitos.
  - **Con el botón de huella:** el celular pide huella, Face ID o su PIN/patrón, y la app firma la checada con la llave del celular. El dato biométrico nunca sale del teléfono; solo desbloquea la acción. Si el celular no tiene biometría ni bloqueo de pantalla, el botón no aparece.
  - Toda checada manda la ubicación para validar la geocerca de la oficina.
- **Resultado:** un modal muestra el nombre del empleado y la hora durante 3 segundos.
  - Si el sistema está saturado, el backend responde `202` y la checada queda en cola con su hora real. El modal dice "Tu registro está en proceso".
- **Foto opcional:** después del resultado, la app ofrece tomar una foto con la cámara frontal. Se puede cerrar sin tomarla. La foto se liga a la checada por su `client_uuid`, aunque la checada siga en cola.

## Probar en el emulador

- **Huella:**
  1. En el emulador, ve a Ajustes → Seguridad y configura un PIN y una huella.
  2. Al checar, abre *Extended controls (…) → Fingerprint* y toca *Touch sensor*.
- **Ubicación:** en *Extended controls → Location*, pon las coordenadas de la oficina de la empresa demo (las que capturaste en el panel) y presiona *Set location*.
- **Cámara:** el emulador usa una cámara virtual. Se configura en AVD Manager → Advanced → Front camera.
- **Checada en cola:** en `backend/.env` pon `PUNCH_MAX_CONCURRENT=0` y corre `artisan config:clear`. Al checar debe aparecer "en proceso", y el registro aparece cuando el `queue:work` lo procesa.

## Calidad

```bash
flutter analyze
flutter test
```
