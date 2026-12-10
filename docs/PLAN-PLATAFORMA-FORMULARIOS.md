# Plan de evolución hacia una plataforma de formularios

Fecha: 9 de diciembre de 2026. Actualización: primera etapa implementada y verificada localmente el 10 de diciembre; ver [FASE-0](FASE-0.md). La fase 1 incorpora cuentas, roles y propiedad: ver [FASE-1](FASE-1.md). Su auditoría posterior y correcciones están en [AUDITORIA-FASES-0-1](AUDITORIA-FASES-0-1-2026-12-10.md). Correo y catálogo siguen pendientes. La [auditoría original](AUDITORIA-PLATAFORMA-2026-12-09.md) conserva el diagnóstico previo.

El producto será una plataforma reutilizable donde cada cliente gestione varios tipos de formulario, sus casos, usuarios y comunicaciones. El proveedor recibirá los PDFs, digitalizará sus preguntas y reglas, y publicará versiones del catálogo. M17 será el primer formulario conservado dentro de ese modelo.

## Decisiones acordadas y alcance

| Decisión | Alcance |
| --- | --- |
| Una instalación por cliente inicialmente | Código común, configuración y datos separados; evitar copias de código que diverjan por cliente |
| Digitalización a cargo del proveedor | El cliente entrega PDFs; el equipo implementa y verifica cada formulario antes de habilitarlo |
| Gestión del cliente dentro de su plataforma | Sus administradores gestionan usuarios, casos, historial y funciones autorizadas |
| Oferente con cuenta propia | Crea casos de formularios habilitados y consulta sus propios expedientes e historial visible |
| Evolución comercial | Preparar configuración de capacidades y límites; automatizar contratación y constructor más adelante |

Se propone mantener inicialmente PHP y React, con un monolito dividido en módulos. Los servicios de usuarios, permisos, casos, notificaciones y documentos compartirán aplicación y transacciones, con interfaces claras. La decisión sobre un framework PHP puede documentarse antes de implementar identidad: debe compararse el coste de migración con mantener seguridad y servicios propios, conservando los contratos probados. Esta propuesta no depende de reescribir todo ni de añadir microservicios.

El MVP no incluye constructor visual, facturación automática, aprovisionamiento de servidores desde la web ni procesamiento automático de cualquier PDF. Digitalizar un documento requiere comprobar preguntas, condiciones, tablas, anexos y resultado final; la extracción automática futura debe incorporar revisión humana.

## Primera etapa de mejoras

Esta etapa convierte el M17 actual en una base operable y prepara los puntos de extensión. No incorpora todavía todos los módulos del producto.

| Trabajo | Entregable y criterio de cierre | Evidencia de auditoría |
| --- | --- | --- |
| Corregir checksums y recuperación | Snapshot se verifica y se restaura en entorno aislado; casos, documentos, configuración y hashes coherentes | A01, A09 |
| Unificar guías y localizar repositorio de referencia | Runbook único, ruta real de despliegue, revisión identificable, instrucciones antiguas retiradas o marcadas históricas | A02, A11 |
| Fijar el contrato M17 v1 | Esquema, layout, plantilla, reglas y pruebas de regresión asociados a una versión; respuestas y PDFs existentes conservados | A04 |
| Separar configuración de instalación | URL, nombre, marca, idioma, zona horaria y capacidades fuera de constantes dispersas; prueba en una segunda ruta local | A09, A10 |
| Definir políticas y propiedad | Matriz de acciones aprobable, diseño de usuarios/membresías y migración; ninguna ampliación de rol por omisión | A03, A06 |
| Mejorar autenticación y auditoría base | Hash ficticio precomputado, pruebas de autenticación, catálogo de eventos y reglas de redacción | A08, A10 |
| Consolidar la verificación | PHP, esquema/API, build y E2E del build reproducibles; resultado y release identificados | A11 |

