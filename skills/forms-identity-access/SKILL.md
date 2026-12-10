---
name: forms-identity-access
description: Implementar usuarios, autorización y auditoría de la plataforma de formularios sin ampliar permisos por omisión.
---

# forms-identity-access

Consultar [la matriz de roles y migración](../../docs/PLAN-PLATAFORMA-FORMULARIOS.md) y [los contratos actuales](../../docs/API.md).

- La [fase 1](../../docs/FASE-1.md) implementa PROVIDER/ADMIN/OFFERER con cuenta. OFFICER/APPLICANT se conservan como tipos de actor del flujo M17; no usarlos solos como permisos. El proveedor no tiene acceso implícito a casos.
- Comprobar acción, organización, propiedad y estado en servidor. Un rol desconocido debe denegarse; proteger también esquema, contadores, exportaciones, archivos e historial.
- Sin rol por omisión: credenciales nuevas nacen OFFERER suspendido (migración 007) y admin.php exige `role`. La propiedad solo cambia en IN_PROGRESS (trigger `case_owner_frozen`); con propietario firma únicamente esa cuenta. Un OFFERER con casos abiertos no cambia de rol sin reasignarlos.
- No asociar casos antiguos por coincidencia de email. Usar invitación/verificación o asignación administrativa auditada.
- Mantener sesiones Secure/HttpOnly, CSRF, invalidación y enlaces acotados. Recuperación usa tokens de propósito separado, hash, vencimiento y consumo atómico.
- Usar Security/Password para que el hash ficticio y los hashes nuevos tengan el mismo coste. Nunca generar un hash ficticio en cada login.
- Security/Audit no recibe contraseñas, URLs portadoras ni respuestas. Nuevos cambios de respuestas registran campos/presencia/filas; el historial antiguo permanece intacto.
- Probar denegación entre usuarios, roles desconocidos, revocación y ausencia de datos sensibles en eventos.
