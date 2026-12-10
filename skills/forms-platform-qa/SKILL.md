---
name: forms-platform-qa
description: Verificar incrementos y realizar auditoría posterior de la plataforma de formularios.
---

# forms-platform-qa

Usar [tools/verify.py](../../tools/verify.py), los tests existentes y [FASE-0](../../docs/FASE-0.md).

- Ejecutar python tools/verify.py --alternate-path para comprobar PHP, API, migración/backup, build y navegador en ruta original y alternativa.
- Usar bases y credenciales sintéticas privadas; no ejecutar las pruebas contra almacenamiento de producción. Los tests de navegador usan HTTPS local y servidor PHP aislado.
- Comprobar invariantes del cambio: permisos negativos, versión fijada, datos históricos, recuperación e integridad. No sustituirlos por tests que comparen fragmentos del código.
- Al empaquetar, distinguir verificación completa de --skip-tests. RELEASE.json debe declarar cuál ocurrió.
- Hacer una revisión posterior separada: leer diferencias, contrastar requisitos y registrar resultados/limitaciones. No atribuir pruebas de VPS o SMTP a un resultado local.
