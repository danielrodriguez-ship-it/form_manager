# Formulario M17

Aplicación compartida entre Oficial y Solicitante para completar el M17 original.
Desarrollo local; destino: Ubuntu 24.04, Apache 2, PHP-FPM 8.3 y SQLite.
El VPS no necesita Node.js ni un servidor de base de datos externo.

## Estado actual

Las fases 0 y 1 de plataforma están implementadas localmente. Ver [cuentas, roles y propiedad](docs/FASE-1.md). Auditoría posterior y correcciones: [AUDITORIA-FASES-0-1](docs/AUDITORIA-FASES-0-1-2026-12-10.md). Ver [cambios, límites y verificación](docs/FASE-0.md), [plan](docs/PLAN-PLATAFORMA-FORMULARIOS.md) y [operación vigente](deploy/README.md).

M17 conserva su flujo original. Las cuentas por rol y la propiedad de expedientes están disponibles; catálogo y SMTP siguen pendientes. El contrato de ejecución está fijado en `app/forms/m17/v1`; `app/schema/m17.schema.json` conserva la referencia del generador.

```text
frontend/
  src/                    # React + TypeScript + Tailwind, Paso 4
  vite.config.ts          # base /sandbox/m17/, salida ../app/public/
app/
  public/                 # Única raíz pública de Apache
    .htaccess
    index.html            # Entrada del build de React
    api/index.php
  src/
    Controllers/
    Repositories/
    Middleware/
    Database/Connection.php
    Pdf/
  bin/migrate.php         # Solo CLI
  schema/
    m17.schema.json
    m17.layout.json        # Coordenadas de las 24 preguntas
    001_init.sql
    002_auth.sql
  resources/              # PDF fuente y plantilla normalizada, fuera de public
  composer.json
  composer.lock
schema/                   # Preparación del paquete para lab.py en Paso 5
tools/generate_schema.py
tests/
```

## Esquema y datos

`app/schema/m17.schema.json` es JSON Schema Draft 2020-12 con anotaciones `x-*`
para las preguntas, ocho secciones, condiciones, capacidades visuales y metadatos.
Incluye los enunciados originales en inglés, subpreguntas, opciones e instrucciones.
El hash SHA-256 identifica el PDF analizado; no afirma que sea una versión normativa vigente.
Regeneración local: `python tools/generate_schema.py` (requiere el PDF fuente).

- Los borradores permiten campos ausentes o nulos; Sí/No sin responder se guarda
  como `null`, nunca como `false` por defecto. Cero y `false` son respuestas válidas.
- Las fechas se guardan como `YYYY-MM-DD` y los meses como `YYYY-MM`.
  El PDF muestra `DD/MM/YYYY` y `MM/YYYY`, respectivamente.
- Los importes AUD son cadenas decimales sin separadores de miles, para conservar
  céntimos sin redondeos de coma flotante. El backend comprobará fechas reales.
- Las tablas admiten más filas que las visibles. Los caracteres estimados se
  guardan en `x-pdf.estimatedCharacters`, no en `maxLength`: el excedente va a anexo.
- `form_data` guarda q1–q23. q24 describe `signature_meta` y se incorpora al modelo
  de lectura/PDF al firmar. El PATCH del Paso 3 deberá rechazar q24 y cualquier
  campo de firma; el endpoint ya lo rechaza. Firmar no modifica las respuestas congeladas.
- El correo del dashboard es metadato administrativo, no una pregunta del PDF.
- Las condiciones `x-activeWhen`, completitud y permisos son anotaciones que un
  validador JSON Schema genérico no ejecuta. El backend ya evalúa las condiciones,
  los campos aplicables y los permisos antes de habilitar `READY_TO_SIGN`.
  Las fechas de fin de trabajos y de cese de visas pueden quedar vacías si siguen
  vigentes; el primer solicitante y su nacimiento siempre son necesarios.
- Los requisitos documentales de q5, q10 y q22 se conservan como instrucciones.
  No se ha implementado un sistema de carga de evidencias.

## SQLite privado y migraciones

La ruta es exactamente `CCA_STORAGE/applications.sqlite`. `CCA_STORAGE` debe
existir, ser escribible por el proceso autorizado y estar fuera de `app/public/`.
No se incluye `.env`, base de datos ni documentos generados en el código público.
Los PDFs finales se almacenarán en `CCA_STORAGE/signed/`.

Ejemplo de desarrollo en PowerShell, usando un directorio privado del usuario:

```powershell
$m17Storage = Join-Path $env:LOCALAPPDATA 'M17/storage'
New-Item -ItemType Directory -Path $m17Storage -Force | Out-Null
$env:CCA_STORAGE = $m17Storage
php app/bin/migrate.php
```

Antes de utilizar el backend, ejecutar localmente `composer install --no-dev
--prefer-dist --working-dir=app`. PHP requiere también `mbstring`, `gd`, `openssl`
y `curl`. Las versiones de TCPDF y FPDI se fijan mediante `composer.lock`;
`app/vendor/` deberá incluirse en el ZIP para evitar instalaciones en el VPS.

El ejecutor usa `BEGIN IMMEDIATE`, registra versión y checksum en
`schema_migrations`, revierte el lote si falla y puede repetirse. No editar una
migración aplicada: añadir una nueva numerada. No se crean oficiales predeterminados.
La conexión activa WAL, claves foráneas, espera de 5000 ms y triggers recursivos.
Requiere PHP 8.3 con `pdo_sqlite` y SQLite >= 3.37 con funciones JSON.

