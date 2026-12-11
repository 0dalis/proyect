# AsistControl

Control de asistencia multiempresa: panel web, kiosko, app móvil y facturación con Stripe.

| Carpeta | Qué es | Stack |
|---|---|---|
| `backend/` | API, panel de Super Admin (Filament), colas y tareas programadas | Laravel 13, PHP 8.3, MySQL, Redis |
| `frontend/` | Panel de empresas, kiosko y landing | Angular 21 (sin SSR) |
| `mobile/` | App de empleados (checar, solicitudes, avisos) | Flutter |
| `jaly-system/` | Sitio del proveedor, con formulario de contacto que llama a la API | Angular 21 (prerender) |
| `maqueta-app.html` | Maqueta visual de la app. **No se publica.** | HTML estático |

---

## Desarrollo local

Requisitos: PHP 8.3 con `zip` e `intl`, Composer 2, MySQL 8, Redis, Node 22 LTS, Mailpit (correo en `localhost:8025`). Con Laragon se tiene casi todo.

```bash
# Backend (http://localhost:8010)
cd backend
cp .env.example .env          # leer los comentarios del archivo
composer install
php artisan key:generate
php artisan migrate
php artisan db:seed           # SOLO en local: crea planes, super admin y empresas demo
php artisan serve --port=8010
php artisan queue:work --queue=deferred-punches,default                 # en otra terminal
php artisan queue:work redis-long --queue=tenant-moves,default          # y otra: jobs largos

# Frontend (http://localhost:4200, reenvía /api y /sanctum al backend)
cd frontend && npm install && npm start
```

Notificaciones push en local: descomprime `backend/firebase-credentials.rar` en `backend/storage/app/` (pide la contraseña al equipo; no se escribe en el repo) y pon en tu `.env`:
`FIREBASE_CREDENTIALS="<ruta absoluta al proyecto>/backend/storage/app/firebase-credentials.json"`.

Cuentas demo (solo local, contraseña `password`): `owner@demo.test`, `rh@demo.test`, `gerente@demo.test`, `empleado@demo.test`.
Para que el Inicio tenga checadas de hoy (capturas del landing): `php artisan db:seed --class=DemoTodaySeeder`.

---

# Lanzamiento a producción

Lista ordenada. Los puntos marcados **🔴** bloquean el lanzamiento.

## 1. Pendientes de seguridad antes de desplegar

- [ ] 🔴 **Generar un `APP_KEY` nuevo para producción.** El `backend/.env` se subió al repositorio en un commit de noviembre de 2026 y sigue en el historial de `origin/main`, con el `APP_KEY` que se usa hoy en local. En el servidor corre `php artisan key:generate` y no copies el de local.
  - Si el repositorio es o será público, limpia el historial (`git filter-repo` o BFG) y avisa a quien tenga clones.
  - En ese mismo commit iba un `google-services.json`. No es secreto, pero restringe su API key (ver la sección de app móvil).
- [ ] **Primer Super Admin.** Define `SUPERADMIN_EMAIL` y `SUPERADMIN_PASSWORD` en el `.env` antes de correr `PlatformSeeder`, y quítalas del `.env` después.
  - En producción, sin esas variables no se crea ningún Super Admin. La cuenta de prueba `superadmin@asistcontrol.test` solo se crea fuera de producción.
  - Volver a correr el seeder no cambia contraseñas.
  - Después, activa la verificación en dos pasos obligatoria (ajuste `super_admin_mfa_required`).
- [x] **Seeders demo bloqueados en producción.** `DemoCompanySeeder`, `DemoHistorySeeder` y `DemoTodaySeeder` lanzan un error si `APP_ENV=production`, y en producción `db:seed` sin `--class` solo corre `PlatformSeeder`.
- [ ] Ampliar el `.gitignore` de la raíz: `backend/.env.*` (excepto `.env.example`), `*service-account*.json`, `/google-services.json`, `.vscode/*.log`, `backend/.phpunit.result.cache`.
- [ ] Sacar del índice los archivos que solo hacen ruido: `git rm --cached .vscode/.server-controller-port.log backend/.phpunit.result.cache`.

## 2. Servidor

Sistema operativo: **Ubuntu Server 24.04 LTS** (trae PHP 8.3). Instalación paso a paso en la sección 6.

| Componente | Versión / notas |
|---|---|
| PHP | **8.3 o superior** con `pdo_mysql`, `mbstring`, `xml`, `dom`, `curl`, `openssl`, `fileinfo`, `tokenizer`, `ctype`, `bcmath`, **`intl`** (Filament), **`zip`** (exportaciones y Excel) y `gd` (imágenes en PDF). `redis` no hace falta: se usa predis. |
| MySQL | 8.0 recomendado (columnas JSON y `CREATE DATABASE` en tiempo de ejecución). |
| Redis | Obligatorio: colas, caché y la marca de "empresa migrando". Con contraseña. |
| Node | 22 LTS, solo para compilar el frontend y los assets de Filament. |
| HTTPS | Obligatorio (cookies seguras, enlaces firmados en correos, app móvil en release). |

