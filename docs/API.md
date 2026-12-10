> Estado posterior: [FASE-1](FASE-1.md) incorpora cuentas, roles, propiedad y gestión de usuarios. Las referencias inferiores a estas funciones como pendientes corresponden al estado anterior.

> Actualización de plataforma: consultar [FASE-0](FASE-0.md) para configuración por instalación, contrato versionado, auditoría y verificación. Las referencias a pasos históricos describen el flujo M17 original.

# Contrato API M17 — Pasos 3 y 4

Base: `/sandbox/m17/api`. Respuestas JSON UTF-8, salvo descarga PDF.
Cada ruta `/x` se puede pedir de dos formas equivalentes: `/sandbox/m17/api/x` (requiere el
rewrite de `.htaccess`) o `/sandbox/m17/api/index.php?r=/x` (front controller, sin rewrite).
El frontend usa la segunda porque el sandbox tiene `AllowOverride None`. `r` debe cumplir
`^/[A-Za-z0-9/_-]{1,200}$`; cualquier otro valor da 404. El resto de la query va detrás
(`index.php?r=/applications&q=ana`).
No hay SMTP ni credenciales predeterminadas. No se despliega al ejecutar pruebas.

## Configuración del proceso PHP

| Variable | Valor |
| --- | --- |
| `CCA_STORAGE` | Directorio privado existente y escribible fuera de `app/public` |
| `APP_AUTH_KEY` | Secreto aleatorio de al menos 32 bytes; por ejemplo, 64 caracteres hex aleatorios |
| `APP_URL` | URL HTTPS canónica completa terminada en `/sandbox/m17`, sin barra final |

`Config::env()` lee primero el entorno del proceso (pruebas) y después `<app>/.env`,
fuera de `public/`. En el sandbox se usa `.env` (ver `deploy/README.md`).
`M17_TRUSTED_PROXY` (opcional) es la IP exacta del proxy TLS cuyas cabeceras
`X-Forwarded-Proto/For` se aceptan; vacío = ninguno.
Resguardar APP_AUTH_KEY junto con el almacenamiento: perderla impide validar y
recuperar los enlaces existentes. No cambiarla como parte de un despliegue rutinario.

Instalación local de dependencias: `composer install --no-dev --prefer-dist
--working-dir=app`. Migración: `php app/bin/migrate.php`. La segunda migración
añade cifrado de enlaces y límites de autenticación sin reescribir la primera.

`php app/bin/admin.php` recibe por stdin un objeto JSON con `email`, `password`
(12–72 bytes), `role` obligatorio (`ADMIN`, `PROVIDER` u `OFFERER`) y `name` opcional;
sin rol la operación falla. No acepta contraseñas en argumentos. Para cambiar una
contraseña, usar `php app/bin/admin.php --reset-password` (solo `email` y `password`):
incrementa `auth_version` e invalida las sesiones de la cuenta. No incluir un archivo
de credenciales en el repositorio. Desde la migración 007, una fila de credencial sin
rol y activación explícitos queda como OFFERER suspendido.

## Sesión y CSRF

1. `GET /session` devuelve `actor` (o null) y `csrf_token`.
2. Toda petición POST/PATCH/DELETE lleva `X-CSRF-Token`, incluso login e intercambio.
3. Los cuerpos JSON llevan `Content-Type: application/json`.
4. Después de autenticar se regeneran sesión y CSRF; usar el nuevo token devuelto.
5. `credentials: 'same-origin'` en fetch. No guardar tokens de acceso en localStorage.

Cookie `M17SESSION`: HttpOnly, Secure, SameSite=Lax, path `/sandbox/m17`.
Expira por 2 horas de inactividad o 8 horas desde autenticación. Se comprueba
`auth_version` o la vigencia/revocación del token en cada petición autenticada.
Una sesión tiene un solo rol; abrir un enlace de Solicitante en el navegador del
Oficial sustituye ese rol. Para operar ambos a la vez, usar perfiles/navegadores distintos.

