# Entrega — Revisión 3 / Versión 1.0.0 (3 de diciembre de 2026)

**Proyecto:** FilaCero (08 — Sistema de turnos para atención en pequeños servicios)  
**Repositorio:** https://github.com/ferchoesty-max/filacero  
**Equipo:** Daniel Tolentino (`@ferchoesty-max`), Carmen Pérez (`@Jose-UG`), Emilio Puente (`@EP59`), Ana Monroy (`@AnaMonLOp`), David Moreno (`@DYeho`)  
**Ramas y versión:** `develop` (integración) -> `release/1.0.0` -> `master` (etiqueta `v1.0.0`) -> retorno a `develop`

---

## 1. Objetivo de esta entrega

Entregar el producto completo **FilaCero v1.0.0** con todas las funciones del MVP operando con datos reales en SQLite, pantalla pública sincronizada, métricas diarias, controles de seguridad y permisos verificados, estados vacíos y mensajes de validación, registro de incidencias, documentación final reproducible desde un clon limpio y flujo de liberación `release/1.0.0 -> master -> v1.0.0`.

## 2. Funcionalidades implementadas (HU-01 a HU-15)

| Historia / Issue | Qué hace | Responsable | Rama | PR | Estado |
|---|---|---|---|---|---|
| [HU-01 (#1)](https://github.com/ferchoesty-max/filacero/issues/1) | Estructura base, `schema.sql`, conexión PDO, helpers CSRF/HTML/flash y vistas responsivas | Daniel Tolentino | `feature/hu01-base` | [PR #16](https://github.com/ferchoesty-max/filacero/pull/16) | Cerrada e integrada |
| [HU-02 (#2)](https://github.com/ferchoesty-max/filacero/issues/2) | Registro con `password_hash`, login/logout por POST con CSRF, `require_login()` y usuarios demo | Carmen Pérez | `feature/hu02-login` | [PR #17](https://github.com/ferchoesty-max/filacero/pull/17) | Cerrada e integrada |
| [HU-03 (#3)](https://github.com/ferchoesty-max/filacero/issues/3) | Emisión de folios `PREFIJO-NNN`, kiosco (`index.php`) y ticket (`ticket.php`) | Emilio Puente | `feature/hu03-kiosco-folios` | [PR #18](https://github.com/ferchoesty-max/filacero/pull/18) | Cerrada e integrada |
| [HU-04 (#4)](https://github.com/ferchoesty-max/filacero/issues/4) | Cola de pendientes (`cola_pendiente()`), panel del operador, `--demo` y diagrama de estados | Ana Monroy | `feature/hu04-panel-cola` | [PR #19](https://github.com/ferchoesty-max/filacero/pull/19) | Cerrada e integrada |
| [HU-05 (#5)](https://github.com/ferchoesty-max/filacero/issues/5) | Pantalla pública de sala (`pantalla.php`), turnos en ventanilla y conteos de espera | David Moreno | `feature/HU-005` | [PR #20](https://github.com/ferchoesty-max/filacero/pull/20) | Cerrada e integrada |
| [HU-06 (#6)](https://github.com/ferchoesty-max/filacero/issues/6) | Catálogo de servicios (alta, edición, activar/desactivar) y `require_admin()` (`403`) | Carmen Pérez | `feature/hu06-servicios` | [PR #22](https://github.com/ferchoesty-max/filacero/pull/22) | Cerrada e integrada |
| [HU-07 (#7)](https://github.com/ferchoesty-max/filacero/issues/7) | Candado `BEGIN IMMEDIATE` (`with_write_lock()`), validación de servicio activo y parámetro `$momento` | Emilio Puente | `feature/hu07-folio-seguro` | [PR #23](https://github.com/ferchoesty-max/filacero/pull/23) | Cerrada e integrada |
| [HU-08 (#8)](https://github.com/ferchoesty-max/filacero/issues/8) | Máquina de estados (`TRANSICIONES`), bitácora `atenciones`, `llamar_siguiente()` y `cambiar_estado()` | Ana Monroy | `feature/hu08-estados` | [PR #24](https://github.com/ferchoesty-max/filacero/pull/24) | Cerrada e integrada |
| [HU-09 (#9)](https://github.com/ferchoesty-max/filacero/issues/9) | Endpoint JSON `pantalla-estado.php`, sondeo cada 3 s, aviso de reconexión y campana Web Audio | David Moreno | `feature/HU-009` | [PR #25](https://github.com/ferchoesty-max/filacero/pull/25) | Cerrada e integrada |
| [HU-10 (#10)](https://github.com/ferchoesty-max/filacero/issues/10) | Suite automática `tests/smoke.php` con base SQLite temporal (`FILACERO_DB_PATH`) y matriz en `docs/pruebas.md` | Daniel Tolentino | `feature/hu10-pruebas` | [PR #26](https://github.com/ferchoesty-max/filacero/pull/26) | Cerrada e integrada |
| [HU-11 (#11)](https://github.com/ferchoesty-max/filacero/issues/11) | Bloqueo de login por 60 s tras 5 fallos, validación de dueño del turno, auditoría de seguridad e incidencias | Carmen Pérez | `feature/hu11-permisos` | [PR #28](https://github.com/ferchoesty-max/filacero/pull/28) | Cerrada e integrada |
| [HU-12 (#12)](https://github.com/ferchoesty-max/filacero/issues/12) | Personas antes en la fila (`personas_antes()`), ventanilla en ticket, confirmación en kiosco y fix `INC-05` | Emilio Puente | `feature/hu12-posicion` | [PR #29](https://github.com/ferchoesty-max/filacero/pull/29) | Cerrada e integrada |
| [HU-13 (#13)](https://github.com/ferchoesty-max/filacero/issues/13) | Cancelación con motivo (hasta 120 caracteres), filtro por servicio al llamar y aviso de cola vacía | Ana Monroy | `feature/hu13-cancelar-filtro` | [PR #27](https://github.com/ferchoesty-max/filacero/pull/27) | Cerrada e integrada |
| [HU-14 (#14)](https://github.com/ferchoesty-max/filacero/issues/14) | Métricas del día (`src/metricas.php`, `public/metricas.php`), promedios con `julianday()`, fecha inválida y cancelaciones | David Moreno | `feature/HU-014` | [PR #30](https://github.com/ferchoesty-max/filacero/pull/30) | Cerrada e integrada |
| [HU-15 (#15)](https://github.com/ferchoesty-max/filacero/issues/15) | Versión `1.0.0`, cierre `INC-09`/`INC-11`, `README.md` final, `docs/pruebas.md` (16+8), `docs/incidencias.md` y release | Daniel Tolentino | `release/1.0.0` | PR `release/1.0.0 -> master` | En liberación `v1.0.0` |

## 3. Instrucciones para ejecutar (desde cero)

1. Verificar PHP 8.1+ con `pdo_sqlite` (`php -v` y `php -m`).
2. Clonar el repositorio y entrar a la carpeta:
   ```bash
   git clone https://github.com/ferchoesty-max/filacero.git
   cd filacero
   ```
3. No requiere variables de entorno, `.env` ni secretos.
4. Crear la base SQLite con servicios, usuarios demo y 6 turnos iniciales:
   ```bash
   php scripts/init-db.php --demo
   ```
5. Levantar el servidor local:
   ```bash
   php -S 127.0.0.1:8000 -t public
   ```
6. Abrir `http://127.0.0.1:8000` (en la edición actual se entra desde los botones demo de un clic en `login.php`, sin contraseñas en el repositorio).
7. Ejecutar las pruebas automáticas sin alterar la base demo:
   ```bash
   php tests/smoke.php
   ```

## 4. Modelo de datos y evolución hasta v1.0.0

El esquema final en [`database/schema.sql`](../../database/schema.sql) mantiene 4 tablas relacionales con llaves foráneas activas (`PRAGMA foreign_keys = ON`):
- `servicios`: catálogo con `prefijo` único de 2 a 4 letras (`CHECK`), `nombre`, `descripcion` y bandera `activo`.
- `operadores`: usuarios con `password_hash`, `rol` (`operador` / `admin`) y `ventanilla`.
- `turnos`: `UNIQUE(servicio_id, fecha, consecutivo)`, `UNIQUE(fecha, folio)` y `CHECK` de estados (`pendiente`, `llamado`, `en_atencion`, `atendido`, `cancelado`), además de `motivo_cancelacion` y marcas de tiempo (`creado_en`, `llamado_en`, `atencion_en`, `cerrado_en`) usadas para las métricas con `julianday()`.
- `atenciones`: bitácora inmutable de cada cambio de estado (`estado_anterior`, `estado_nuevo`, `nota`, `creado_en`).

La emisión de folios se protege con doble barrera: bloqueo transaccional `BEGIN IMMEDIATE` (`with_write_lock()`) + salto automático si otro servicio reutilizó el prefijo en el mismo día (`INC-05`), respaldado por las restricciones `UNIQUE` de SQLite.

## 5. Evidencia de pruebas

### 5.1 Suite automática (`php tests/smoke.php`)
- **Resultado:** `16/16 pruebas OK (base temporal limpia)` · código de salida `0`.
- Cubre `T-01` a `T-16` (emisión consecutiva de 30 folios, reinicio diario, duplicados rechazados, servicio inactivo/inexistente, orden FIFO, máquina de estados y bitácora, no retroceso desde `atendido`, cola vacía, turno inexistente, bloqueo por dueño/rol, bloqueo de login tras 5 fallos, validación de servicios y cálculo de métricas).

### 5.2 Pruebas manuales (`docs/pruebas.md` — 8 casos, 5 negativos)

| ID | Acción | Resultado esperado | Resultado obtenido | Evidencia | Estado |
|---|---|---|---|---|---|
| `M-01` | Pedir turno en kiosco y recargar `ticket.php` | Mismo folio persistente | `ASE-003` se mantuvo al recargar | [`ticket-escritorio.png`](../bocetos/ticket-escritorio.png) | Aprobada |
| `M-02` | Admin crea servicio `TIT` en `servicios.php` | Aparece en kiosco | `TIT` visible en `/index.php` | [`prueba-m02-kiosco-tit.png`](../bocetos/prueba-m02-kiosco-tit.png) | Aprobada |
| `M-03` | Llamar -> iniciar -> atendido desde panel | Pantalla pública cambia sola | Reflejó `ASE-001` en `Ventanilla 1` y luego `Sin llamados por ahora` | [`prueba-m03-pantalla-vivo.png`](../bocetos/prueba-m03-pantalla-vivo.png) | Aprobada |
| `M-04` (Negativa) | Salto no permitido (`llamado` -> `atendido`) | Error sin cambiar estado | Mensaje de transición no permitida | HTTP + `/pantalla-estado.php` | Aprobada |
| `M-05` (Negativa) | 5 intentos fallidos de login y luego clave válida | Bloqueo de 60 s | Bloqueó 60 s al 5.º fallo y permitió entrar al vencer | [`login-error.png`](../bocetos/login-error.png), [`prueba-m05-login-bloqueado.png`](../bocetos/prueba-m05-login-bloqueado.png) | Aprobada |
| `M-06` (Negativa) | `operador2` abre `/servicios.php` | Respuesta `403` | Mostró `403 · No tienes permiso para entrar aquí` | [`prueba-m06-operador-403.png`](../bocetos/prueba-m06-operador-403.png) | Aprobada |
| `M-07` (Negativa) | Pulsar **Llamar siguiente** con cola vacía | Aviso informativo sin error | Mostró `"No hay turnos en espera. La cola está vacía."` | [`prueba-m07-cola-vacia.png`](../bocetos/prueba-m07-cola-vacia.png) | Aprobada |
| `M-08` (Negativa) | Pedir turno de servicio `INS` recién desactivado | Error claro sin emitir turno | Redirigió con `"Ese servicio no está disponible en este momento."` | [`prueba-m08-servicio-inactivo.png`](../bocetos/prueba-m08-servicio-inactivo.png) | Aprobada |

## 6. GitHub: enlaces a commits, PR, issues y release

- **Issues (15/15):** [#1](https://github.com/ferchoesty-max/filacero/issues/1) a [#15](https://github.com/ferchoesty-max/filacero/issues/15) (Issues `#1`–`#14` cerrados; `#15` ligado al PR de `release/1.0.0 -> master`).
- **Pull Requests integrados en `develop`:**
  - Semana 1: [#16](https://github.com/ferchoesty-max/filacero/pull/16), [#17](https://github.com/ferchoesty-max/filacero/pull/17), [#18](https://github.com/ferchoesty-max/filacero/pull/18), [#19](https://github.com/ferchoesty-max/filacero/pull/19), [#20](https://github.com/ferchoesty-max/filacero/pull/20), [#21](https://github.com/ferchoesty-max/filacero/pull/21).
  - Semana 2: [#22](https://github.com/ferchoesty-max/filacero/pull/22), [#23](https://github.com/ferchoesty-max/filacero/pull/23), [#24](https://github.com/ferchoesty-max/filacero/pull/24), [#25](https://github.com/ferchoesty-max/filacero/pull/25), [#26](https://github.com/ferchoesty-max/filacero/pull/26).
  - Semana 3: [#27](https://github.com/ferchoesty-max/filacero/pull/27), [#28](https://github.com/ferchoesty-max/filacero/pull/28), [#29](https://github.com/ferchoesty-max/filacero/pull/29), [#30](https://github.com/ferchoesty-max/filacero/pull/30).
- **Flujo de liberación v1.0.0:** rama `release/1.0.0` -> PR hacia `master` -> etiqueta anotada `v1.0.0` -> PR de regreso `master -> develop`.

## 7. Problemas conocidos, incidencias y riesgos

- El registro completo de las 11 incidencias (`INC-01` a `INC-11`) está en [`docs/incidencias.md`](../incidencias.md):
  - **Corregidas/verificadas:** `INC-01`, `INC-02`, `INC-03`, `INC-05`, `INC-09` (`X-Frame-Options: DENY`), `INC-10` (escape con `e()` en `metricas.php`) e `INC-11` (validación/recorte UTF-8 sin depender de `mbstring`).
  - **Aceptadas para v1.0.0:** contador de intentos por sesión (`INC-04`), IDs consecutivos en ticket sin datos personales (`INC-06`), sin límite de emisión en kiosco físico (`INC-07`) y rol/ventanilla cacheados en sesión al no existir edición de operadores (`INC-08`).
- **Riesgo operativo en demostración:** dependencia de CDN para Tailwind CSS y Google Fonts; se mitiga verificando conexión o compartiendo datos móviles en el salón.

## 8. Participación por integrante

| Integrante | Usuario | Historias (S1 / S2 / S3) | Commits representativos | PRs |
|---|---|---|---|---|
| **Daniel Tolentino** | `@ferchoesty-max` | HU-01 / HU-10 / HU-15 | `637de24`, `4a84d33`, `75bab3a`, `a7dcb01`, `50155e0`, `516ac0c`, `3a14170` | `#16`, `#21`, `#26`, `release/1.0.0` |
| **Carmen Pérez** | `@Jose-UG` | HU-02 / HU-06 / HU-11 | `db189e2`, `9270058`, `eca2304`, `9e09be6`, `0bbf242`, `981107e`, `b280d8f` | `#17`, `#22`, `#28` |
| **Emilio Puente** | `@EP59` | HU-03 / HU-07 / HU-12 | `8bc03ec`, `04a3e84`, `811669b`, `936d0ae`, `e10b5f1`, `b377186`, `88c0b22` | `#18`, `#23`, `#29` |
| **Ana Monroy** | `@AnaMonLOp` | HU-04 / HU-08 / HU-13 | `a27d609`, `0bf960d`, `d7c3b2a`, `2c327a0`, `fc967e5`, `0e8adae`, `fdc24bf` | `#19`, `#24`, `#27` |
| **David Moreno** | `@DYeho` | HU-05 / HU-09 / HU-14 | `7711904`, `980e649`, `a5a470a`, `6b47a61`, `fa538fa` | `#20`, `#25`, `#30` |

## 9. Guion de demostración (8 a 10 minutos)

**Preparación previa:** ejecutar `php scripts/init-db.php --demo`, iniciar `php -S 127.0.0.1:8000 -t public` y abrir 3 pestañas: Kiosco (`/`), Panel (`/login.php`) y Pantalla pública (`/pantalla.php` con sonido activado).

1. **0:00 – 1:30 · Daniel (`@ferchoesty-max`):** presenta el problema, objetivo y arquitectura (`storage/filacero.sqlite` fuera de `public/`, `schema.sql` con `UNIQUE`/`CHECK` y llaves foráneas). Corre `php tests/smoke.php` mostrando `16/16 pruebas OK` sobre base temporal.
2. **1:30 – 3:15 · Carmen (`@Jose-UG`):** demuestra bloqueo de login tras 5 intentos fallidos y acceso válido con `admin`. Entra como `operador2` a `/servicios.php` para mostrar `403`. Vuelve como `admin`, crea el servicio `TIT` ("Titulación") y muestra activar/desactivar.
3. **3:15 – 5:00 · Emilio (`@EP59`):** en el kiosco pide dos turnos `TIT` (`TIT-001`, `TIT-002`), muestra en `ticket.php` el conteo *"Personas antes que tú"* y recarga la página para demostrar persistencia en SQLite. Explica `with_write_lock()` (`BEGIN IMMEDIATE`) + `UNIQUE`.
4. **5:00 – 7:00 · Ana (`@AnaMonLOp`):** en `panel.php` filtra si aplica, pulsa **Llamar siguiente**, pasa por **Iniciar atención** y **Marcar atendido**; muestra un salto inválido rechazado por `TRANSICIONES`, cancela un turno con motivo y muestra el aviso de cola vacía al terminar.
5. **7:00 – 8:45 · David (`@DYeho`):** muestra `pantalla.php` actualizándose sola cada 3 s con campana al llamar el turno; abre `/metricas.php` para revisar los 6 indicadores, tiempos promedio, tabla de cancelaciones con motivo y manejo de fecha inválida / día sin turnos.
6. **8:45 – 10:00 · Daniel (`@ferchoesty-max`):** recorre GitHub mostrando ramas `develop`, `master`, `release/1.0.0`, etiqueta `v1.0.0`, los 15 Issues cerrados, los Pull Requests revisados y el registro en `docs/incidencias.md`.
