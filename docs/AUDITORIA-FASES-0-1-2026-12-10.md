# Auditoría posterior de las fases 0 y 1 y correcciones

Fecha: 10 de diciembre de 2026. Alcance: copia local; código PHP, migraciones 001–007, instalador, snapshot, frontend, pruebas y documentación de [FASE-0](FASE-0.md) y [FASE-1](FASE-1.md). Destinatarios: equipo proveedor. Cambios locales: no se empaquetó, no se desplegó ni se envió correo.

## Conclusión

Las fases 0 y 1 dejan una base sólida:

- el contrato `m17-v1` está fijado por hash;
- el alcance por propietario se resuelve en SQL;
- la identidad se revalida dentro de cada transacción;
- las sesiones se invalidan por `auth_version`;
- el snapshot es verificable.

La auditoría encontró cuatro problemas P1 que impedían un piloto: integridad del documento firmado, definición del firmante, trabajo de fase 2 dentro del árbol entregable y ausencia de control de versiones. Los cuatro están resueltos; el último, con la importación al repositorio de referencia. También se corrigieron los permisos concedidos por omisión. Además se corrigieron los hallazgos P2 de autorización, operación y cobertura de pruebas. La verificación local completa se aprueba.

**Antes de iniciar la fase 2** conviene decidir si se mantiene el criterio adoptado en H2 y generar un paquete nuevo desde el repositorio.

## Hallazgos y estado

| Id | Prioridad | Hallazgo | Estado |
| --- | --- | --- | --- |
| H1 | P1 | Reasignar un caso COMPLETED entregaba el PDF firmado a otro oferente, quitaba el acceso al firmante y no dejaba rastro en el historial del caso | Corregido |
| H2 | P1 | Un enlace emitido por el ADMIN permitía que un tercero firmara un caso con propietario | Corregido con un criterio por defecto (ver Decisiones) |
| H3 | P1 | `007_notifications.sql` y `src/Notifications/` (fase 2, sin documentar ni probar) se habrían aplicado en el siguiente paquete | Corregido: movidos a `wip/` |
| H4 | P1 | Sin control de versiones: `git_commit: null`, comparaciones manuales con ZIP | Resuelto: proyecto importado en el repositorio privado `form_manager` (rama `main`, formato SHA-1). `tools/package.py` registra el commit en `RELEASE.json` |
| H5 | P2 | Permisos por omisión: el trigger creaba ADMIN, `admin.php` usaba ADMIN sin rol y `install.sh admin` no preguntaba | Corregido |
| H6 | P2 | Identidad sobre tipos heredados; `Auth::application()` sin uso permitía a cualquier OFFICER, incluido PROVIDER; historial ambiguo | Parcial: helper eliminado, historial distingue cuenta y enlace. Matriz central de permisos pendiente |
| H7 | P2 | Un OFFERER ascendido conservaba casos abiertos; casos sin firmante posible | Corregido |
| H8 | P2 | El instalador migraba la base en servicio con escrituras activas; rollback protegido solo por `Identity.php` | Corregido (mantenimiento y protección general); comprobación de salud con login pendiente |
| H9 | P2 | Sin pruebas de firma por cuenta OFFERER, cambio de rol sin suspensión ni regla del último ADMIN | Corregido: 6 pruebas nuevas |
| H10 | P3 | Límite de 10 intentos por cuenta permite bloquear deliberadamente una cuenta | Aceptado, documentado aquí |
| H11 | P3 | 19 bundles obsoletos en `app/public/assets` (el empaquetador ya los excluye) | Sin cambio |
| H12 | P3 | "Migra en staging" sugería una copia de la base | Corregido en FASE-0, runbook y skill |

Evidencia previa a la corrección: una prueba sintética aislada confirmó H1 (PDF 200 para el nuevo propietario, 404 para el firmante, historial sin reasignación), H2 (firma por enlace `COMPLETED`), H3 (tablas de fase 2 creadas por `migrate.php`) y H7 (2 casos en manos de un no-OFFERER).

## Decisiones adoptadas

Son revisables. Cada una está aislada en un único punto del código.

- **Firmante (H2).** Si el caso tiene propietario, solo esa cuenta OFFERER puede firmar. Un enlace sigue sirviendo para consultar y editar en colaboración, pero no para firmar. Sin propietario se mantiene el flujo M17 por enlace. El punto de cambio es `ApplicationsController::signer()`.
- **Propiedad (H1).** Solo cambia mientras el caso está en `IN_PROGRESS`. Un caso `READY_TO_SIGN` debe reabrirse antes de reasignarlo. Un caso `COMPLETED` conserva su propietario de forma permanente; lo garantizan la aplicación y el trigger `case_owner_frozen`.
- **Cambio de rol (H7).** Un OFFERER con casos no completados no puede cambiar de rol hasta que se reasignen sus casos. La suspensión sigue permitida para poder cortar el acceso de inmediato; después el ADMIN reasigna. Mientras tanto, los casos `READY_TO_SIGN` de un oferente suspendido no pueden firmarse.
- **Fase 2 (H3).** El borrador se conserva sin cambios en [wip/fase-2-notificaciones](../wip/fase-2-notificaciones/README.md). Al retomarlo debe renumerarse, porque `007` lo usa ahora `007_identity_hardening.sql`. Ese borrador no llegó a ningún paquete: el ZIP de `dist/` del 10/12 es de fase 0.

