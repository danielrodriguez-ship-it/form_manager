---
name: forms-data-migrations
description: Crear y verificar migraciones SQLite, contratos publicados y concurrencia en esta plataforma.
---

# forms-data-migrations

Consultar [FASE-0](../../docs/FASE-0.md) para la asociación lateral de casos a M17 v1 y el ensayo de migración.

- No editar migraciones entregadas/aplicadas. Añadir una nueva numerada y mantener sus checksums independientes de CRLF/LF.
- Conservar WAL, foreign_keys, busy_timeout, BEGIN IMMEDIATE y control optimista. No hacer red, SMTP o render PDF dentro del bloqueo de escritura.
- application_forms fija el contrato sin modificar applications completadas. Respetar las restricciones de inmutabilidad y las referencias históricas.
- forms/m17/v1 y los adaptadores Versions/M17V1 están publicados por hash. Un cambio funcional necesita otra versión y un plan explícito para borradores; no regenerar hashes para silenciar un fallo.
- Ensayar migraciones con datos existentes, casos completados, auditoría y PDFs; comparar valores y hashes antes/después. Probar idempotencia y restricciones.
- Separar rollback de código de restauración de datos. Declarar qué versiones son compatibles; una restauración descarta escrituras posteriores.
