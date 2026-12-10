# Auditoría de M17 para su evolución a plataforma

Fecha: 9 de diciembre de 2026. Alcance: copia local del proyecto, código, contratos, guías, dependencias y pruebas automatizadas. Destinatarios: equipo proveedor y responsables del producto.

M17 tiene una base funcional aprovechable para gestionar expedientes: autenticación, edición compartida, validación, historial y generación de PDF. La evolución requiere separar esos servicios del formulario concreto. Añadir pantallas de usuarios y SMTP al modelo actual no resolvería la reutilización, la propiedad de los casos ni el versionado de formularios.

El modelo acordado es **una instalación por cliente**, preparada para evolucionar. Inicialmente el proveedor recibe los PDFs, digitaliza los formularios y publica el catálogo en la instalación del cliente. El cliente administra sus procesos. El constructor visual y los límites comerciales automatizados pertenecen a una evolución posterior.

La ruta de ejecución, roles, modelo de datos y skills propuestos están en [el plan de evolución](PLAN-PLATAFORMA-FORMULARIOS.md). Esta auditoría no cambia código funcional ni despliega la aplicación.

## Estado comprobado

| Área | Implementación actual | Consecuencia para la plataforma |
| --- | --- | --- |
| Backend | PHP, PDO SQLite, controladores y servicios propios | Puede evolucionar por módulos sin reemplazar todo el proyecto |
| Frontend | React, TypeScript, Vite y Tailwind; navegación con hash | Hay componentes reutilizables; navegación y textos están ligados a M17 |
| Formularios | Un esquema y un mapa PDF M17 en archivos | Falta catálogo, publicación y versiones fijadas por caso |
| Usuarios internos | Tabla `admins`; alta y cambio de contraseña por CLI | No hay administración de usuarios, suspensión, invitación ni roles del cliente |
| Solicitantes | Token de acceso asociado a un caso | No tienen cuenta, contraseña, listado propio ni capacidad de crear casos |
| Permisos | `OFFICER` y `APPLICANT` | Todo oficial puede gestionar todos los casos de esta instalación; no hay ámbitos adicionales |
| Proceso | `IN_PROGRESS → READY_TO_SIGN → COMPLETED`, con reapertura previa a firma | El cierre exige firma y PDF; no sirve directamente para procesos con otras etapas |
| Correo | No implementado | El oficial copia manualmente el enlace |
| Auditoría | Por caso, de solo inserción, con diferencias de respuestas | Solo accesible al oficial; faltan eventos de cuentas, configuración y notificaciones |
| Documentos | PDF privado, firma dibujada y hash verificado al descargar | Buen punto de partida para un servicio documental; no existe carga de soportes |
| Operación | Migraciones, empaquetado, instalador, backup y rollback de código | Hay un defecto reproducible en checksums y documentación contradictoria |

Referencias principales: [tablas y restricciones](../app/schema/001_init.sql), [autenticación](../app/src/Middleware/Auth.php), [rutas](../app/src/Http/Kernel.php), [controlador de casos](../app/src/Controllers/ApplicationsController.php), [interfaz](FRONTEND.md).

## Controles que conviene conservar

- Sesiones con cookies `Secure`, `HttpOnly`, `SameSite=Lax`, expiración, regeneración de identificador y CSRF. El cambio de contraseña del oficial incrementa `auth_version` e invalida sus sesiones.
- Enlaces aleatorios con verificación HMAC, vencimiento y revocación. Su copia recuperable está cifrada con AES-GCM; el token viaja inicialmente en el fragmento de la URL y luego se retira.
- Bloqueo por sesión y pestaña, control optimista de versión y escrituras transaccionales. El guardado de respuestas y su auditoría comparten transacción.
- Autoguardado que conserva cambios introducidos mientras otra petición está en curso; tratamiento de desconexión y conflictos sin sobrescribir silenciosamente el servidor.
- Congelación de respuestas, inmutabilidad del caso completado y auditoría protegidas también por restricciones/triggers de SQLite.
- SQLite, sesiones y documentos fuera de la raíz pública. Descarga de PDF autorizada y comprobación SHA-256.
- PDF sobre la plantilla original, anexos para excedentes y controles de consistencia. La generación ocurre fuera del bloqueo de escritura; estado y versión se comprueban de nuevo antes de confirmar.
- Búsqueda, filtros, paginación, exportación CSV con neutralización de fórmulas y componentes con controles de foco y errores accesibles.