### Base de datos (multiempresa)
- Base central: `DB_DATABASE` (ej. `asist_central`).
- Bases de empresas con prefijo `TENANT_DB_PREFIX=asist_`:
  - `asist_pool_basic`: planes Free y Básico.
  - `asist_pool_plus`: plan Plus.
  - `asist_tenant_{id}`: una por cada empresa Premium.
- La app crea y migra esas bases **sola**, dentro de la petición de registro. Por eso el usuario de MySQL necesita permisos sobre el prefijo:
  ```sql
  CREATE USER 'asist'@'localhost' IDENTIFIED BY '<contraseña fuerte>';
  GRANT ALL PRIVILEGES ON `asist\_%`.* TO 'asist'@'localhost';
  ```
  El nombre de la base central debe empezar con `asist_`, o hay que darle permisos aparte.

## 3. Variables de entorno de producción (`backend/.env`)

Partir de `backend/.env.example` y cambiar como mínimo. De dónde sale cada clave externa: sección 5.

| Variable | Producción |
|---|---|
| `APP_ENV` | `production` **exactamente**. Con otro valor (ej. `staging`), un reCAPTCHA sin claves se salta en silencio y Stripe sin claves entra en "modo demo" sin cobrar. |
| `APP_DEBUG` | `false` |
| `APP_KEY` | nuevo, ver la sección 1 |
| `APP_URL` | `https://<dominio>` (se usa en enlaces firmados de los correos) |
| `FRONTEND_URL` | `https://<dominio del panel>` |
| `SANCTUM_STATEFUL_DOMAINS` | dominio del panel, sin `https://` (ej. `app.asistcontrol.mx`) |
| `CORS_ALLOWED_ORIGINS` | dominio del panel **y** `https://jaly-system.com` (su formulario llama a `/api/contact`). Quitar los `localhost`. |
| `SESSION_SECURE_COOKIE` | `true` (no está en `.env.example`; agregarla) |
| `SESSION_DOMAIN` | `null` si panel y API comparten dominio; `.asistcontrol.mx` si usan subdominios |
| `LOG_LEVEL` | `warning` |
| `LOG_STACK` / `LOG_DAILY_DAYS` | `daily` / `14` (un archivo por día) |
| `TELESCOPE_ENABLED` | `false` (actívalo solo para diagnosticar; solo lo abre un Super Admin) |
| `DB_*` | el usuario `asist` con contraseña |
| `REDIS_HOST` / `REDIS_PASSWORD` | Redis del servidor |
| `TRUSTED_PROXIES` | IP del proxy (ej. `127.0.0.1` si Nginx está en el mismo servidor), varias separadas por coma, o `*` si solo se llega por el proxy. Sin esto Laravel cree que todo llega por `http` y con la IP del proxy. |
| `SUPERADMIN_EMAIL` / `SUPERADMIN_PASSWORD` | solo para el primer `PlatformSeeder`; quitarlas después |
| `APP_MAINTENANCE_DRIVER` | `cache` si hay más de un servidor |
| `MAIL_*` | proveedor real (SES, Postmark, Resend, SMTP). `MAIL_FROM_ADDRESS` en un dominio propio, no `.test` |
| `SUPPORT_EMAIL` | correo real de soporte |
| `STRIPE_KEY` / `STRIPE_SECRET` | claves **live** (`pk_live_…` / `sk_live_…`). Hoy en local son de prueba. |
| `STRIPE_WEBHOOK_SECRET` | el `whsec_…` del webhook **live** (sección 5.1) |
| `RECAPTCHA_SITE_KEY` / `RECAPTCHA_SECRET_KEY` | obligatorias: en producción, sin claves **nadie puede iniciar sesión ni registrarse** |
| `GOOGLE_CLIENT_ID` | opcional ("Continuar con Google") |
| `FIREBASE_CREDENTIALS` | ruta absoluta en el servidor al JSON de la cuenta de servicio, fuera del repo |
| `WHATSAPP_NUMBER` | opcional; solo dígitos con lada (ej. `5215512345678`) |
| `PAYROLL_UMA_DAILY` | opcional; la UMA cambia cada febrero (default `117.31`) |

## 4. Cambios de código pendientes antes del lanzamiento

- [x] **Proxies de confianza:** se configuran con `TRUSTED_PROXIES` (sección 3). Si falta, en producción no envía HSTS, los enlaces firmados salen con `http`, y el límite de peticiones y reCAPTCHA ven la IP del proxy.
- [x] **Seeders** (sección 1): sin cuentas de prueba en producción.
- [x] **Jobs largos:** `MoveCompanyToDedicatedDatabase` y `GenerateBadgeSheets` van por la conexión `redis-long` (`retry_after` 1900 s) para que Redis no los entregue dos veces. Necesitan su propio worker (sección 6.9).
- [ ] Opcional: el recuperar contraseña se salta reCAPTCHA cuando la petición trae la cabecera `X-Client: app`, que cualquiera puede enviar. Solo lo frena el límite de peticiones (5/min).
- [ ] Opcional: la recompensa de anuncios (días sin anuncios en el plan Free) no se verifica del lado del servidor (AdMob SSV). Riesgo bajo.