## Cambios realizados

| Área | Cambio |
| --- | --- |
| [007_identity_hardening.sql](../app/schema/007_identity_hardening.sql) | El trigger de alta crea OFFERER `SUSPENDED`. Trigger `case_owner_frozen`. Índice de `identity_events` por caso. Las filas existentes no cambian |
| [ApplicationsController.php](../app/src/Controllers/ApplicationsController.php) | Reasignación solo en borrador; registra `TOKEN_REVOKED`/`LOCK_RELEASED` con motivo `OWNER_ASSIGNED`. `signer()` en las tres comprobaciones de la firma. `/audit` devuelve `ownership` al ADMIN |
| [UsersController.php](../app/src/Controllers/UsersController.php) | Alta con activación explícita. Bloqueo del cambio de rol con casos abiertos |
| [admin.php](../app/bin/admin.php) | `role` obligatorio, `name` opcional, evento `USER_CREATED` |
| [Auth.php](../app/src/Middleware/Auth.php) | Eliminado `Auth::application()` |
| [Kernel.php](../app/src/Http/Kernel.php) | Con `CCA_STORAGE/MAINTENANCE`, las escrituras responden 503 con `Retry-After: 60` y las lecturas siguen disponibles |
| [install.sh](../deploy/install.sh) | Mantenimiento desde el snapshot hasta la sustitución del código (cualquier salida lo libera). El rollback exige que el destino conozca todas las migraciones. `admin` pide nombre y rol ADMIN/PROVIDER |
| Frontend | Firma visible solo para el firmante definido. "Assign owner" deshabilitado fuera de borrador. El historial distingue Administrator / Offerer account / Private link y muestra los cambios de propietario |
| Pruebas | 6 pruebas en [test_identity.py](../tests/test_identity.py). [foundations.php](../tests/foundations.php) prueba ahora las decisiones reales de `Identity`/`Auth::officer`. Los harness pasan `role: ADMIN` |
| Documentación | API.md, FASE-0, FASE-1, runbook, skills de identidad y operación |

Sin cambios en los archivos protegidos: migraciones 001–006, `forms/m17/v1` y los adaptadores `Versions/M17V1`. La copia previa de las fuentes está en `tmp/phase1-baseline/source-before.zip`.

## Compatibilidad y migración

- **007** es aditiva para los datos. Usuarios, roles, propietarios y casos existentes no cambian. Solo afecta a credenciales creadas después y a futuras reasignaciones.
- **Cambios de comportamiento visibles:**
  - un enlace sobre un caso con propietario ya no permite firmar;
  - los casos fuera de borrador no se reasignan;
  - `admin.php` sin `role` falla. Cualquier script operativo que lo invoque debe incluir el rol.
- **Primer despliegue:** el código anterior ignora `MAINTENANCE`, así que la primera actualización que lo incorpora no queda protegida. Aplicarla en una ventana sin uso.
- **Rollback:** con 005 o 007 aplicadas, volver a un código que no las conozca queda bloqueado y exige restaurar código y snapshot juntos.

## Verificación

| Comprobación | Resultado (local) |
| --- | --- |
| `.venv/Scripts/python.exe tools/verify.py --alternate-path` | Aprobado: 39 comprobaciones de base, 25 de fundamentos, 26 pruebas Python, build y 5 escenarios E2E en `/sandbox/m17` y en `/portal/client` |
| Pruebas nuevas | Firma por cuenta propietaria y rechazo del enlace/ADMIN; 409 al reasignar READY/COMPLETED; trigger en BD; rastro de reasignación; cambio de rol con casos abiertos; sesión invalidada por cambio de rol sin suspensión; último ADMIN con mensaje explícito; credencial sin rol inactiva; mantenimiento 503 solo en escrituras |
| Protección del rollback | Ensayada con una copia de `install.sh` y rutas temporales: destino sin 005/007 bloqueado; destino compatible restaurado |
| `bash -n deploy/install.sh` | Sintaxis válida (Git Bash) |

**No verificado:**

- `install.sh install` completo;
- Apache/PHP-FPM, ACL y TLS;
- migración sobre datos reales;
- restauración en el VPS;
- carga concurrente.

Los resultados son locales con datos sintéticos y no sustituyen el piloto en servidor.

## Pendiente antes de la fase 2

1. ~~**H4.** Crear o localizar el repositorio de referencia.~~ Resuelto. Mantener fuera del repositorio secretos, datos, `vendor`, `node_modules`, salidas de build y los PDFs de clientes (`formulario principal/`, ver `.gitignore`). Las migraciones de fases no cerradas siguen en `wip/`.
2. Confirmar o ajustar los criterios de firmante y propiedad (Decisiones).
3. Generar un paquete nuevo con `tools/package.py`, sin `--skip-tests`. El ZIP vigente es de fase 0.

### Recomendable, sin bloquear la fase 2

- Matriz central de permisos (`Policy::can`) que sustituya las comprobaciones repartidas (H6).
- Distinguir PROVIDER de ADMIN en `security_events`.
- Comprobación de salud posterior al despliegue con una cuenta técnica (login y lectura).
- Cifrado y copia externa de snapshots: contienen `APP_AUTH_KEY`.
- Paginación de usuarios (límite actual de 500).
- Limpieza de assets obsoletos en `app/public`.