Las cuatro tablas de negocio son `admins`, `applications`, `access_tokens` y
`audit_logs`. Se añade `auth_throttles` para limitar intentos de autenticación.
Además de los campos pedidos se incluyen:

- `version`: permitirá rechazar escrituras con una versión antigua.
- `lock_owner_hash`: identifica la posesión del lock por sesión/pestaña, evitando
  que dos pestañas del mismo actor editen simultáneamente.
- `final_pdf_sha256`: permite comprobar la integridad del archivo final.
- Fechas de creación e índices para dashboard, tokens e historial.

Los triggers restringen transiciones, congelan respuestas cuando están listas,
impiden actualizar/borrar solicitudes completadas y hacen el historial de solo
inserción. El backend verifica actor, sesión, token, CSRF, titularidad/vigencia
del lock, versión y condiciones de firma. Respuesta y auditoría se guardan en la
misma transacción. La descarga verifica el hash del archivo privado.

Los tokens se validan con HMAC-SHA256. Para volver a copiar un enlace existente,
se almacena su copia cifrada con AES-256-GCM y una clave derivada de APP_AUTH_KEY.
Nunca se almacena el token en texto plano ni se incluye en el historial.

## Apache y compilación local

El alias `/sandbox/m17/` debe apuntar a `app/public/`, no a la raíz del repositorio.
La app funciona sin `.htaccess`, que es el caso del sandbox (`AllowOverride None`): el
frontend llama a `api/index.php?r=/ruta`, React usa rutas con `#` (`#/login`,
`#/applications/<id>`, `#/apply/<token>`) y la CSP va en un `<meta>` de `index.html`.
Si `AllowOverride` está habilitado, `.htaccess` añade además:

- `/api` y `/api/*` llegan a `api/index.php`, conservando URI y query string.
- Los archivos estáticos existentes se sirven directamente.
- Los assets inexistentes devuelven 404; las rutas de navegación llegan al SPA.
- Se bloquean dotfiles, archivos privados y otros puntos de entrada PHP.
- Cabeceras CSP con `frame-ancestors`, HSTS y caché `immutable` de los assets.

Vite tiene `emptyOutDir: false` para que un build no borre `.htaccess` ni `api/`.
El empaquetado final deberá limpiar exclusivamente los assets obsoletos de una
copia de preparación. Para instalar las versiones fijadas y compilar localmente:

```powershell
cd frontend
npm ci
npm run build
```

Las dependencias y Node.js son herramientas locales; no se transfieren al VPS.
El servidor necesita los archivos compilados y las dependencias PHP de `app/vendor/`.

## Pruebas locales de los Pasos 2 y 3

```powershell
php tests/database.php
python -m venv .venv
.venv/Scripts/python -m pip install -r tests/requirements.txt
.venv/Scripts/python -m unittest discover -s tests -p 'test_*.py' -v
```

Las pruebas PHP crean una base temporal fuera de la raíz pública y la eliminan
al terminar. Comprueban migraciones, estados, inmutabilidad, auditoría, claves
foráneas, escritores concurrentes y aislamiento del almacenamiento. Las pruebas
Python validan el esquema y recorren el backend HTTP real con un servidor PHP
temporal, una base aislada y credenciales sintéticas. Cubren CSRF, aislamiento,
locks, versiones, cambios de estado, firma, rollback por fallo de PDF, descarga,
alteraciones del archivo, tokens revocados/vencidos e invalidación de sesión.
También generan PDFs sintéticos con todas las filas y con anexos de texto largo.
Los ejemplos quedan en `tmp/api-checks/`, nunca dentro de `app/public/`.

La prueba HTTP local reenvía explícitamente cookies marcadas Secure; verifica los
atributos pero no reproduce la política HTTPS de un navegador. Las pruebas del
Paso 4 añaden Chromium sobre HTTPS local y verifican cookies Secure/HttpOnly,
dos sesiones, edición, firma y PDF. Apache, PHP-FPM, TLS y ACL del VPS requieren
la validación del Paso 5. No se ha desplegado.

## Motor PDF

TCPDF 6.11.4 y FPDI 2.6.10 importan las páginas originales como fondo vectorial.
La copia original permanece intacta. `tools/prepare_pdf.py` prepara localmente
una segunda copia con tabla de referencias clásica, compatible con el parser
libre de FPDI, y el mapa de 323 celdas. El servidor no necesita Python para PDFs.
Si se regenera esa copia, el script actualiza su checksum en `m17.layout.json`.

El generador mide el texto real con DejaVu Sans. Cuando una celda o el número de
filas desborda, referencia y reproduce la pregunta completa en anexos, incluyendo
todas sus filas. No recorta las respuestas. La firma permanece en la declaración.
La salida final es estática, sin campos editables; la firma es gráfica y auditada,
no una firma digital criptográfica con certificado. Cada archivo final tiene
un hash SHA-256 comprobado al descargar.

## Transferencia y VPS

Usar exclusivamente [deploy/README.md](deploy/README.md). El instalador vigente es `install.sh`, acompañado de `snapshot.py`; no usar `lab.py` para M17. Los resultados locales no acreditan despliegue en servidor.
