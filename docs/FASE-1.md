> Auditoría posterior y correcciones: [AUDITORIA-FASES-0-1-2026-12-10](AUDITORIA-FASES-0-1-2026-12-10.md). Ajusta reasignación, firmante, altas por CLI, mantenimiento y rollback descritos abajo.

# Fase 1: cuentas, roles y propiedad

Implementación local del 10 de diciembre de 2026. Complementa [FASE-0](FASE-0.md); no implica despliegue ni envío de correo.

## Alcance implementado

Una organización por instalación, identificada internamente como 1. La petición no selecciona una organización arbitraria. `users` conserva el identificador de credencial de `admins` para no romper auditorías ni bloqueos históricos. `memberships` asigna rol y estado; no hay un editor arbitrario de permisos. Se mantiene el monolito PHP/SQLite y React para conservar transacciones y contratos existentes; introducir un framework completo no es requisito de esta etapa.

| Rol | Funciones disponibles |
| --- | --- |
| PROVIDER | Gestionar cuentas ADMIN/OFFERER. Cuenta creada explícitamente mediante CLI. Sin acceso implícito a expedientes ni publicación de formularios todavía. |
| ADMIN | Gestionar usuarios del cliente, consultar y tramitar todos sus expedientes, revisar, compartir enlaces y asignar propietarios. No puede firmar por el oferente. |
| OFFERER | Crear y editar sus expedientes, consultar su historial reducido y descargar sus PDFs; firmar después de la revisión del administrador. |
| Enlace APPLICANT | Acceso al expediente indicado por un token vigente; no permite listar expedientes ni gestionar cuentas. |

La identidad de sesión incluye `user_id`, `organization_id`, `role`, `name` y `email`. Se conservan los tipos históricos OFFICER/APPLICANT para el flujo M17 y los registros existentes. Cada petición comprueba vigencia y versión de autenticación. Suspender, cambiar rol o cambiar contraseña invalida las sesiones previas. Las escrituras sensibles vuelven a comprobar la identidad dentro de la transacción; la firma comprueba nuevamente el acceso después de generar el PDF.

La interfaz añade Users, My account y Assign owner. Alta de usuarios con contraseña inicial de 12–72 bytes, sin correo automático; entrega por canal privado autorizado. Cambio de contraseña exige la anterior y tiene limitación de intentos. No existe registro público, restablecimiento por correo ni contraseña predeterminada.

## Migración y compatibilidad

- `005_identity.sql` añade organización, perfiles, membresías, propiedad y eventos de identidad. Los oficiales anteriores pasan a ADMIN; ninguno se convierte automáticamente en PROVIDER.
- `006_ownership_integrity.sql` protege la asociación permanente del expediente y añade índice por propietario. No se modifican las migraciones 001–004 ni los artefactos/adaptadores M17 v1.
- Los expedientes existentes quedan sin propietario de cuenta, visibles para ADMIN y mediante sus enlaces vigentes. No se asignan por coincidencia de correo.
- La asignación administrativa usa una versión independiente de la versión del expediente. Revoca los enlaces anteriores y libera bloqueos en borradores. No altera respuestas, firma ni PDF de expedientes terminados. Un administrador puede emitir deliberadamente un nuevo enlace después.
- `identity_events` es append-only y registra actor, sujeto, acción y expediente cuando corresponde; no copia contraseñas ni respuestas. Su consola visual queda pendiente. El historial visible para OFFERER elimina identificadores de actor y diffs, incluido el contenido histórico anterior.
- Los miembros no pueden cambiar su propio rol/estado, modificar cuentas PROVIDER ni dejar la instalación sin un ADMIN activo. La edición usa `auth_version` para detectar conflictos.