La terminación de esta etapa requiere una auditoría posterior distinta de la implementación, con evidencia por requisito. Que las pruebas actuales pasen es la línea base; no valida automáticamente los módulos nuevos.

## Arquitectura funcional

```mermaid
flowchart TD
    Provider[Proveedor: digitaliza PDFs y publica versiones] --> Catalog[Catálogo de formularios versionados]
    Customer[Administrador del cliente] --> Users[Usuarios y permisos]
    Customer --> Cases[Gestión de casos]
    Applicant[Oferente] --> Own[Catálogo habilitado y mis casos]
    Own --> Cases
    Catalog --> Cases
    Users --> Policy[Autorización por organización, acción y propiedad]
    Policy --> Cases
    Cases --> History[Historial y auditoría]
    Cases --> Docs[Documentos privados y PDF]
    Cases --> Outbox[Bandeja de notificaciones]
    Outbox --> Worker[Ejecutor programado]
    Worker --> SMTP[Servicio SMTP]
```

Cada instalación tiene una organización activa y su propio almacenamiento, secretos y configuración. Las entidades de negocio incorporan `organization_id` desde su creación; el servidor obtiene ese ámbito de la instalación y de la sesión. Así se evita rehacer toda la propiedad de los datos al evolucionar, pero esto por sí solo no constituye soporte multicliente compartido.

Una plataforma compartida futura necesitará pruebas específicas de aislamiento, resolución de organización, colas, cachés, archivos, cuotas, observabilidad y recuperación por cliente. Un cambio a PostgreSQL u otra base cliente/servidor será una decisión de infraestructura sustentada por carga y operación; las restricciones SQL actuales no son portables automáticamente. El sandbox sin servicios externos puede servir para la primera etapa, sujeto a confirmar ejecución programada para correo y aislamiento de PHP.

## Roles y autorización

Se interpreta el **superadministrador como una cuenta del proveedor**. El administrador pertenece al cliente. La gestión de servidores continúa en herramientas operativas del proveedor; la aplicación no necesita ejecutar comandos de infraestructura para otorgar este rol.

| Capacidad | Superadministrador proveedor | Administrador cliente | Oferente |
| --- | --- | --- | --- |
| Configurar instalación, capacidades y límites contratados | Sí | Consulta de su configuración autorizada | No |
| Publicar o retirar versiones de formularios | Sí, mediante el proceso del proveedor | Consulta y gestión del catálogo habilitado | Consulta de formularios disponibles |
| Gestionar administradores y usuarios | Bootstrap/soporte de la instalación | Usuarios de su organización, sin otorgar rol proveedor | Perfil propio permitido |
| Crear casos | Según permiso de operación/soporte | Sí, para su organización | Sí, para sí mismo en formularios habilitados |
| Consultar casos y documentos | Acceso de soporte explícito y auditado | Todos los de su organización | Solo los propios o participación explícita |
| Revisar, devolver o aprobar | Solo si se concede función operativa | Según flujo | Enviar/responder; sin autoaprobación |
| Firmar | Nunca por sustitución automática de rol | Solo si es el firmante definido por el proceso | Cuando sea firmante autorizado |
| Consultar historial | Operación del proveedor y soporte acotado | Auditoría autorizada de su organización | Cronología filtrada de sus casos |
| Configurar correo y plantillas | Conectividad, secretos y catálogo base | Marca, destinatarios/reglas y contenido permitido | Preferencias habilitadas |

El acceso de soporte debe registrar motivo, actor y duración. En la etapa inicial el proveedor administra cada instalación; una consola central que agregue todas las instalaciones es un módulo posterior.

Los roles son conjuntos de permisos (`users.manage`, `cases.create`, `cases.read_own`, `cases.read_all`, `cases.review`, `audit.read`, `forms.publish`, `notifications.manage`). Cada petición comprueba también organización, relación con el caso y estado. Ocultar un botón solo adapta la interfaz; el servidor decide. Incluir pruebas contra cambios de IDs, consultas de contadores, exportaciones y descargas.

