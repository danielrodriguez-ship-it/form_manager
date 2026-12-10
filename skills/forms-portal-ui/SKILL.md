---
name: forms-portal-ui
description: Modificar navegación, formularios y experiencia por rol en el frontend React de esta plataforma.
---

# forms-portal-ui

Consultar [FRONTEND](../../docs/FRONTEND.md) y el estado de [FASE-0](../../docs/FASE-0.md).

- Preservar marca, autoguardado, resolución de conflictos, control por pestaña y datos pendientes al caducar la sesión.
- Obtener configuración pública de /session; usar BASE_URL y apiUrl para rutas. Locale de formato no implica traducción de preguntas ni valores canónicos.
- Cargar el esquema del caso mediante application_id, no el formulario más reciente del catálogo.
- Mantener permisos efectivos en backend. Reflejar capacidades disponibles sin mostrar funciones futuras como operativas.
- Probar escritorio/móvil, teclado, errores de campo, bloqueos, firma y pérdida de conexión sobre el build con CSP.
- Mientras solo exista M17, reconocer sus adaptaciones específicas; no anunciar un renderer universal.