Las cuentas PROVIDER se provisionan con `app/bin/admin.php`, suministrando por stdin un objeto JSON con `email`, `password` y `role: "PROVIDER"`. Nunca pasar contraseñas como argumentos. ~~Omitir `role` conserva el alta histórica de ADMIN.~~ Corregido tras la auditoría: `role` es obligatorio (ver [auditoría posterior](AUDITORIA-FASES-0-1-2026-12-10.md)). `--reset-password` cambia únicamente la contraseña, preserva el rol e invalida sesiones; sigue siendo una operación del proveedor en servidor. No ejecutada contra datos reales en esta etapa.

El instalador bloquea el rollback a una copia sin el módulo Identity; se comprobó con una prueba aislada que rechaza la operación antes de mover archivos. La sintaxis del instalador pasó `bash -n` usando Git Bash. El rollback solo de código a fase 0 no es seguro después de crear oferentes: el código anterior interpretaría todas las credenciales como oficiales. Requiere ventana de mantenimiento y restauración de snapshot anterior con evaluación de las escrituras posteriores. Antes de un despliegue real: snapshot verificado, migración mediante el instalador vigente y piloto con cuentas controladas.

## Contrato API añadido

Todas las escrituras exigen sesión y CSRF; la organización se resuelve en servidor.

| Ruta | Contrato |
| --- | --- |
| GET `/users` | ADMIN/PROVIDER; hasta 500 usuarios, proveedores ocultos al administrador. |
| POST `/users` | `name,email,password,role`; solo ADMIN/OFFERER. Respuesta 201 con `id`. |
| PATCH `/users/{id}` | `role,status,version`; estado ACTIVE/SUSPENDED. |
| POST `/profile/password` | `current_password,password`; devuelve sesión nula y nuevo CSRF. |
| POST `/applications/{id}/owner` | ADMIN; `user_id` numérico y `version` de propiedad; solo oferente activo. |
| GET/POST `/applications` | ADMIN ve todos; OFFERER solo propios y crea con su correo de cuenta. La creación por oferente devuelve `link: null`. |
| GET `/applications/{id}/audit` | ADMIN completo; OFFERER propietario con información reducida; enlace invitado denegado. |

La vista de expediente incluye `ownership: {user_id,version}`. La capacidad pública `user_management` queda habilitada; `form_catalog` y `smtp` permanecen deshabilitadas.

## Verificación y auditoría posterior

Comando de cierre: `.venv/Scripts/python.exe tools/verify.py --alternate-path`. Resultado final: 39 comprobaciones de base de datos, 20 de fundamentos, 20 pruebas Python, compilación TypeScript/Vite y cinco escenarios de navegador en cada una de las dos rutas, todos aprobados. Ruta principal `/sandbox/m17`; alternativa `/portal/client` con marca Client Forms. Se inspeccionaron capturas de Users en escritorio y móvil.

La revisión separada contrastó endpoints y alcance por rol, listados/contadores, CSRF, sesiones, transferencia de propiedad, migración histórica y contrato M17. Se compararon contra el ZIP de fase 0 los diez archivos protegidos: cuatro migraciones, cuatro artefactos M17 v1 y dos adaptadores; permanecen iguales (normalizando saltos de línea solo en texto). Las pruebas usan cuentas sintéticas y almacenamiento temporal privado. Se mantienen pruebas de autoguardado, bloqueo por pestaña, desconexión, firma, PDF, teclado y rutas alternativas.

## Límites y siguiente etapa

No es un SaaS multicliente compartido todavía. Hay una organización efectiva por instalación, roles fijos y listado de usuarios limitado a 500; se debe paginar antes de ampliar ese volumen. MFA, invitaciones, caducidad de contraseña inicial, consola de auditoría de identidad, recuperación por correo y sesiones gestionables por el usuario quedan pendientes. El siguiente incremento es SMTP con outbox, plantillas y tokens de recuperación separados de los enlaces de expediente; después, catálogo y segundo formulario versionado.

El ZIP anterior de `dist/` corresponde a fase 0; no se generó un paquete nuevo en esta etapa. No se verificaron servidor VPS, Apache/PHP-FPM, ACL ni SMTP. No se desplegó ni se enviaron credenciales a terceros.