Se puede añadir un **gestor/revisor** para personal interno que tramite casos sin administrar usuarios y un **auditor de lectura**. Conviene fijar primero los tres roles solicitados y sus permisos; los roles adicionales no deben convertirse en un sistema arbitrario de permisos creado por usuarios en el MVP. El administrador no puede elevarse a proveedor ni dejar la instalación sin un administrador activo mediante autosuspensión accidental.

## Modelo de datos propuesto

| Entidad | Responsabilidad |
| --- | --- |
| `organizations` / `installation_settings` | Cliente, marca, idioma, zona horaria, URL y configuración de instalación |
| `users` | Identidad persistente, email normalizado, hash de contraseña, estado, verificación y versión de autenticación |
| `memberships`, `roles`, `role_permissions` | Vinculación de identidad a organización y permisos; rol proveedor separado del otorgamiento por el cliente |
| `form_definitions` | Tipo de formulario del catálogo, código estable y estado de habilitación |
| `form_versions` | Esquema, presentación, reglas, flujo, modalidad de firma, plantilla y layout PDF, hashes y versión del motor |
| `cases` | Organización, versión de formulario, propietario, creador, estado, respuestas, versión de concurrencia y fechas |
| `case_participants` / `case_assignments` | Participación autorizada, firmantes y responsables internos cuando aplique |
| `case_events` / `audit_events` | Cronología del caso y auditoría administrativa con visibilidad y redacción |
| `documents` | Caso, organización, tipo, ruta privada, MIME, tamaño, hash y versión documental |
| `invitations`, `password_reset_tokens`, `email_verification_tokens` | Propósito, hash de token, vencimiento, uso y revocación; separados de enlaces de caso |
| `notification_templates` / `template_versions` | Plantillas por evento, idioma y organización con variables permitidas |
| `notification_outbox` / `notification_attempts` | Evento, destinatario, plantilla fijada, estado, intento, próxima ejecución e identificador de deduplicación |
| `entitlements` / `usage_counters` | Capacidades y límites comerciales configurados por el proveedor |

Las relaciones deben impedir referencias entre organizaciones, mediante claves y comprobaciones consistentes. No aceptar organización, propietario, roles o estado como campos libres de un PATCH de respuestas. Los documentos no se identifican por rutas suministradas por el navegador.

`form_versions` publicada es inmutable: editarla genera otra versión. Distinguir `case.version` (concurrencia) de `form_version_id` (contrato) y de la versión de la aplicación. Los expedientes concluidos conservan respuestas, declaración, evidencia de firma, plantilla y archivo final. Correcciones posteriores requieren un proceso explícito de enmienda o nuevo caso, preservando el original.

## Incorporación de formularios desde PDF

1. El proveedor registra PDF fuente, cliente, propósito, idioma, versión/fecha y hash. Confirma qué documento constituye la salida y cuáles son anexos o soportes.
2. Inventaría campos, tablas repetibles, condiciones, validaciones, estados, participantes y firma requerida. Identifica reglas que necesitan definición del cliente.
3. Genera un paquete de formulario: esquema de datos, presentación, reglas declarativas, flujo y adaptador documental. Ninguna configuración del cliente ejecuta PHP o JavaScript arbitrario.
4. Valida el paquete y lo previsualiza con datos sintéticos: valores vacíos, cero/false, fechas, tablas largas, textos extensos y caracteres especiales. Los valores no soportados se rechazan al publicar.
5. Revisa con el cliente fidelidad de preguntas, comportamiento y documentos resultantes. Registra la versión aceptada y la habilita en su catálogo.
6. Una actualización crea otra versión para nuevos casos. Los casos existentes conservan su versión, salvo migración explícita de borradores con simulación y registro.

