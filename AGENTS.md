# Instrucciones del proyecto

La conversación y las decisiones actuales del usuario prevalecen sobre las guías históricas.

- Leer `docs/FASE-0.md` y `docs/FASE-1.md` para saber qué está implementado y `docs/PLAN-PLATAFORMA-FORMULARIOS.md` para la evolución pendiente. Una instalación por cliente; el proveedor digitaliza PDFs y publica formularios.
- Preservar el flujo M17 y sus documentos existentes. El catálogo, usuarios con roles nuevos y SMTP se construyen por etapas; no están disponibles solo porque figuren en el plan.
- Usar las skills locales pertinentes en `skills/<nombre>/SKILL.md`: `forms-platform-architecture`, `forms-data-migrations`, `forms-identity-access`, `forms-pdf-onboarding`, `forms-portal-ui`, `forms-notifications`, `forms-release-operations`, `forms-platform-qa`.
- Código público: `app/public/`. Secretos, SQLite, documentos generados y snapshots permanecen fuera de esa raíz. No incorporar datos de clientes a fixtures ni artefactos de prueba.
- Los artefactos y adaptadores M17 v1 se verifican por hash y las migraciones aplicadas por checksum. No actualizar hashes para ocultar una modificación: crear una nueva versión cuando cambie el contrato.
- Mantener textos de interfaz en inglés y conversación/documentación del equipo en español. Conservar el branding inicial y los valores canónicos del PDF.
- Verificación local: `python tools/verify.py --alternate-path`, usando el Python de `.venv`. Registrar una auditoría posterior al cambio y distinguir resultados locales de validación en servidor.
- El despliegue vigente usa `deploy/install.sh` y `deploy/snapshot.py`, no `lab.py`. No desplegar por el mero hecho de preparar o verificar un paquete.
