# Trabajo en curso de fase 2 (no entregable)

Retirado de `app/` el 10 de diciembre de 2026 durante la auditoría posterior de fases 0 y 1 (hallazgo H3 de [la auditoría](../../docs/AUDITORIA-FASES-0-1-2026-12-10.md)).

`migrate.php` aplica todo `app/schema/NNN_*.sql`; dejar aquí el borrador evita que un paquete de fase 1 cree `password_resets` y `notification_outbox` en producción y fije su checksum antes de cerrar el diseño de la fase 2.

Al retomar la fase 2:

- Renumerar la migración al siguiente número libre (`007` ya lo usa `007_identity_hardening.sql`).
- Revisar antes de integrar: restricciones de `password_resets` (longitud de hash, estados), transición de estados de `notification_outbox`, y que el texto «30 minutes» de la plantilla coincida con el vencimiento real.
- Añadir pruebas y documentación de fase antes de volver a ubicar los archivos en `app/`.

Ninguno de estos archivos fue referenciado por código, pruebas ni documentación de fase.