## 5. Cómo obtener cada credencial

Abajo dice dónde entrar, qué copiar y en qué variable va. Guarda todas en un gestor de contraseñas: varias se muestran **una sola vez**.

### 5.1 Stripe (cobros) → `STRIPE_KEY`, `STRIPE_SECRET`, `STRIPE_WEBHOOK_SECRET`
1. Entra a <https://dashboard.stripe.com> y termina la **activación de la cuenta**: datos fiscales (RFC), representante y cuenta bancaria (CLABE). Sin esto no hay claves live.
2. Apaga el interruptor **"Modo de prueba"** (arriba a la derecha). Todo lo siguiente debe hacerse en modo live.
3. **Desarrolladores → Claves de API**:
   - **Clave publicable** (`pk_live_…`) → `STRIPE_KEY`
   - **Clave secreta**, botón "Revelar" (`sk_live_…`) → `STRIPE_SECRET`. Se muestra una vez.
4. **Desarrolladores → Webhooks → Agregar destino (endpoint)**:
   - URL: `https://app.tudominio.com/stripe/webhook`
   - Eventos: `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`, `customer.updated`, `customer.deleted`, `invoice.paid`, `invoice.payment_failed`, `invoice.payment_action_required`, `payment_method.automatically_updated`
   - Al crearlo, en **Secreto de firma** → "Revelar" (`whsec_…`) → `STRIPE_WEBHOOK_SECRET`
5. Ya en el servidor, corre `php artisan plans:sync-stripe`. Crea los productos y precios en Stripe; no los crees a mano.

> Para un servidor de pruebas usa las claves `pk_test_` / `sk_test_` y un webhook creado en modo de prueba. Nunca mezcles claves de prueba y live.

### 5.2 reCAPTCHA v3 (anti-bots) → `RECAPTCHA_SITE_KEY`, `RECAPTCHA_SECRET_KEY`
1. Entra a <https://www.google.com/recaptcha/admin/create> con la cuenta de Google de la empresa.
2. **Etiqueta**: "AsistControl producción". **Tipo**: *Basado en puntuación (v3)*.
3. **Dominios**: `app.tudominio.com` y `jaly-system.com`, sin `https://`. Para desarrollo crea **otra** clave con `localhost`.
4. Enviar y copiar:
   - **Clave del sitio** → `RECAPTCHA_SITE_KEY`
   - **Clave secreta** → `RECAPTCHA_SECRET_KEY`
5. Si Google te manda a la consola de Google Cloud (reCAPTCHA Enterprise): el código usa la verificación clásica, así que necesitas la pareja sitio + secreta. En la clave creada, abre **Detalles de la clave → "Usar clave heredada" (legacy)** para ver la secreta.

> En producción, sin estas dos claves **nadie puede iniciar sesión ni registrarse**.

### 5.3 Google, botón "Continuar con Google" (opcional) → `GOOGLE_CLIENT_ID`
1. Entra a <https://console.cloud.google.com> y crea un proyecto (o usa el de Firebase).
2. **APIs y servicios → Pantalla de consentimiento de OAuth** (o *Google Auth Platform → Branding*):
   - Nombre de la app, correo de soporte, logo opcional y **dominio autorizado** `tudominio.com`.
   - Enlaces a la política de privacidad y los términos: `https://app.tudominio.com/legal/privacidad` y `/legal/terminos`.
   - En **Público (Audience)**, pulsa **Publicar app**. Si sigue en "Prueba", solo los usuarios de prueba pueden entrar.
3. **APIs y servicios → Credenciales → Crear credenciales → ID de cliente de OAuth**:
   - Tipo: **Aplicación web**
   - **Orígenes de JavaScript autorizados**: `https://app.tudominio.com` (y `http://localhost:4200` si la usarás en desarrollo)
   - **URIs de redirección**: ninguna
4. Copia el **ID de cliente** (`…apps.googleusercontent.com`) → `GOOGLE_CLIENT_ID`. El "secreto de cliente" **no** se usa.

### 5.4 Firebase, notificaciones push
**Backend** → `FIREBASE_CREDENTIALS`
1. Entra a <https://console.firebase.google.com> → el proyecto de la app (el de `mobile/android/app/google-services.json`).
2. ⚙ **Configuración del proyecto → Cloud Messaging**: verifica que **"API de Firebase Cloud Messaging (V1)"** esté *Habilitada*.
3. ⚙ **Configuración del proyecto → Cuentas de servicio → Generar nueva clave privada**. Se descarga un `.json`.
4. Súbelo al servidor como `/etc/asistcontrol/firebase.json` (paso 6.6) y pon esa ruta en `FIREBASE_CREDENTIALS`. **Nunca** lo subas al repo.