M17 mantendrá un adaptador específico para sus excepciones y PDF original. El motor común debe permitir otro formulario con cantidad distinta de secciones, moneda configurable y flujo sin firma. El primer paquete adicional debe elegirse para demostrar esas diferencias, evitando aprobar la abstracción solo con una copia del M17.

## SMTP y notificaciones

Implementar una interfaz de envío con adaptador SMTP. La configuración incluye host permitido, puerto, TLS, autenticación, remitente, nombre y reply-to. Guardar secretos fuera del código y de los logs, cifrados si se administran desde base de datos; no devolver credenciales desde endpoints de consulta. Su modificación debe tener permiso específico y auditoría.

El caso y su evento de notificación se registran en la misma transacción. Un ejecutor CLI reclama trabajos mediante una operación atómica con vencimiento de la reserva y envía fuera de la transacción. Se programa con cron o un servicio equivalente, cuya disponibilidad debe confirmarse en el servidor. Añadir reintentos con espera creciente, límite de intentos, recuperación tras caída del ejecutor y revisión de fallos permanentes.

Usar claves de deduplicación por evento, destinatario y propósito; reintentar una petición no debe generar deliberadamente una nueva notificación. SMTP no garantiza entrega exactamente una vez: una caída después de que el servidor acepte el correo puede dejar un resultado incierto. Registrar ese estado y evitar afirmar que «aceptado por SMTP» equivale a «entregado» o «leído». Rebotes/entrega requieren confirmaciones del proveedor cuando estén disponibles.

| Evento | Destinatario propuesto | Contenido |
| --- | --- | --- |
| Invitación/verificación de cuenta | Usuario invitado | Acción para verificar y activar; nunca una contraseña en texto plano |
| Recuperación de contraseña | Titular de cuenta | Enlace de un solo uso con expiración |
| Caso creado | Propietario y, según regla, gestor | Referencia, nombre del formulario y acceso |
| Caso enviado a revisión | Responsable interno | Referencia y siguiente acción |
| Corrección solicitada | Oferente | Mensaje autorizado e ingreso al caso |
| Listo para firma | Firmante designado | Acción pendiente y vencimiento, si aplica |
| Caso finalizado | Propietario/participantes autorizados | Confirmación y descarga autenticada |
| Recordatorio | Usuario con tarea pendiente | Solo cuando la tarea siga vigente y el flujo lo permita |

Las plantillas tendrán asunto, HTML y texto plano, idioma, marca y variables permitidas, con escape y sanitización. Ofrecer previsualización con datos sintéticos y prueba dirigida. Fijar la versión de plantilla al encolar; cambios posteriores no deben alterar inadvertidamente trabajos pendientes. Evitar respuestas sensibles y PDF adjunto por defecto; enviar acceso autenticado al documento.

Separar transporte de contenido: primero comprobar SMTP con un receptor local de pruebas, luego habilitar el entorno real y verificar dominio remitente, SPF/DKIM/DMARC, límites y rebotes. La política concreta depende del proveedor elegido. No enviar notificaciones reales en las pruebas de regresión.

## Usuarios y recuperación de acceso

Priorizar invitaciones y verificación de correo para los oferentes; el registro público puede habilitarse por cliente cuando se defina cómo se controla abuso y pertenencia. El usuario debe poder iniciar y seguir varios casos desde una sola cuenta. Los enlaces de invitados, si se conservan, siguen limitados al caso y no crean privilegios de cuenta general.

Para recuperación: respuesta uniforme exista o no la cuenta, control de frecuencia, token aleatorio almacenado como hash, vencimiento corto configurable, consumo atómico de un solo uso y URL canónica. Propuesta inicial: 30 minutos, revisable según operación. Cambiar contraseña e invalidar sesiones en una misma operación lógica; notificar el cambio y no iniciar sesión automáticamente. Una nueva solicitud invalida tokens previos; el ejecutor omite mensajes vencidos o revocados.

