---
name: forms-release-operations
description: Empaquetar, verificar respaldos y preparar despliegues de esta plataforma en el sandbox PHP.
---

# forms-release-operations

La fuente operativa es [deploy/README.md](../../deploy/README.md). No usar lab.py para M17: la guía antigua correspondía a otro contrato.

- tools/package.py ejecuta la verificación y empaqueta m17/ con RELEASE.json; desplegar también snapshot.py junto al instalador. No incluir .env, datos, PDFs generados ni node_modules.
- Publicar únicamente app/public. Confirmar usuario del pool PHP y permisos privados; no suponer que es www-data. No aplicar permisos 777 ni apertura recursiva del proyecto.
- snapshot.py crea/valida SQLite, documentos referenciados y configuración. SHA256SUMS no se incluye a sí mismo. restore-copy solo escribe una carpeta nueva y no cambia el servicio activo.
- Ensayar restauración y conservar claves de acceso junto al respaldo. Copias externas y retención requieren configuración operativa explícita.
- El instalador activa mantenimiento, migra la base en servicio con el código de staging, sustituye código y comprueba salud HTTP. El rollback de código exige que el destino conozca todas las migraciones aplicadas. Un fallo posterior no garantiza rollback automático; seguir el runbook.
- Las migraciones de una fase no cerrada no se dejan en app/schema: migrate.php aplica todos los archivos presentes. Usar wip/ hasta cerrar la fase.
- Distinguir pruebas locales de Apache, TLS, ACL y operación real. No presentar un ZIP generado como un despliegue realizado.