**App móvil**
- **Android:** en ⚙ **Configuración → Tus apps → app Android** (`mx.asistcontrol.asistcontrol`):
  - Agrega las huellas **SHA-1** de tu llave de subida y de la llave de firma de Google Play (paso 5.7).
  - Vuelve a descargar `google-services.json` a `mobile/android/app/`.
- **iOS:**
  - Agrega la app iOS y descarga `GoogleService-Info.plist` a `mobile/ios/Runner/`, o corre `flutterfire configure`.
  - En <https://developer.apple.com/account> → **Certificates, IDs & Profiles → Keys → +**, marca *Apple Push Notifications service (APNs)* y descarga el `.p8`. Anota el **Key ID** y tu **Team ID**.
  - En Firebase → **Cloud Messaging → Configuración de apps de Apple**, sube el `.p8` con esos dos IDs.

### 5.5 Correo (SMTP) → `MAIL_*`
El backend envía correo por **SMTP**: no hay paquetes de Resend, Postmark ni SES instalados. Sirve cualquier proveedor con SMTP: Amazon SES, Brevo, Mailgun, SendGrid o el relay de Google Workspace.
1. Crea la cuenta y **verifica tu dominio**. El proveedor te da registros DNS (TXT y CNAME) para **SPF** y **DKIM**; agrégalos en tu DNS.
2. Agrega también **DMARC**, un TXT en `_dmarc.tudominio.com`: `v=DMARC1; p=none; rua=mailto:dmarc@tudominio.com`.
3. Crea las **credenciales SMTP** y copia:
   ```dotenv
   MAIL_MAILER=smtp
   MAIL_HOST=smtp.proveedor.com
   MAIL_PORT=587            # 465 si el proveedor solo da SSL; entonces MAIL_SCHEME=smtps
   MAIL_SCHEME=null
   MAIL_USERNAME=usuario-smtp
   MAIL_PASSWORD=contraseña-smtp
   MAIL_FROM_ADDRESS="no-reply@tudominio.com"
   MAIL_FROM_NAME="AsistControl"
   SUPPORT_EMAIL=soporte@tudominio.com
   ```
4. Algunos proveedores (por ejemplo SES) empiezan en un "sandbox" que solo deja enviar a correos verificados. Pide salir de él antes del lanzamiento.

### 5.6 AdMob, anuncios del plan Free (app móvil)
1. Entra a <https://admob.google.com> → **Apps → Agregar app**. Plataforma Android; si aún no está en Play, "No".
2. Copia el **ID de la app** (`ca-app-pub-XXXX~YYYY`) a `mobile/android/app/src/main/AndroidManifest.xml`, en lugar del ID de prueba. Para iOS, crea otra app y ponlo en `Info.plist` como `GADApplicationIdentifier`.
3. **Bloques de anuncios → Agregar**: uno **Banner**, uno **Intersticial** y uno **Bonificado**. Cada uno da un ID `ca-app-pub-XXXX/NNNN` que se pasa al compilar (sección 11):
   `--dart-define=ADMOB_BANNER_ID=… --dart-define=ADMOB_INTERSTITIAL_ID=… --dart-define=ADMOB_REWARDED_ID=…`
4. **Apps → app-ads.txt**: copia la línea y publícala como `https://tudominio.com/app-ads.txt`, en el dominio del "sitio web del desarrollador" de la ficha de Play. Si es el del panel, guárdala en `frontend/public/app-ads.txt`.

### 5.7 Llave de firma de Android (Play Store)
1. En tu PC, una sola vez:
   ```bash
   keytool -genkey -v -keystore upload-keystore.jks -keyalg RSA -keysize 2048 -validity 10000 -alias upload
   ```
   Guarda el `.jks` y sus contraseñas en un lugar seguro. Si se pierden, no podrás publicar actualizaciones.
2. Crea `mobile/android/key.properties`, que ya está ignorado por git:
   ```properties
   storePassword=…
   keyPassword=…
   keyAlias=upload
   storeFile=C:/ruta/a/upload-keystore.jks
   ```
   **Pendiente de código:** `mobile/android/app/build.gradle.kts` todavía firma el release con la llave de debug. Hay que agregar un `signingConfigs.create("release")` que lea `key.properties`.
3. Para ver la **SHA-1**: `keytool -list -v -keystore upload-keystore.jks -alias upload`. Agrégala en Firebase (5.4).
4. Al subir la app, Play Console → **Configuración → Integridad de la app** muestra la SHA-1 de la **llave de firma de Google Play**. Agrégala también en Firebase.
5. Restringe la clave de API de Android: <https://console.cloud.google.com> → **Credenciales → Claves de API → "Android key (auto created by Firebase)" → Restricciones de aplicación: Apps de Android**, con el paquete `mx.asistcontrol.asistcontrol` y las dos SHA-1.