Estas garantías corresponden al alcance actual. La firma almacenada es gráfica y auditada; el código no implementa firma digital con certificado ni una verificación externa de identidad.

## Hallazgos y prioridades

P1 significa corregir antes del primer piloto de plataforma. P2 corresponde a la construcción de sus capacidades. P3 es evolución posterior. Las brechas de producto no se presentan como vulnerabilidades del M17 actual.

### A01 P1 El manifiesto de backup se incluye a sí mismo

**Defecto confirmado.** En [deploy/install.sh](../deploy/install.sh), línea 89, `find . -type f -print0 | xargs -0 sha256sum > SHA256SUMS` crea el manifiesto antes de enumerar los archivos. Por ello también calcula un hash del propio manifiesto mientras se está escribiendo.

Se reprodujo la misma orden con Git Bash y un archivo sintético, en `tmp/audit-2026-12-09/backup-repro/`. La verificación devolvió `./SHA256SUMS: FAILED` y `./synthetic.txt: OK`, con salida 1. El procedimiento de restauración documentado falla así en la comprobación del snapshot, aunque los demás archivos puedan estar intactos.

**Cambio propuesto:** excluir el manifiesto de la enumeración o construirlo fuera del directorio; verificarlo al terminar y ensayar una restauración completa en almacenamiento aislado. No se aplicó el cambio en esta auditoría.

### A02 P1 El procedimiento operativo tiene instrucciones incompatibles

**Inconsistencia confirmada.** [La guía de operación local](../skills/ops-sandbox-deploy.md) prescribe `lab.py` para M17, mientras [deploy/README.md](../deploy/README.md), línea 7, indica que solo instala `cca-training` y dirige a `install.sh`. El README y `schema/README.md` conservan planificación anterior. El empaquetador actual produce una raíz `m17/`, distinta del paquete descrito por las guías antiguas.

La [guía de seguridad](../skills/sec-php-hardening.md), línea 6, prohíbe SMTP por el alcance original. El requerimiento actual sustituye esa restricción para el diseño futuro; no implica que haya correo implementado.

**Cambio propuesto:** unificar el runbook y actualizar las skills antes de utilizarlas para implementar. Separar hechos comprobados del servidor de instrucciones previstas. No se inspeccionó el VPS y no se confirma aquí su estado de despliegue.

### A03 P1 La autorización actual no puede ampliarse agregando nombres de roles

**Brecha de arquitectura.** `Auth::application()` solo restringe al actor `APPLICANT` a su `application_id`; los oficiales tienen acceso general. Listado, creación, auditoría y transiciones usan `Auth::officer()`. No hay organización, membresía, propietario persistente del solicitante ni asignación a un gestor.

Este comportamiento es coherente con el contrato original. Al introducir roles nuevos, reutilizar la comprobación actual sin rediseñarla podría dar permisos por omisión.