HTTPS es obligatorio. No se confía en `X-Forwarded-Proto` enviado por el cliente;
si el VPS termina TLS en otro proxy, se configurará la señal HTTPS de PHP en el
servidor confiable. Las pruebas permiten HTTP solo en PHP cli-server, loopback y
con `M17_TEST_SERVER=1`; esa variable no se utiliza en producción.

La autenticación permite hasta 10 intentos por identidad y 60 por IP durante
15 minutos. Los buckets se guardan como HMAC; no almacenan correo ni IP en claro.

## Endpoints

| Método y ruta | Actor | Cuerpo / comportamiento |
| --- | --- | --- |
| GET `/session` | Cualquiera | Estado de sesión y CSRF |
| POST `/auth/login` | Cualquiera | `email`, `password` |
| POST `/auth/exchange` | Cualquiera | `token` del enlace `/#/apply/{token}` |
| POST `/auth/logout` | Cualquiera | Invalida sesión actual y devuelve nuevo CSRF |
| GET `/schema` | Autenticado | Esquema completo de las preguntas |
| GET `/applications?offset=0&q=&status=` | Oficial | 50 resultados, total filtrado y contadores globales por estado |
| POST `/applications` | Oficial | `applicant_name`, `applicant_email`; devuelve solicitud y URL completa |
| GET `/applications/{id}` | Oficial o Solicitante autorizado | Datos, completitud, versión, bloqueo y disponibilidad de PDF |
| PATCH `/applications/{id}` | Ambos, con lock propio | `version`, `form_data`; solo `IN_PROGRESS` |
| POST `/applications/{id}/lock` | Ambos | Adquiere o renueva lock; header `X-Edit-Session` obligatorio |
| DELETE `/applications/{id}/lock` | Dueño del lock | Libera el lock de esa pestaña |
| POST `/applications/{id}/ready` | Oficial con lock | `version`; comprueba completitud y pasa a `READY_TO_SIGN` |
| POST `/applications/{id}/reopen` | Oficial | `version`; pasa de READY a IN_PROGRESS |
| POST `/applications/{id}/sign` | Firmante | `version`, `accepted: true`, `signature_png_base64`. Con propietario: solo esa cuenta OFFERER; sin propietario: titular de un enlace vigente. 403 en otro caso |
| POST `/applications/{id}/link` | Oficial | `{}` recupera enlace vigente; `{"rotate":true}` revoca anteriores y genera otro |
| GET `/applications/{id}/audit?after=0` | ADMIN / OFFERER propietario | Hasta 100 entradas en orden de id; usar último id como cursor. ADMIN recibe además `ownership` (reasignaciones); OFFERER recibe la vista reducida |
| GET `/applications/{id}/pdf` | Ambos autorizados | Solo COMPLETED, SHA-256 verificado, descarga attachment |

Cada enlace dura 30 días. Recuperar uno vigente no cambia su vencimiento; rotar
o regenerar uno vencido produce otro de 30 días. Rotar invalida las sesiones
basadas en el token anterior. No mostrar el token en el listado general.
El enlace es `/sandbox/m17/#/apply/{token}`: el token va en el fragmento, que el navegador
nunca envía al servidor, así que no aparece en los logs de Apache. La interfaz lo retira
de la barra de direcciones al completar el intercambio.

El listado acepta `q` (nombre, correo o referencia; máximo 254 caracteres) y
`status` vacío o uno de `IN_PROGRESS`, `READY_TO_SIGN`, `COMPLETED`. `%` y `_`
se buscan literalmente. Devuelve `{items, total, counts}`; `total` respeta los
filtros y `counts` incluye todas las solicitudes, sin filtros. El orden es
`updated_at DESC, id DESC` y la página tiene hasta 50 resultados.

## Edición, guardado y estados

