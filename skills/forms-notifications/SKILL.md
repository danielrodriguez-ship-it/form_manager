---
name: forms-notifications
description: Implementar SMTP, plantillas y la bandeja de salida de notificaciones de la plataforma.
---

# forms-notifications

El servicio todavía no está implementado en fase 0. Seguir [SMTP y usuarios en el plan](../../docs/PLAN-PLATAFORMA-FORMULARIOS.md); la prohibición antigua de SMTP fue sustituida por el nuevo alcance.

- Grabar evento y trabajo de notificación en la misma transacción; enviar fuera de ella mediante un ejecutor programado cuya disponibilidad se haya comprobado.
- Reclamar trabajos atómicamente con una reserva que expire; reintentos acotados y claves de deduplicación por evento/destinatario/propósito.
- SMTP aceptado no significa entregado. Contemplar resultado incierto tras una caída; no prometer exactamente una entrega.
- Fijar plantilla y variables permitidas al encolar; escapar HTML, producir texto plano y excluir respuestas sensibles por defecto.
- Configurar TLS y secretos fuera del código y de logs. No devolver credenciales al frontend.
- Las pruebas usan un receptor local y datos sintéticos. Habilitar envíos reales solo dentro del alcance autorizado y con destinatarios definidos.
