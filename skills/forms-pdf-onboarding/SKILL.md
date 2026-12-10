---
name: forms-pdf-onboarding
description: Digitalizar PDFs del cliente como paquetes versionados de formularios y verificar sus documentos de salida.
---

# forms-pdf-onboarding

Seguir el flujo de incorporación del [plan](../../docs/PLAN-PLATAFORMA-FORMULARIOS.md). M17 v1 es el primer adaptador y debe permanecer estable.

- Inventariar preguntas, tablas, condiciones, firma y salida antes de generar el esquema. No inferir restricciones de datos a partir del ancho visual de una celda.
- Versionar PDF fuente, esquema, presentación, reglas, layout y plantilla con hashes. Revisar el significado de fechas, monedas, null, false y cero.
- Mantener respuesta completa: excedentes de texto/filas pasan a anexos. No truncar respuestas para encajarlas.
- Usar solo capacidades soportadas y reglas declarativas; no ejecutar código proporcionado por el cliente.
- Renderizar y revisar páginas de salida y anexos con datos sintéticos, incluidas firmas y caracteres especiales. Los tests de texto no sustituyen la inspección visual.
- La firma dibujada actual no es una firma digital con certificado. Definir la modalidad y los firmantes por proceso.
