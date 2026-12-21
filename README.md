# FilaCero

Sistema web de gestión de turnos para ventanillas y módulos de atención escolar (edición portafolio de la práctica final de Aplicaciones de Internet, UG DICIS).

**Demo en producción:** [`https://filacero-demo.vercel.app`](https://filacero-demo.vercel.app) (`GET /health`: [`/health`](https://filacero-demo.vercel.app/health))

## Qué resuelve

En ventanillas de atención o asesorías, la gente suele amontonarse porque no sabe a quién le toca ni cuántas personas faltan. **FilaCero** ordena la fila en cuatro vistas principales:

1. **Kiosco y ticket con QR** (`index.php`, `ticket.php`): el visitante elige un servicio activo, ve cuántas personas hay en fila y recibe un folio consecutivo por día y servicio (`ASE-001`, `CON-001`, etc.). Cada ticket genera un código QR en SVG desde el servidor que apunta a una URL privada con token aleatorio de 24 caracteres hexadecimales (`?t=...`) para no exponer folios ajenos por ID secuencial.
2. **Panel del operador** (`panel.php`): cola de turnos pendientes en orden de llegada, filtro por servicio y máquina de estados (`pendiente` -> `llamado` -> `en_atencion` -> `atendido` o `cancelado`) con motivo de cancelación y bitácora en `atenciones`.
3. **Pantalla pública de sala** (`pantalla.php`): tablero oscuro con el turno actual, turnos llamados en otras ventanillas y espera por servicio. Usa sondeo HTTP cada 3 s contra `pantalla-estado.php` (JSON estructurado renderizado con `createElement`, `createElementNS` y `textContent`, sin `innerHTML`).
4. **Catálogo de servicios y métricas** (`servicios.php`, `metricas.php`, `metricas-csv.php`): gestión de servicios y reporte diario con KPIs, dos gráficas en SVG propio (`turnos por hora` y `espera promedio por servicio`) acompañadas de tablas desplegables accesibles, motivos de cancelación y exportación a CSV protegida contra inyección de fórmulas.

## Capturas

Capturas tomadas en `1440x900` (escritorio) y `375x812` (móvil) contra producción (`https://filacero-demo.vercel.app`), con jornada demo generada automáticamente.

| Vista | Escritorio (1440x900) | Móvil (375x812) |
|---|---|---|
| Kiosco | ![Kiosco escritorio](docs/capturas/kiosco-desktop.png) | ![Kiosco móvil](docs/capturas/kiosco-mobile.png) |
| Ticket con QR | ![Ticket escritorio](docs/capturas/ticket-desktop.png) | ![Ticket móvil](docs/capturas/ticket-mobile.png) |
| Acceso y demo | ![Login escritorio](docs/capturas/login-desktop.png) | ![Login móvil](docs/capturas/login-mobile.png) |
| Panel de operador | ![Panel escritorio](docs/capturas/panel-desktop.png) | ![Panel móvil](docs/capturas/panel-mobile.png) |
| Pantalla de sala | ![Pantalla escritorio](docs/capturas/pantalla-desktop.png) | ![Pantalla móvil](docs/capturas/pantalla-mobile.png) |
| Métricas y gráficas SVG | ![Métricas escritorio](docs/capturas/metricas-desktop.png) | ![Métricas móvil](docs/capturas/metricas-mobile.png) |
| Servicios (admin demo) | ![Servicios escritorio](docs/capturas/servicios-desktop.png) | ![Servicios móvil](docs/capturas/servicios-mobile.png) |

## Arquitectura y stack

- **Backend:** PHP 8.3+ (probado en PHP 8.5) con PDO PostgreSQL (`pdo_pgsql`) y `chillerlan/php-qrcode` para generar códigos QR en SVG sin servicios externos.
- **Frontend:** Tailwind CSS 4 compilado a `public/assets/css/app.css` con `source(none)` y `@source` explícitos para builds deterministas (el job `css-freshness` en CI verifica que el archivo esté al día), fuentes **Plus Jakarta Sans** (`400` a `800`) alojadas localmente en formato `woff2` bajo licencia OFL, favicon SVG inline y cero dependencias de CDN.
- **Base de datos:** PostgreSQL (Neon en Vercel, `postgres:17-alpine` en local y CI). Migraciones SQL versionadas en `database/migrations/` con runner idempotente en `scripts/migrate.php` y ejecución automática al arrancar cada instancia (transacción con `pg_advisory_xact_lock` y caché en memoria).
- **Sesiones:** almacenadas en PostgreSQL (`php_sessions`) con `PgSessionHandler` (`SessionHandlerInterface`), compatible con ejecución serverless.
- **Hosting y datos demo:** Vercel (`vercel-php@0.9.0`, región `iad1`) con controlador frontal en `api/index.php` y allowlist explícita de rutas. `/health` valida la conexión a base de datos sin exponer datos internos. Un cron diario en `vercel.json` (`0 15 * * *` UTC, 09:00 `America/Mexico_City`) llama a `/cron-demo` con `CRON_SECRET` para reiniciar y generar una jornada realista del día; si el día aún no tiene turnos al abrir kiosco o métricas, se genera una sola vez con el mismo candado.
- **Pruebas y CI:** PHPUnit 11 (36 pruebas, 451 aserciones), PHPStan nivel 5, `php -l`, `tests/smoke.php` y verificación de CSS compilado en GitHub Actions contra PostgreSQL 17.

## Cómo correrlo en local con Docker

No necesitas instalar PHP ni Composer en tu equipo.

1. Copia el archivo de variables de ejemplo:
   ```bash
   cp .env.example .env
   ```
2. Levanta PostgreSQL y la aplicación:
   ```bash
   docker compose up --build
   ```
   El contenedor aplica las migraciones, siembra los servicios iniciales y abre la app en `http://127.0.0.1:8080`.
3. Para cargar turnos de muestra y cuentas demo (sin contraseña conocida):
   ```bash
   docker compose exec app php scripts/seed.php --demo-data
   ```
4. Para crear una cuenta administrativa real, define `FILACERO_ADMIN_USER` y `FILACERO_ADMIN_PASSWORD` (mínimo 12 caracteres) en tu entorno antes de ejecutar `php scripts/seed.php`.

### Comandos útiles

```bash
# Recompilar CSS con Tailwind 4 (requiere Node local)
npm ci
npm run build:css

# Correr migraciones
docker compose exec app php scripts/migrate.php

# Correr pruebas PHPUnit (contra un Postgres de pruebas)
docker compose exec app vendor/bin/phpunit --testdox

# Correr análisis estático y sintaxis
docker compose exec app composer lint
docker compose exec app composer analyse
```

## Variables de entorno

| Variable | Uso |
|---|---|
| `DATABASE_URL` | Cadena de conexión PostgreSQL con pooler y SSL para la aplicación |
| `DATABASE_URL_UNPOOLED` | Conexión directa opcional para correr `scripts/migrate.php` |
| `APP_TZ` | Zona horaria (por defecto `America/Mexico_City`) |
| `CRON_SECRET` | Secreto Bearer (mínimo 16 caracteres) para proteger `/cron-demo` en Vercel Cron |
| `FILACERO_ADMIN_USER` | Usuario opcional para crear el administrador real desde `scripts/seed.php` |
| `FILACERO_ADMIN_PASSWORD` | Contraseña opcional del administrador real (mínimo 12 caracteres) |

Para hosts `*.neon.tech`, `src/db.php` agrega `options=endpoint=<id>` al DSN cuando `libpq` no envía SNI automáticamente.

## Acceso demo sin contraseñas

En `login.php` hay dos botones de un clic (**Probar como operador** y **Probar como admin**) que pasan por `POST /demo-login.php` con CSRF y rate limit en PostgreSQL. Las cuentas demo se crean con marca `es_demo = true` y contraseña aleatoria generada en tiempo de ejecución que nadie conoce. El administrador demo puede revisar el panel, el catálogo, las métricas y descargar el CSV diario, pero el servidor bloquea con `403` cualquier cambio en servicios o configuración.

## Seguridad aplicada

- **CSP estricta sin CDN ni inline:**
  `default-src 'self'; script-src 'self'; style-src 'self'; font-src 'self'; img-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'`
- **SQL parametrizado:** todas las consultas dinámicas usan `PDO::prepare()` con `ATTR_EMULATE_PREPARES => false`.
- **Concurrencia atómica:** emisión de folios con `pg_advisory_xact_lock`, `llamar_siguiente()` bloquea la fila del operador y usa `SELECT ... FOR UPDATE SKIP LOCKED`, y `cambiar_estado()` corre dentro de transacción con `FOR UPDATE`.
- **Tokens no adivinables y CSV seguro:** `ticket.php` rechaza IDs secuenciales y solo acepta `tracking_token` aleatorio; `metricas-csv.php` neutraliza celdas que empiezan con `=`, `+`, `-`, `@`, tabulador o retorno de carro para evitar inyección de fórmulas en hojas de cálculo.
- **Bloqueo de login persistente:** intentos fallidos guardados en `login_attempts` por usuario e IP (5 fallos bloquean 60 s incluso si se borran cookies), además de `password_verify()` contra un hash falso cuando el usuario no existe.
- **Rate limit en kiosco y demo:** contador persistente en `rate_limits` (5 turnos/min por sesión e IP en kiosco; 10 intentos/min por IP en acceso demo).
- **Sesiones y cabeceras:** `session.use_strict_mode=1`, `session.use_only_cookies=1`, cookie `HttpOnly`, `SameSite=Lax`, `Secure` detectando `X-Forwarded-Proto`, caducidad por inactividad (30 min), `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS bajo HTTPS y `expose_php=0`.
- **CSRF y errores:** `csrf_field()` / `ensure_post_csrf()` en todos los `POST` y registro de errores inesperados con `error_log()`.
- **XSS:** escape con `e()` en vistas PHP y construcción de DOM en `pantalla.js` con `createElement`, `createElementNS` y `textContent`.

## Estructura del proyecto

```text
filacero-demo/
├── api/index.php                  # Controlador frontal para Vercel con allowlist
├── database/migrations/           # Migraciones SQL versionadas para PostgreSQL
├── docs/capturas/                 # Capturas 1440x900 y 375x812 de las vistas principales
├── scripts/
│   ├── migrate.php                # Runner idempotente de migraciones
│   └── seed.php                   # Servicios iniciales, turnos de muestra y admin por env
├── src/
│   ├── assets/app.css             # Entrada Tailwind 4 (@theme y fuentes locales)
│   ├── views/                     # Plantillas compartidas y parciales PHP
│   └── *.php                      # Lógica de negocio, PDO, sesiones en BD, QR y métricas
├── public/
│   ├── assets/css/app.css         # CSS compilado y minificado (validado en CI)
│   ├── assets/fonts/              # Plus Jakarta Sans woff2 + licencia OFL
│   ├── assets/js/                 # JS ligero sin frameworks ni innerHTML
│   └── *.php                      # Kiosco, ticket, pantalla, panel, admin, CSV y health
├── tests/                         # PHPUnit (BD, seguridad, extras, HTTP) y smoke.php
├── .github/workflows/ci.yml       # Lint, PHPStan, migraciones, PHPUnit, smoke y css-freshness
├── Dockerfile / compose.yaml      # Entorno local con PHP 8.5 y PostgreSQL 17
└── vercel.json                    # Configuración Vercel (iad1, vercel-php@0.9.0)
```

## Créditos

Este repositorio parte del proyecto escolar original de equipo en **Aplicaciones de Internet (UG Campus Salamanca, DICIS)**: [`ferchoesty-max/filacero`](https://github.com/ferchoesty-max/filacero), conservando el historial de commits y la autoría de sus integrantes (`@Jose-UG`, `@ferchoesty-max`, `@EP59`, `@AnnMonLO`, `@DYeho` y `@AnaMonLOp`). La edición portafolio añade la migración a PostgreSQL (Neon), sesiones en BD, endurecimiento de seguridad, acceso demo sin contraseñas, Tailwind 4 compilado con fuentes locales y CSP estricta, QR de seguimiento, gráficas SVG, exportación CSV, suite PHPUnit, PHPStan y CI en GitHub Actions.