Aplicar MFA al proveedor y a administradores antes de uso productivo sensible, con recuperación documentada. Mantener una vía operativa de emergencia por CLI, controlada y auditada. Las pruebas deben cubrir suspensión, eliminación de una membresía, cambios de rol, sesiones existentes y doble uso concurrente de tokens. El flujo de recuperación propuesto se apoya en [OWASP Forgot Password](https://cheatsheetseries.owasp.org/cheatsheets/Forgot_Password_Cheat_Sheet.html).

## Experiencia de gestión

| Área | Pantallas y funciones |
| --- | --- |
| Oferente | Formularios disponibles, nuevo caso, mis casos, pendientes, historial visible, perfil y documentos propios |
| Administrador | Resumen, casos de todos los formularios, filtros por tipo/estado/usuario, usuarios internos y oferentes, auditoría y notificaciones |
| Proveedor | Configuración de instalación, publicación del catálogo, capacidades, versiones y soporte auditado |

Conservar la marca actual como configuración inicial, con identidad del cliente y atribución del proveedor definidas. Separar textos del producto de las preguntas del PDF. Configurar idioma, fechas y moneda sin modificar valores canónicos. Para móvil, dar prioridad a tarjetas de casos y acciones visibles; mantener una vista de tabla para trabajo administrativo.

La firma y la aprobación serán pasos del flujo, no obligaciones de todos los formularios. El historial del oferente mostrará eventos propios comprensibles, sin IP, secretos, errores internos, notas privadas o datos de otras personas. Adjuntos, comentarios, responsables, vencimientos y exportación de todos los resultados filtrados son siguientes incrementos, sujetos a permisos y cuotas.

## Capacidades y límites contratados

Preparar `entitlements` aunque al inicio el proveedor configure sus valores manualmente. Distinguir: tipos de formulario activos, usuarios activos, casos por período, almacenamiento, adjuntos y notificaciones. Propuesta de cómputo: un tipo de formulario activo consume una unidad; publicar otra versión del mismo tipo no consume otra unidad. Un caso presentado no es un formulario del catálogo.

El proveedor controla estos valores; el administrador del cliente no puede elevarlos. Cuando se apliquen límites, la creación/publicación debe comprobarlos transaccionalmente para evitar superar la cuota con solicitudes simultáneas. Una reducción del contrato no borra casos ni versiones históricas: conserva lectura/descarga y bloquea únicamente las acciones excedentes que se definan. Los valores comerciales, período de cómputo, excedentes y tratamiento de usuarios suspendidos requieren definición del negocio.

## Fases de implementación y criterios de salida

| Fase | Resultado | Dependencias | Criterio de aceptación |
| --- | --- | --- | --- |
| 0 Base confiable | Mejoras de la primera etapa, instrucciones coherentes y recuperación comprobable | Auditoría actual | Backup verificable, restauración aislada y regresión M17 aprobada |
| 1 Identidad y organización | Usuarios, membresías, roles, propiedad y administración de cuentas | Fase 0 y diseño de migración | Administrador limita su ámbito; oferente gestiona únicamente casos propios; suspensión y cambios de rol invalidan acceso |
| 2 Correo y recuperación | SMTP, outbox, plantillas, invitaciones y recuperación de contraseña | Fase 1 y ejecutor programado | Caídas SMTP no pierden casos; tokens vencidos/usados fallan; trabajos recuperables y resultados auditados |
| 3 Catálogo y motor común | Versiones, publicación del proveedor, reglas y flujos por formulario | Contrato versionado desde fase 0, permisos de fase 1 | M17 y un segundo formulario coexisten; publicar v2 no altera expedientes v1; el segundo puede finalizar sin firma |
| 4 Gestión ampliada | Paneles por rol, asignaciones, historial filtrado, adjuntos y exportaciones según alcance | Fases 1–3 | Pruebas de propiedad, cuotas, archivos y filtros; experiencia móvil verificada |
| 5 Piloto operativo | Instalación de cliente, observabilidad, backups externos y soporte | Fases 0–3; funciones de fase 4 contratadas | Migración ensayada, recuperación medida, envío real verificado y aceptación del cliente |
| 6 Evolución comercial | Límites automatizados, consola central, constructor e integración avanzada | Evidencia del piloto y contratos | Cada capacidad tiene aislamiento, medición, permisos y pruebas de actualización |

La primera versión comercial requiere como mínimo fases 0–3 y la validación de la fase 5. La fase 4 se ajusta al proceso del cliente, sin posponer una función indispensable para su formulario. No se asignan semanas sin conocer equipo, segundo PDF, usuarios concurrentes, volumen, soporte e infraestructura disponible. Cada fase debe desglosarse en tickets estimables al cerrar su contrato técnico.

## Migración desde M17

1. Identificar release y almacenamiento de origen; ensayar sobre una copia privada. Guardar respaldo verificable de base, documentos y claves, y registrar conteos y hashes.
2. Crear organización y M17 v1 con hashes de los artefactos actuales. Migrar referencias y metadatos sin recalcular ni modificar respuestas concluidas.
3. Mapear oficiales existentes a usuarios del cliente con privilegios explícitos. Crear la cuenta proveedor por una vía separada; no convertir al primer oficial automáticamente en proveedor.
4. Conservar IDs de casos y actores históricos. Los tokens del solicitante siguen siendo identidades de acceso históricas; una cuenta nueva no hereda casos por un email coincidente. La vinculación requiere verificación e invitación o asignación administrativa auditada.
5. Añadir relaciones y adaptar restricciones mediante nuevas migraciones. No editar migraciones ya aplicadas. Si una tabla SQLite necesita reconstrucción, ensayar copia de restricciones, índices, triggers y claves, con comprobación de integridad.
6. Introducir rutas nuevas con compatibilidad temporal para enlaces/casos M17. Verificar documentos finales byte a byte, hashes, estados, auditoría y acceso revocado. Las claves existentes requieren estrategia de conservación/rotación que mantenga los tokens válidos previstos.
7. Desplegar por una ventana controlada. Distinguir rollback de código de restauración de datos: tras nuevas escrituras, restaurar el backup pierde esas escrituras. Mantener compatibilidad entre versiones durante la transición o diseñar una migración correctiva; no prometer rollback automático de toda la transformación.

## Plan de skills

Las cinco guías locales actuales son archivos Markdown con títulos `SKILL`, útiles como instrucciones del proyecto. No son todavía paquetes con `SKILL.md` y metadatos de activación. La propuesta es convertirlas o sustituirlas por skills de alcance explícito después de cerrar la arquitectura, usando `skill-creator`. En esta auditoría no se instalaron ni generaron skills ejecutables.

| Skill propuesta | Base y responsabilidad | Evidencia obligatoria al usarla |
| --- | --- | --- |
| `forms-platform-architecture` | Evolucionar `arch-orange-sandbox.md`: módulos, organización, configuración, contratos y decisiones de infraestructura | Diagrama, límites entre módulos, decisión documentada y compatibilidad del entorno |
| `forms-identity-access` | Evolucionar `sec-php-hardening.md`: usuarios, roles, propiedad, recuperación, MFA y redacción | Matriz de permisos y pruebas negativas por rol, recurso y organización |
| `forms-data-migrations` | Evolucionar `db-sqlite-locking.md`: migraciones, concurrencia, cuotas y fijación de versiones | Ensayo sobre copia, integridad, checksums, preservación de PDFs y reversión definida |
| `forms-pdf-onboarding` | Extraer de `pdf-tcpdf-react-ui.md` la digitalización, esquema, reglas, mapeo y anexos | Trazabilidad PDF–campos, casos límite, páginas renderizadas y revisión del cliente |
| `forms-portal-ui` | Separar interfaz del PDF: navegación por rol, renderer, móvil, accesibilidad y marca | Flujos desktop/móvil y estados de carga, error, conflicto, teclado y sesión vencida |
| `forms-notifications` | Nueva: SMTP, plantillas, outbox, reintentos y recuperación tras fallo | Captura local de correo, plantillas seguras, deduplicación y fallos simulados |
| `forms-release-operations` | Sustituir instrucciones antiguas de `ops-sandbox-deploy.md`: paquete, instalación, secretos, backup y observabilidad | Manifest verificado, restauración ensayada, salud del entorno y release identificable |
| `forms-platform-qa` | Nueva: verificación conjunta y auditoría posterior a cada incremento | Matriz requisito–prueba, regresión M17, segundo formulario, límites y aislamiento |

Cada paquete debe incluir `SKILL.md` con propósito y disparadores, entradas requeridas, instrucciones breves, límites de alcance y criterios de salida. Añadir `references/` para contratos y ejemplos; `scripts/` solo para comprobaciones repetibles y `assets/` para fixtures sintéticas. Evitar duplicar reglas entre skills: la autorización tiene una fuente y la publicación de formularios otra.

Orden de preparación: arquitectura y datos → identidad → notificaciones y digitalización → interfaz → operación y QA. Vincularlas a las fases correspondientes; el proyecto debe tener un índice claro de instrucciones y referencias. Corregir primero las restricciones antiguas de correo y `lab.py` para que no contradigan el producto actual. Las skills guían el trabajo del equipo; los controles efectivos deben quedar implementados en la aplicación y sus pruebas.

## Verificación de la plataforma

- **Autorización:** dos oferentes, dos organizaciones sintéticas y cada rol; intentar acceder por URL/API a casos, archivos, historial, filtros y exportaciones ajenos. Probar cambios de rol y suspensión durante una sesión activa.
- **Formularios:** dos tipos distintos, dos versiones publicadas, condiciones, campos opcionales, tablas, datos largos y cero/false; rechazo de configuración no soportada y de cambios sobre versiones publicadas.
- **Proceso:** autosave concurrente, lock vencido, revisión, devolución, cierre con/sin firma, doble clic y reintentos; no duplicar casos ni finalizar con otra versión de respuestas.
- **Correo y cuentas:** caída del transporte, caída del ejecutor, resultado incierto, reintentos, tokens expirados/revocados, consumo concurrente y ausencia de secretos en logs.
- **Documentos:** autorización, integridad, anexos, descarga y adjuntos peligrosos cuando se implemente carga; almacenamiento privado y límites de tamaño.
- **Operación:** instalar y actualizar una copia del cliente, restaurar base/documentos/configuración, medir recuperación, espacio y carga prevista; validar cabeceras HTTPS, proceso PHP y programación del ejecutor.
- **Producto:** recorrido de administrador y oferente, móvil/teclado, estados vacíos y errores, notificaciones coherentes y aceptación del segundo formulario.

La cobertura actual de M17 es una base de regresión, no sustituye estas pruebas nuevas. El piloto debe registrar tiempos de recuperación (RTO), pérdida de datos máxima aceptable (RPO), latencias y concurrencia esperada con valores acordados, evitando declarar capacidad sin medirla.

## Decisiones pendientes para iniciar implementación

Quedan por definir el segundo PDF piloto y su flujo; cantidad esperada de usuarios/casos; disponibilidad de cron o ejecutor; servicio SMTP y remitente; invitación frente a registro abierto; necesidad de adjuntos/asignaciones desde el MVP; idiomas y retención. Ninguna de estas decisiones impide ejecutar las correcciones de la primera etapa ni preparar los contratos comunes.

Para integración en plataformas de clientes, comenzar con enlaces bajo su dominio/subruta. Una API externa con credenciales acotadas, webhooks firmados con reintentos y SSO puede añadirse después. El sitio actual bloquea enmarcado donde aplica su cabecera de seguridad; incorporar iframe requiere un diseño deliberado de orígenes, cookies y autorización, no desactivar globalmente esa protección.
