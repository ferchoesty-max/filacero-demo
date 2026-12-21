# FilaCero

Sistema web de gestión de turnos para ventanillas y módulos de atención escolar (edición portafolio de la práctica final de Aplicaciones de Internet, UG DICIS).

## Qué resuelve

En ventanillas de atención o asesorías, la gente suele amontonarse porque no sabe a quién le toca ni cuántas personas faltan. **FilaCero** ordena la fila en cuatro vistas principales:

1. **Kiosco y ticket** (`index.php`, `ticket.php`): el visitante elige un servicio activo, recibe un folio consecutivo por día y servicio (`ASE-001`, `CON-001`, etc.), consulta cuántas personas hay antes y ve a qué ventanilla pasar cuando lo llaman.
2. **Panel del operador** (`panel.php`): cola de turnos pendientes en orden de llegada, filtro por servicio y máquina de estados (`pendiente` -> `llamado` -> `en_atencion` -> `atendido` o `cancelado`) con motivo de cancelación y bitácora en `atenciones`.
3. **Pantalla pública de sala** (`pantalla.php`): turno actual, turnos en ventanilla y espera por servicio. Usa sondeo HTTP cada 3 s contra `pantalla-estado.php` (JSON estructurado renderizado con `createElement` y `textContent`, sin `innerHTML`).
4. **Catálogo de servicios y métricas** (`servicios.php`, `metricas.php`): consulta y gestión de servicios y tablero diario (emitidos, en espera, atendidos, cancelados, tiempos promedio y motivos de cancelación).

## Arquitectura y stack

- **Backend:** PHP 8.3+ (probado en PHP 8.5) con PDO PostgreSQL (`pdo_pgsql`).
- **Base de datos:** PostgreSQL (Neon en la nube en Vercel, `postgres:17-alpine` en local y CI). Migraciones SQL versionadas en `database/migrations/` con runner idempotente en `scripts/migrate.php`.
- **Sesiones:** almacenadas en PostgreSQL (`php_sessions`) con `PgSessionHandler` (`SessionHandlerInterface`), compatible con ejecución serverless.
- **Hosting:** Vercel (`vercel-php@0.9.0`, región `iad1`) con controlador frontal en `api/index.php` y allowlist explícita de rutas. `/health` valida la conexión a base de datos sin exponer datos internos.
- **Pruebas y CI:** PHPUnit 11, PHPStan nivel 5, `php -l` y `tests/smoke.php` en GitHub Actions contra PostgreSQL 17.

*(Nota: el diseño todavía carga Tailwind 4 y Plus Jakarta Sans por CDN; la compilación local de estilos y las mejoras visuales quedan para la siguiente fase.)*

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
| `FILACERO_ADMIN_USER` | Usuario opcional para crear el administrador real desde `scripts/seed.php` |
| `FILACERO_ADMIN_PASSWORD` | Contraseña opcional del administrador real (mínimo 12 caracteres) |

Para hosts `*.neon.tech`, `src/db.php` agrega `options=endpoint=<id>` al DSN cuando `libpq` no envía SNI automáticamente.

## Acceso demo sin contraseñas

En `login.php` hay dos botones de un clic (**Probar como operador** y **Probar como admin**) que pasan por `POST /demo-login.php` con CSRF y rate limit en PostgreSQL. Las cuentas demo se crean con marca `es_demo = true` y contraseña aleatoria generada en tiempo de ejecución que nadie conoce. El administrador demo puede revisar el panel, el catálogo y las métricas, pero el servidor bloquea con `403` cualquier cambio en servicios o configuración.

## Seguridad aplicada

- **SQL parametrizado:** todas las consultas dinámicas usan `PDO::prepare()` con `ATTR_EMULATE_PREPARES => false`.
- **Concurrencia atómica:** emisión de folios con `pg_advisory_xact_lock`, `llamar_siguiente()` bloquea la fila del operador y usa `SELECT ... FOR UPDATE SKIP LOCKED`, y `cambiar_estado()` corre dentro de transacción con `FOR UPDATE`.
- **Bloqueo de login persistente:** intentos fallidos guardados en `login_attempts` por usuario e IP (5 fallos bloquean 60 s incluso si se borran cookies), además de `password_verify()` contra un hash falso cuando el usuario no existe.
- **Rate limit en kiosco y demo:** contador persistente en `rate_limits` (5 turnos/min por sesión e IP en kiosco; 10 intentos/min por IP en acceso demo).
- **Sesiones y cabeceras:** `session.use_strict_mode=1`, `session.use_only_cookies=1`, cookie `HttpOnly`, `SameSite=Lax`, `Secure` detectando `X-Forwarded-Proto`, caducidad por inactividad (30 min), CSP, `X-Frame-Options: DENY`, `X-Content-Type-Options: nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS bajo HTTPS y `expose_php=0`.
- **CSRF y errores:** `csrf_field()` / `ensure_post_csrf()` en todos los `POST` y registro de errores inesperados con `error_log()`.
- **XSS:** escape con `e()` en vistas PHP y construcción de DOM en `pantalla.js` con `createElement` y `textContent`.

## Estructura del proyecto

```text
filacero-demo/
├── api/index.php                  # Controlador frontal para Vercel con allowlist
├── database/migrations/           # Migraciones SQL versionadas para PostgreSQL
├── scripts/
│   ├── migrate.php                # Runner idempotente de migraciones
│   └── seed.php                   # Servicios iniciales, turnos de muestra y admin por env
├── src/                           # Lógica de negocio, PDO, sesiones en BD y vistas
├── public/                        # Kiosco, ticket, pantalla, panel, admin, demo-login y health
├── tests/                         # PHPUnit (BD, seguridad, concurrencia, HTTP) y smoke.php
├── .github/workflows/ci.yml       # Lint, PHPStan, migraciones, PHPUnit y smoke en Postgres
├── Dockerfile / compose.yaml      # Entorno local con PHP 8.5 y PostgreSQL 17
└── vercel.json                    # Configuración Vercel (iad1, vercel-php@0.9.0)
```

## Créditos

Este repositorio parte del proyecto escolar original de equipo en **Aplicaciones de Internet (UG Campus Salamanca, DICIS)**: [`ferchoesty-max/filacero`](https://github.com/ferchoesty-max/filacero), conservando el historial de commits y la autoría de sus integrantes (`@Jose-UG`, `@ferchoesty-max`, `@EP59`, `@AnnMonLO`, `@DYeho` y `@AnaMonLOp`). La edición portafolio añade la migración a PostgreSQL (Neon), sesiones en BD, endurecimiento de seguridad, acceso demo sin contraseñas, suite PHPUnit, análisis estático con PHPStan y CI en GitHub Actions.
