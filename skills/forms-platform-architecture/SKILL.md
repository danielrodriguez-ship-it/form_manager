---
name: forms-platform-architecture
description: Diseñar o modificar el núcleo de esta plataforma PHP y React, sus contratos y configuración por cliente.
---

# forms-platform-architecture

Usar el plan en [docs/PLAN-PLATAFORMA-FORMULARIOS.md](../../docs/PLAN-PLATAFORMA-FORMULARIOS.md) y el estado implementado en [docs/FASE-0.md](../../docs/FASE-0.md).

- Una instalación por cliente; el proveedor digitaliza PDFs y publica versiones. Constructor y consola multicliente no están implementados.
- Mantener PHP/SQLite y React compilado localmente mientras no se cambie explícitamente la infraestructura. No suponer Node, Redis, PostgreSQL o sudo en el servidor.
- Separar versión de caso (concurrencia), versión de formulario (contrato) y release (código). No usar el esquema vigente global para reinterpretar casos históricos.
- La ruta backend deriva de APP_URL y la del build de M17_BASE_PATH. Deben coincidir; los secretos no se exponen en /session.
- Introducir capacidades solo cuando existan backend, permisos y pruebas. Los flags no sustituyen servicios.
- Documentar decisiones y compatibilidad al cambiar un módulo; conservar la regresión M17 y la marca inicial.