### 5.8 Lo que se genera en el propio servidor
| Variable | Cómo |
|---|---|
| `APP_KEY` | `php artisan key:generate` (paso 6.5) |
| `DB_PASSWORD` | la que pongas al crear el usuario de MySQL (6.3) |
| `REDIS_PASSWORD` | la que pongas en `redis.conf` (6.4) |
| `SUPERADMIN_EMAIL` / `SUPERADMIN_PASSWORD` | tú decides; bórralas del `.env` después del primer `PlatformSeeder` |
| `WHATSAPP_NUMBER` | tu número de ventas, solo dígitos (`52` + `1` + 10 dígitos) |

Genera contraseñas fuertes con `openssl rand -base64 32`.

---

## 6. Instalación en un VPS con Ubuntu Server 24.04 LTS

Supuestos: dominio del panel `app.tudominio.com` y del sitio del proveedor `jaly-system.com`, los dos con registros DNS **A** hacia la IP del VPS. Código en `/var/www/asistcontrol`. Usuario con `sudo` (no root) llamado aquí `deploy`. Cambia esos valores por los tuyos.

### 6.1 Paquetes del sistema
```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y nginx mysql-server redis-server supervisor git unzip curl ufw \
  certbot python3-certbot-nginx \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-zip php8.3-intl php8.3-bcmath php8.3-gd

# Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer

# Node 22 LTS (solo para compilar)
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs

# Firewall: solo SSH y web
sudo ufw allow OpenSSH
sudo ufw allow 'Nginx Full'
sudo ufw enable

# Comprobar
php -v && php -m | grep -E 'zip|intl|gd|mysql' && composer -V && node -v
```

### 6.2 Límites de PHP (subidas de hasta 5 MB)
```bash
sudo sed -i 's/^upload_max_filesize = .*/upload_max_filesize = 10M/; s/^post_max_size = .*/post_max_size = 12M/' /etc/php/8.3/fpm/php.ini
sudo systemctl restart php8.3-fpm
```

### 6.3 MySQL
```bash
sudo mysql_secure_installation          # contraseña de root, quitar usuarios anónimos y la base test
sudo mysql <<'SQL'
CREATE DATABASE asist_central CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'asist'@'localhost' IDENTIFIED BY 'CAMBIA_ESTA_CONTRASEÑA';
-- La app crea sola las bases de cada empresa (asist_pool_basic, asist_pool_plus, asist_tenant_N)
GRANT ALL PRIVILEGES ON `asist\_%`.* TO 'asist'@'localhost';
FLUSH PRIVILEGES;
SQL
```

### 6.4 Redis con contraseña
```bash
sudo sed -i 's/^# *requirepass .*/requirepass CAMBIA_ESTA_CONTRASEÑA/' /etc/redis/redis.conf
sudo systemctl restart redis-server
redis-cli -a 'CAMBIA_ESTA_CONTRASEÑA' ping       # debe responder PONG
```
Redis ya escucha solo en `127.0.0.1`; no abras su puerto en el firewall.

### 6.5 Código y backend
```bash
sudo mkdir -p /var/www/asistcontrol && sudo chown deploy:www-data /var/www/asistcontrol
sudo usermod -aG www-data deploy            # cierra y abre la sesión SSH después

# Repo privado: crea una deploy key y agrégala en GitHub → Settings → Deploy keys (solo lectura)
ssh-keygen -t ed25519 -C "deploy@asistcontrol" -f ~/.ssh/id_ed25519 -N ""
cat ~/.ssh/id_ed25519.pub
git clone git@github.com:<organizacion>/<repo>.git /var/www/asistcontrol

cd /var/www/asistcontrol/backend
composer install --no-dev --optimize-autoloader
cp .env.example .env
nano .env                                   # llenar según las secciones 3 y 5
php artisan key:generate

# Permisos: PHP-FPM y los workers corren como www-data
sudo chown -R deploy:www-data storage bootstrap/cache
sudo chmod -R ug+rwX storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod g+s {} +
chmod 640 .env && sudo chgrp www-data .env

php artisan migrate --force                              # base central
php artisan db:seed --class=PlatformSeeder --force       # planes, permisos y el Super Admin de SUPERADMIN_*
php artisan plans:sync-stripe                            # productos y precios en Stripe live
php artisan storage:link
npm ci && npm run build                                  # assets de Filament (Vite)
php artisan optimize && php artisan filament:optimize    # cachea config, rutas, vistas y eventos
```
Después de crear el Super Admin, borra `SUPERADMIN_EMAIL` y `SUPERADMIN_PASSWORD` del `.env` y corre `php artisan optimize` otra vez.

> **Importante:** con la config cacheada, Laravel **no relee el `.env`**. Cada vez que lo edites corre `php artisan optimize` y `php artisan queue:restart`.