**Cambio propuesto:** políticas de autorización explícitas por acción, organización, usuario, propiedad y estado. Aplicarlas en servidor a consultas, contadores, exportaciones, archivos e historial; probar denegación entre usuarios y organizaciones sintéticas. El cliente nunca debe decidir el ámbito enviando un identificador confiado sin comprobación. La recomendación sigue los principios de [autorización de OWASP](https://cheatsheetseries.owasp.org/cheatsheets/Authorization_Cheat_Sheet.html).

### A04 P1 No existe una versión del formulario fijada por caso

**Brecha de integridad histórica.** [Validator.php](../app/src/Form/Validator.php), línea 11, y [M17Pdf.php](../app/src/Pdf/M17Pdf.php), líneas 14–15, cargan los archivos M17 vigentes. `applications.version` es una versión de concurrencia del registro, no una versión de formulario.

Sustituir el esquema puede cambiar validación, completitud o visualización de expedientes existentes. El PDF final ya guardado conserva su archivo y hash, pero no hay un contrato versionado completo para el caso.

**Cambio propuesto:** cada caso debe apuntar a una versión publicada e inmutable que fije esquema, reglas, interfaz, flujo, plantilla PDF y sus hashes. Los cambios posteriores se publican como otra versión.

### A05 P2 El renderer es parcialmente genérico y el proceso sigue ligado a M17

**Brecha funcional.** El validador implementa un subconjunto de JSON Schema y contiene reglas específicas de `q6`, `q7`, `q18`, `q19`, fechas de empleo/visa y solicitantes. No equivale a ejecutar cualquier esquema Draft 2020-12. La creación y el PATCH extraen el nombre desde `q1.applicants[0]`.

[Editor.tsx](../frontend/src/pages/Editor.tsx) fija ocho secciones y trata `q24` como firma; [SchemaField.tsx](../frontend/src/components/SchemaField.tsx) contiene excepciones por rutas M17, límites globales y textos AUD. El cierre en SQL exige firma y PDF.

**Cambio propuesto:** definir capacidades admitidas por el motor, rechazar configuraciones no soportadas al publicar y aislar M17 en un adaptador. Validar la reutilización con un segundo formulario que tenga secciones distintas y no requiera firma.

### A06 P2 Faltan cuentas de oferentes y ciclo de vida de usuarios

**Brecha funcional.** [Auth.php](../app/src/Middleware/Auth.php) autentica únicamente `admins` por contraseña; el solicitante intercambia un enlace por una sesión. [admin.php](../app/bin/admin.php) permite crear oficiales y cambiar contraseñas por consola. No hay recuperación por correo, verificación de email, suspensión, invitaciones o MFA.

**Cambio propuesto:** cuenta persistente y membresía para los tres roles requeridos; ofrecer historial y casos propios al oferente. Mantener los enlaces de casos antiguos como mecanismo acotado durante la migración, sin asignar expedientes a una cuenta solo por coincidencia de email. La recuperación debe usar tokens aleatorios de un solo uso y vencimiento, respuesta no reveladora e invalidación de sesiones, conforme a [OWASP Forgot Password](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html).

### A07 P2 SMTP necesita entrega durable y plantillas versionadas

**Brecha funcional.** No existe transporte de correo, cola, plantillas ni historial de entrega. Llamar a SMTP directamente desde el guardado o la firma acoplaría el proceso al tiempo de respuesta del servidor de correo.

**Cambio propuesto:** transporte SMTP desacoplado, bandeja de salida transaccional, ejecutor CLI programado, reintentos y estados de entrega. Un fallo de correo no debe deshacer ni duplicar un caso. [PHPMailer](https://github.com/PHPMailer/PHPMailer) es una opción compatible con el enfoque PHP para SMTP autenticado y TLS; la selección/versionado se concreta en implementación.

### A08 P1 La auditoría necesita ámbitos y tratamiento de datos sensibles

**Brecha de plataforma.** `audit_logs` está ligada obligatoriamente a un caso y limita acciones/actores mediante `CHECK`. [Applications::diff()](../app/src/Repositories/Applications.php) conserva valores anteriores y nuevos; los textos largos incluyen una vista previa. Pueden existir datos personales en estos registros. `GET /audit` es exclusivo del oficial, como comprueba la suite.

**Cambio propuesto:** separar historial visible del oferente, auditoría administrativa y logs técnicos. Añadir eventos de cuentas, roles, plantillas y configuración con redacción por campo. Definir retención, acceso y exportación. Los triggers de solo inserción protegen frente a cambios ordinarios de la aplicación; no convierten el historial en evidencia inviolable frente a un operador con control total de la base.

### A09 P1 La operación requiere pruebas adicionales antes del piloto

**Riesgos detectados por lectura.** El instalador mueve código antes de migrar y solo revierte automáticamente ante fallo de migración; no hace un cambio condicionado a la salud integral del servicio. El rollback presupone compatibilidad con el esquema actual. `backup.php` copia la base, mientras `install.sh` añade documentos y configuración. El runbook contiene una restauración manual, sin prueba automatizada de recuperación integral.

El prefijo `/sandbox/m17` aparece en configuración PHP, API/frontend, Vite y Apache. Con `AllowOverride None`, las cabeceras de la página dependen del vhost; la CSP en meta no aporta `frame-ancestors` ni HSTS. Un pool PHP compartido puede dar acceso entre aplicaciones que ejecutan con el mismo usuario, riesgo ya descrito por el runbook.

**Cambio propuesto:** configuración por instalación, aislamiento del proceso y almacenamiento, prueba de restauración, comprobación de salud y estrategia de migración/rollback por release. Medir errores, latencia, disco y antigüedad de backups; probar estos controles en el servidor destino.

### A10 P2 Mejoras de acceso y experiencia

El login genera un hash nuevo para cada correo inexistente y después ejecuta `password_verify`; para una cuenta existente solo verifica el hash almacenado ([Auth.php](../app/src/Middleware/Auth.php), líneas 64–66). Esto introduce trabajo adicional dependiente de la existencia de cuenta. Conviene usar un hash ficticio precomputado con el mismo coste y medir los tiempos; no se hizo una demostración de enumeración en red.

La interfaz revisada mantiene branding y estructura clara. En móvil la tabla requiere desplazamiento horizontal: las acciones quedan fuera del primer ancho visible. Para el oferente conviene una vista de tarjetas, catálogo y próximos pasos. «Guardar y salir» cierra la sesión completa; en una plataforma debe distinguirse volver al listado de cerrar sesión. La exportación actual incluye filas seleccionadas de la página, no todos los resultados filtrados; el rótulo actual lo indica correctamente.

No existen carga de soportes, recordatorios, búsqueda por tipo de formulario, asignaciones ni integración externa. Son ampliaciones del producto. Los textos, monedas y formato de fechas deben separarse de la definición del formulario conservando valores canónicos y las preguntas fuente.

### A11 P1 La entrega necesita trazabilidad de código y controles repetibles

La carpeta auditada no está dentro de un repositorio Git reconocido (`git status` devuelve ese error). Esto no demuestra que no exista un repositorio en otra ubicación, pero impide identificar aquí commit, rama o diferencias iniciales.

El empaquetador ejecuta pruebas PHP/Python y build, pero no incluye E2E como condición de salida. La configuración E2E contiene una ruta de Python específica de Windows. Conviene localizar el repositorio de referencia, añadir CI reproducible, incluir comprobaciones de dependencias y E2E del build y registrar la versión entregada a cada cliente.

## Verificación ejecutada

| Comprobación | Resultado de esta auditoría |
| --- | --- |
| `php tests/database.php` | 39 comprobaciones aprobadas |
| `.venv/Scripts/python.exe -m unittest discover -s tests -p 'test_*.py' -v` | 12 pruebas aprobadas, incluyendo API HTTP y esquema |
| `npm.cmd run build -- --outDir ../tmp/audit-2026-12-09/build` desde `frontend` | TypeScript y compilación aprobados, sin sobrescribir `app/public` |
| `npm.cmd run test:e2e` desde `frontend` | 3 escenarios aprobados en Chromium, HTTPS local, servidor de desarrollo |
| `M17_E2E_PREVIEW=1` y la misma suite | Los mismos 3 escenarios aprobados sobre el build existente; no son 6 escenarios distintos |
| Comparación SHA-256 del índice y assets del build | Los tres archivos del build temporal coinciden con sus equivalentes en `app/public` |
| `npm.cmd audit --json` | 0 vulnerabilidades reportadas por el servicio consultado |
| `composer audit --locked --format=json --no-interaction --working-dir=app` | Sin avisos ni paquetes abandonados reportados |
| Capturas de dashboard a 1440 y 390 píxeles | Revisadas; conservan branding, menú móvil y tabla con scroll interno |
| Reproducción del manifiesto de backup | Fallo confirmado de autoverificación; archivo sintético correcto |

Las pruebas usan cuentas y datos sintéticos, con bases temporales. Los archivos de prueba se encuentran en `tmp/`. No se enviaron correos, no se modificaron datos reales ni se ejecutó un despliegue. Los resultados de dependencias describen los avisos conocidos por las fuentes consultadas, no una certificación de seguridad.

No se validaron Apache/PHP-FPM, ACL, TLS público, SMTP real, restauración integral del VPS, carga concurrente sostenida ni accesibilidad completa. Las capturas revisadas no constituyen una certificación WCAG. Tampoco se evaluó la vigencia normativa del PDF M17.

## Decisión recomendada

Conservar React y PHP y construir un núcleo modular, con M17 como primer adaptador. Empezar por corregir operación, fijar versiones de formulario e introducir identidad/propiedad y políticas. Después habilitar SMTP y recuperación, y demostrar el motor con un segundo formulario de otro proceso.

SQLite puede mantenerse inicialmente por instalación si las mediciones de escrituras y tiempos lo permiten. Los bloqueos de edición actuales son funcionales, distintos de la contención de la base. SQLite admite un escritor simultáneo por archivo; escalar a varios nodos o aumentar sostenidamente la escritura exige revisar la base y la infraestructura, según sus [criterios oficiales de uso](https://www.sqlite.org/whentouse.html). No hay datos de carga que justifiquen aquí un umbral de usuarios ni una migración inmediata.
