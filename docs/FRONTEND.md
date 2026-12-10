> Estado posterior: [FASE-1](FASE-1.md) incorpora cuentas, roles, propiedad y gestión de usuarios. Las referencias inferiores a estas funciones como pendientes corresponden al estado anterior.

> Actualización de plataforma: consultar [FASE-0](FASE-0.md) para configuración por instalación, contrato versionado, auditoría y verificación. Las referencias a pasos históricos describen el flujo M17 original.

# Interfaz M17 — Paso 4

React, TypeScript, Vite y Tailwind, con iconos locales Lucide y firma mediante
react-signature-canvas. Toda la interfaz, navegación, validación y avisos están
en inglés. Las preguntas, ayudas y declaración originales se obtienen del esquema
sin modificar sus textos ni los valores enviados al backend.
No se cargan fuentes, scripts ni servicios de analítica de terceros.

## Diseño empresarial

Se mantienen los colores del proyecto: naranja `#b84a24`, azul oscuro `#202b3a`,
fondo `#f7f7f4`, bordes `#e2e5e5` y colores semánticos existentes. `styles.css`
centraliza los roles de color, tipografía y radios. La interfaz usa sans-serif,
títulos de 20 px, escala de espaciado de 4/8 px y monospace para referencias,
fechas y métricas. Las superficies se separan por bordes, sin sombras ni desenfoque.

El dashboard presenta métricas reales en una franja compacta, tabla con encabezado
fijo, búsqueda, filtros, selección por página y exportación CSV de filas elegidas.
El CSV neutraliza valores que una hoja de cálculo podría interpretar como fórmulas.
La selección se vacía al cambiar filtros, página o actualizar el listado. La tabla
mantiene sus columnas en móvil mediante desplazamiento horizontal dentro del panel.

La navegación lateral se puede plegar en escritorio. En móvil, el menú controla
el foco, permite cerrar con Escape y deja el contenido de fondo inactivo. Los
controles tienen foco visible de 2 px; las cargas de tabla usan cinco filas
esqueleto con la misma altura que los registros. Los errores de campo devueltos
por la API se muestran en inglés junto al control, con `aria-invalid` y
`aria-describedby`. `errors.ts` traduce mensajes para presentación y ofrece
respuestas de respaldo en inglés sin cambiar el contrato PHP ni su autorización.

## Recorrido

1. El Oficial ingresa con su cuenta y crea una solicitud con nombre y correo.
2. Copia el enlace privado para compartirlo con el Solicitante. No se envía correo.
3. Ambos pueden completar las ocho secciones; solo una pestaña edita a la vez.
4. El Oficial revisa y marca la solicitud lista cuando la completitud llega a 100%.
5. El Solicitante revisa las respuestas, acepta la declaración, dibuja su firma
   y confirma el cierre. El servidor genera el PDF sobre el M17 original.
6. Ambos pueden descargar el PDF final. El Oficial puede consultar el historial.

El Oficial puede reabrir una solicitud lista antes de firmarse. Una solicitud
completada permanece inmutable. El progreso considera q1–q23; la declaración y
firma q24 son un paso separado. Un arreglo vacío significa una respuesta explícita
sin registros. El Solicitante principal siempre debe existir.

## Guardado y edición compartida

- Autoguardado 1,5 segundos después del último cambio. Las escrituras se serializan;
  las revisiones por pregunta conservan cambios realizados durante otra petición.
- El servidor decide la completitud, normaliza campos condicionales y valida fechas.
- Cada documento genera su identificador de edición con Web Crypto. No se comparte
  entre pestañas ni se guarda en localStorage/sessionStorage.
- Bloqueo de 120 segundos, renovado cada 30 segundos mientras la pestaña esté visible.
  Al volver a una pestaña se consulta/renueva; la caducidad impide escribir sin lock.
- Las vistas de lectura se actualizan cada 30 segundos. «Activar edición» permite
  solicitar un bloqueo disponible, siempre cargando la versión actual del servidor.
- Un fallo de red, sesión o conflicto detiene la edición y conserva el borrador
  pendiente en memoria. Se ofrece descargarlo como JSON y descartar/recargar tras
  confirmación. No se reenvían automáticamente datos sobre una versión desconocida.
- «Guardar y salir» espera el guardado, libera el bloqueo y cierra la sesión.
  Navegar con cambios pendientes requiere guardar o descartarlos; cerrar/recargar
  la pestaña muestra el aviso nativo del navegador. El borrador no sobrevive al cierre.
- La firma se conserva al cambiar el tamaño de la pantalla. No se autoguarda; se
  envía únicamente al confirmar. Cambiar de sección con firma pendiente pide descartarla.

La aplicación no adjunta documentos de soporte. Las instrucciones originales
sobre estos documentos permanecen visibles para su entrega por el canal del Oficial.

## Compilación y pruebas locales

Desde `frontend/`:

```powershell
npm ci
npm run build
npx playwright install chromium
npm run test:e2e
```

El build genera `app/public/index.html` y `app/public/assets/` con base
`/sandbox/m17/`. `emptyOutDir: false` conserva `.htaccess` y el router PHP. Las rutas
usan `createHashRouter` (`#/login`, `#/applications/<id>`, `#/apply/<token>`) y la API
se llama con `apiUrl()` (`api/index.php?r=`), así que no hace falta rewrite. El build
inyecta la CSP como `<meta>`; en desarrollo no, porque Vite necesita scripts inline. El
empaquetado del Paso 5 deberá excluir assets viejos en una copia de preparación.

Las pruebas E2E necesitan PHP 8.3, sus extensiones del backend y `.venv` creada
según el README. `tests/browser_server.py` prepara almacenamiento temporal privado,
una cuenta sintética con contraseña aleatoria y PHP en loopback 8123. Vite sirve
HTTPS local en 5173 con certificado de desarrollo; Chromium acepta solo para la
prueba ese certificado y usa las cookies Secure reales. No hay bypass de login.
No usar `M17_TEST_SERVER` ni el certificado de desarrollo en producción.

La suite recorre login, creación, enlace, autoguardado y recarga, bloqueo entre
roles y pestañas, campos condicionales, revisión/reapertura, firma, PDF, historial,
búsqueda, vista móvil y persistencia de cambios ante desconexión. Para completar
las 23 preguntas extensas se carga una fixture sintética mediante la API real.
La entrada de datos, firma y navegación se prueban desde el navegador.

Capturas y PDF sintético: `tmp/browser-checks/` (excluido del despliegue).
Estas pruebas no acreditan la configuración de Apache, PHP-FPM, ACL o TLS del VPS.