### 6.6 Archivo de Firebase
```bash
sudo mkdir -p /etc/asistcontrol
# Desde tu PC: scp firebase.json deploy@IP_DEL_VPS:/tmp/
sudo mv /tmp/firebase.json /etc/asistcontrol/firebase.json
sudo chown root:www-data /etc/asistcontrol/firebase.json
sudo chmod 640 /etc/asistcontrol/firebase.json
# En .env: FIREBASE_CREDENTIALS=/etc/asistcontrol/firebase.json
```

### 6.7 Frontend y jaly-system
```bash
cd /var/www/asistcontrol/frontend
npm ci && npx ng build                      # → dist/frontend/browser

cd /var/www/asistcontrol/jaly-system
npm ci && npx ng build                      # → dist/jaly-system/browser (prerenderizado)
```

### 6.8 Nginx
`/etc/nginx/sites-available/asistcontrol`:
```nginx
# Panel + API en el mismo dominio (la cookie de sesión de Sanctum queda de primera parte)
server {
    listen 80;
    server_name app.tudominio.com;
    root /var/www/asistcontrol/frontend/dist/frontend/browser;
    index index.html;
    client_max_body_size 12M;
    server_tokens off;

    # Archivos estáticos de Laravel (Filament y Vite)
    location ^~ /build/ { root /var/www/asistcontrol/backend/public; expires 1y; access_log off; }
    location ~ ^/(css|js|fonts)/filament/ { root /var/www/asistcontrol/backend/public; expires 7d; access_log off; }

    # Rutas que atiende Laravel. Cambia <prefijo-panel> por el primer segmento de ->path()
    # en backend/app/Providers/Filament/SuperadminPanelProvider.php
    location ~ ^/(api|sanctum|stripe|correo|storage|up|livewire|filament|telescope|<prefijo-panel>)(/|$) {
        try_files /__laravel__ @laravel;
    }
    location @laravel {
        include fastcgi_params;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME /var/www/asistcontrol/backend/public/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param DOCUMENT_ROOT /var/www/asistcontrol/backend/public;
        fastcgi_read_timeout 120;
    }

    # Panel Angular (SPA): cualquier otra ruta devuelve index.html
    location = /index.html { add_header Cache-Control "no-cache"; }
    location / { try_files $uri $uri/ /index.html; }
}

# Sitio del proveedor (estático, prerenderizado)
server {
    listen 80;
    server_name jaly-system.com www.jaly-system.com;
    root /var/www/asistcontrol/jaly-system/dist/jaly-system/browser;
    index index.html;
    server_tokens off;
    location / { try_files $uri $uri/ $uri/index.html /index.html; }
}
```
```bash
sudo ln -s /etc/nginx/sites-available/asistcontrol /etc/nginx/sites-enabled/
sudo rm -f /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl reload nginx

# HTTPS (Let's Encrypt). Agrega los bloques 443 y la redirección; se renueva solo
sudo certbot --nginx -d app.tudominio.com -d jaly-system.com -d www.jaly-system.com
```
En `.env`: `APP_URL=https://app.tudominio.com`, `FRONTEND_URL=https://app.tudominio.com`, `SANCTUM_STATEFUL_DOMAINS=app.tudominio.com`, `CORS_ALLOWED_ORIGINS=https://app.tudominio.com,https://jaly-system.com,https://www.jaly-system.com`, `SESSION_SECURE_COOKIE=true` y `TRUSTED_PROXIES=127.0.0.1`. Esta última solo hace falta si pones Cloudflare u otro proxy delante; con Nginx directo no es necesaria.

### 6.9 Workers de colas (Supervisor)
`/etc/supervisor/conf.d/asistcontrol.conf`:
```ini
[program:asist-queue]
command=php /var/www/asistcontrol/backend/artisan queue:work redis --queue=deferred-punches,default --sleep=1 --tries=3 --max-time=3600
process_name=%(program_name)s_%(process_num)02d
numprocs=2
user=www-data
autostart=true
autorestart=true
stopwaitsecs=300
redirect_stderr=true
stdout_logfile=/var/www/asistcontrol/backend/storage/logs/queue.log

; Jobs largos: mover empresas a su base dedicada y PDF de credenciales
[program:asist-queue-long]
command=php /var/www/asistcontrol/backend/artisan queue:work redis-long --queue=tenant-moves,default --timeout=1800 --tries=1
numprocs=1
user=www-data
autostart=true
autorestart=true
stopwaitsecs=1900
redirect_stderr=true
stdout_logfile=/var/www/asistcontrol/backend/storage/logs/queue-long.log
```
```bash
sudo supervisorctl reread && sudo supervisorctl update
sudo supervisorctl status            # los 3 procesos en RUNNING
```