`lock.actor` devuelve solo el rol (`OFFICER`/`APPLICANT`) y `lock.ttl_seconds` el tiempo
restante; el cliente calcula el vencimiento con su reloj local más ese TTL, no con
`expires_at`, para no depender del desfase de reloj. Los errores de validación devuelven
`details.field` con la ruta `form_data.qN...`.

Generar un identificador aleatorio por pestaña (32–128 caracteres alfanuméricos,
guion o guion bajo) y enviarlo como `X-Edit-Session` en lock, PATCH y ready.
El servidor combina ese identificador con un nonce de sesión y lo guarda como
HMAC. Otra pestaña del mismo usuario no hereda el bloqueo.

El lock vence a los 120 segundos. Enviar heartbeat cada 30 segundos mientras la
pestaña esté activa. Usar `fetch(..., {keepalive:true})` con DELETE y CSRF al salir;
el vencimiento cubre cierres donde el navegador no logra enviar la petición.
Cada adquisición y cada escritura se comprueban dentro de `BEGIN IMMEDIATE`.
Un heartbeat no cambia la versión de las respuestas. Un PATCH con versión antigua
o sin lock vigente devuelve 409. Ante 409, detener autoguardado y conservar el
borrador local para que el usuario pueda resolver el cambio sin sobrescribirlo.

PATCH reemplaza **cada pregunta enviada completa**; conserva las preguntas
omitidas. No es un merge profundo de filas. Ejemplo:

```json
{"version":2,"form_data":{"q6":{"a":true,"b":false},"q8":false}}
```

q24, estados, porcentaje, rutas PDF y metadatos de firma no son editables por
PATCH. Los campos condicionales que dejan de aplicar se limpian y se auditan.
La completitud se calcula sobre preguntas aplicables q1–q23; false y cero son
respuestas, null y texto vacío no. Una tabla vacía significa que no hay registros;
q1 exige al menos el solicitante principal. No se exige inventar fechas de fin
para empleos/visas vigentes. La aplicación valida formatos, no la veracidad de
las respuestas: el Oficial revisa antes de habilitar firma.

Límites técnicos: 2 MiB por cuerpo y formulario acumulado, 50.000 caracteres por
texto, 200 filas por tabla. Son límites de recursos, distintos a los umbrales de
impresión; superar el espacio visual genera anexos y nunca corta información.

## Firma y PDF

La firma PNG se valida, se rechazan imágenes vacías y se recodifica con GD.
No se aceptan URLs remotas, rutas de archivo ni SVG. Nombre, IP, user-agent y
fecha los establece el servidor; el nombre viene del solicitante principal.

En una transacción se comprueban estado y versión, se genera el PDF en una ruta
temporal privada, se renombra al destino final aleatorio, se guarda el hash y se
registra la firma. Un error revierte la base y elimina los archivos de ese intento.
Un corte del proceso entre filesystem y commit puede dejar un archivo huérfano
privado; nunca se sirve sin un registro COMPLETED. Su limpieza operativa debe
comparar referencias antes de borrar, sin tocar PDFs asociados.

COMPLETED no permite editar, reabrir ni volver a firmar. Se permite gestionar el
acceso y registrar descargas sin modificar los datos/documento completados.
No hay endpoint de borrado de solicitudes ni de modificación de auditoría.

## Errores

401: sesión/credenciales/enlace inválidos. 403: CSRF, actor o estado no permitido.
404: recurso inexistente o perteneciente a otro Solicitante. 409: conflicto de
lock/versión o integridad PDF. 413: tamaño excesivo. 415: Content-Type incorrecto.
422: datos inválidos o preparación incompleta. 429: límite de autenticación.
503 con Retry-After: SQLite ocupado, o escritura rechazada durante mantenimiento (`CCA_STORAGE/MAINTENANCE`, Retry-After 60; las lecturas GET siguen disponibles). Un error interno devuelve un identificador
de incidente, sin traza, SQL, credenciales ni datos privados en la respuesta.