### 6.10 Cron (tareas programadas)
```bash
sudo crontab -u www-data -e
# agrega esta línea:
* * * * * cd /var/www/asistcontrol/backend && php artisan schedule:run >> /dev/null 2>&1
```
Ejecuta, entre otras: avisos de fin de prueba, cobros vencidos, fin de planes cancelados y sincronización de renovaciones con Stripe; limpieza de fotos, cuentas y tokens; archivado mensual de la bitácora; reportes programados cada 5 minutos; y el paso de Premium a base dedicada (sábados a las 02:00 de Ciudad de México). La lista está en `backend/routes/console.php`.

### 6.11 Logs
Pon `LOG_STACK=daily` y `LOG_DAILY_DAYS=14` en el `.env` para que `storage/logs/` no crezca sin límite. Para ver errores: `tail -f /var/www/asistcontrol/backend/storage/logs/laravel-$(date +%F).log`.

---

## 7. Actualizar el servidor (cada despliegue)

No despliegues el **sábado a las 02:00 (hora de Ciudad de México)**: a esa hora se mueven las empresas Premium.
```bash
cd /var/www/asistcontrol
git pull

cd backend
php artisan down
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan tenants:migrate                 # migra TODAS las bases de empresas
npm ci && npm run build
php artisan optimize && php artisan filament:optimize
php artisan queue:restart                   # Supervisor los vuelve a levantar con el código nuevo
sudo systemctl reload php8.3-fpm            # limpia OPcache
php artisan up

cd ../frontend && npm ci && npx ng build
cd ../jaly-system && npm ci && npx ng build
```

## 8. Comandos útiles en el servidor
| Para | Comando (desde `backend/`) |
|---|---|
| Ver el estado de los workers | `sudo supervisorctl status` |
| Reiniciar workers tras cambiar el `.env` | `php artisan optimize && php artisan queue:restart` |
| Ver jobs fallidos / reintentarlos | `php artisan queue:failed` / `php artisan queue:retry all` |
| Ver las tareas programadas | `php artisan schedule:list` |
| Probar push | `php artisan push:test correo@empresa.com` |
| Probar el correo | `php artisan tinker --execute="Mail::raw('Prueba', fn (\$m) => \$m->to('tu@correo.com')->subject('Prueba'));"` |
| Volver a sincronizar planes con Stripe | `php artisan plans:sync-stripe` |
| Modo mantenimiento | `php artisan down` / `php artisan up` |
| Salud | `curl -I https://app.tudominio.com/up` |

## 9. Frontend: contenido antes de publicar

- [ ] 🔴 **Datos legales pendientes** en `frontend/src/app/utils/legal.ts`. Siguen entre corchetes y se publican tal cual en Términos y Privacidad:
  - titular
  - correo de privacidad
  - correo de soporte
  - domicilio
  - jurisdicción

  `version` debe coincidir con `backend/config/legal.php`. Conviene que un abogado revise los textos legales.
- [ ] `provider` en `frontend/src/environments/environment.ts` debe coincidir con `PROVIDER_NAME`/`PROVIDER_URL`, y `session.idleMinutes` con `SESSION_LIFETIME`.
- [ ] Landing, sección App (`frontend/src/app/landing/app/`): cambia el texto "en revisión en Google Play" y el botón cuando la app esté publicada.
- [ ] FAQ (`frontend/src/app/landing/faq/`): confirma que lo que dice sobre anuncios en el plan Free y sobre el cobro al terminar la prueba coincida con la configuración real.
- [ ] SEO: faltan etiquetas Open Graph, `canonical`, `robots.txt` y `sitemap.xml`, y conviene `noindex` en `/panel`, `/login` y `/kiosko`. Sin SSR, para SEO real convendría prerenderizar `/` y `/legal/*`.
- [ ] Capturas del landing: viven en `frontend/public/landing/`. Para retomarlas, corre `DemoTodaySeeder` en local y toma 1600×856 en tema claro y oscuro.

## 10. jaly-system

- [ ] 🔴 `jaly-system/src/app/pages/home/home.html` tiene un teléfono falso (`+52 55 5555 0123`) y el texto "Datos de contacto de ejemplo." Cámbialos antes de publicar.
- [ ] La API de producción está fija en `jaly-system/src/app/contact.ts` (`https://asistcontrol.mx/api`). Confirma que sea el dominio real.
- [ ] Agrega su dominio a `CORS_ALLOWED_ORIGINS` (sección 3) y a la clave de reCAPTCHA.
- [ ] Todas sus rutas se prerenderizan: se puede servir `dist/jaly-system/browser` como sitio estático.
- [ ] Título genérico en `index.html`; faltan Open Graph y `robots.txt`.

## 11. App móvil (Flutter)

- [ ] 🔴 **URL de la API.** Por defecto apunta al emulador (`http://10.0.2.2:8010/api`, `mobile/lib/core/config.dart`), y el build de release exige https. Compila siempre con `--dart-define=API_URL=https://<dominio>/api`, o cambia el `defaultValue`.
- [ ] 🔴 **Firma de Android.** Hoy el release se firma con la llave de debug (`android/app/build.gradle.kts`), y Play Store lo rechaza. Pasos:
  1. Crear la llave: `keytool -genkey -v -keystore upload-keystore.jks -keyalg RSA -keysize 2048 -validity 10000 -alias upload`.
  2. Crear `android/key.properties` y el `signingConfig` de release. Ambos ya están ignorados por git.
  3. Guardar la llave en un lugar seguro: si se pierde, no se puede actualizar la app.
- [ ] 🔴 **AdMob.** Todos los IDs son de **prueba** de Google (`ca-app-pub-3940256099942544…`):
  - App ID en `android/app/src/main/AndroidManifest.xml`.
  - Bloques banner, intersticial y recompensado: se pasan con `--dart-define=ADMOB_BANNER_ID=… ADMOB_INTERSTITIAL_ID=… ADMOB_REWARDED_ID=…`.
  - Publica un `app-ads.txt` en el dominio del desarrollador.
- [ ] 🔴 **iOS:**
  - Falta `GADApplicationIdentifier` en `ios/Runner/Info.plist`: **la app se cierra al iniciar AdMob**.
  - Falta `NSPhotoLibraryUsageDescription`: el perfil usa la galería y Apple rechaza la app.
  - Falta `GoogleService-Info.plist`: corre `flutterfire configure`.
  - Activa Push Notifications y Background Modes, sube la llave APNs a Firebase y configura el `DEVELOPMENT_TEAM`.
- [ ] Restringe la API key de `android/app/google-services.json` en Google Cloud por paquete y huella SHA-1.
- [ ] Publica la URL de la **política de privacidad** en las fichas de las tiendas (obligatoria: ubicación, cámara, biometría y anuncios) y llena las declaraciones de permisos, seguridad de datos y anuncios.
- [ ] Sube `version` en `pubspec.yaml` (`1.0.0+N`) en cada envío.

```bash
cd mobile
flutter test
flutter build appbundle --release \
  --dart-define=API_URL=https://<dominio>/api \
  --dart-define=ADMOB_BANNER_ID=… --dart-define=ADMOB_INTERSTITIAL_ID=… --dart-define=ADMOB_REWARDED_ID=…
# iOS (en Mac): flutter build ipa --release con los mismos --dart-define
```

## 12. Respaldos

El código no incluye respaldos automáticos. Programa respaldos externos (diarios, guardados fuera del servidor) de:
- La base central y **todas** las bases `asist_*`, por ejemplo con `mysqldump --databases` y las bases listadas por prefijo.
- `backend/storage/app/`: fotos de checada y de empleados, adjuntos, logos, bitácora archivada y exportaciones.

Ejemplo en el VPS: guárdalo como `/usr/local/bin/asist-backup.sh` y dale `chmod +x`. Corre como root, que entra a MySQL por socket:
```bash
#!/bin/bash
set -euo pipefail
DEST=/var/backups/asistcontrol/$(date +%F)
mkdir -p "$DEST"
DBS=$(mysql -N -e "SHOW DATABASES LIKE 'asist\\_%'")
mysqldump --single-transaction --routines --databases $DBS | gzip > "$DEST/mysql.sql.gz"
tar czf "$DEST/storage.tgz" -C /var/www/asistcontrol/backend storage/app
cp /var/www/asistcontrol/backend/.env "$DEST/env" && chmod 600 "$DEST/env"
find /var/backups/asistcontrol -mindepth 1 -maxdepth 1 -type d -mtime +14 -exec rm -rf {} +
```
Prográmalo con `sudo crontab -e`: `30 3 * * * /usr/local/bin/asist-backup.sh`. Copia `/var/backups/asistcontrol` **fuera del VPS** (por ejemplo con `rclone` a S3, Backblaze o Google Drive): un respaldo que vive en el mismo servidor se pierde con él.
- El `.env` de producción y el JSON de Firebase, en un gestor de secretos.

Prueba restaurar al menos una vez antes del lanzamiento.

## 13. Verificación final

- [ ] `https://<dominio>/up` responde 200.
- [ ] Registro de una empresa nueva: llega el correo, se crea su base y el captcha funciona.
- [ ] Inicio de sesión en el panel, en la app móvil y en el kiosko.
- [ ] Checada desde la app (geocerca, foto) y su push.
- [ ] Pago real de un plan con tarjeta, el webhook lo registra y llega el correo de pago recibido.
- [ ] Formulario de contacto de la landing y de jaly-system.
- [ ] Un reporte programado llega por correo, lo que confirma que el worker y el cron funcionan.
- [ ] `/telescope` no abre sin un Super Admin, y no se puede entrar con `superadmin@asistcontrol.test` ni con `owner@demo.test`.
- [ ] Imprimir credenciales desde el panel genera el PDF, lo que confirma que el worker de `redis-long` funciona.
