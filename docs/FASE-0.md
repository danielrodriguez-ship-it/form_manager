> Estado posterior: [FASE-1](FASE-1.md) incorpora cuentas, roles, propiedad y gestión de usuarios. Las referencias inferiores a estas funciones como pendientes corresponden al estado anterior.

# Base de plataforma implementada

Actualizado: 10 de diciembre de 2026. Cambios locales; no desplegados.

## Cambios

- Contrato `m17-v1` en `app/forms/m17/v1`, con esquema, layout, plantilla y hashes de adaptadores PHP. La migración 003 asocia casos existentes mediante `application_forms`, sin actualizar respuestas, auditoría ni PDFs completados. Los nuevos casos siguen siendo M17; el catálogo es posterior.
- Validación, esquema consultado por el editor y generación PDF usan el contrato asociado al caso. Alterar un artefacto publicado provoca un fallo de integridad. Los archivos antiguos de `app/schema` son referencias del generador, no el contrato usado en ejecución.
- Ruta backend derivada de `APP_URL`; build configurable mediante `M17_BASE_PATH` sin barra final. Ambas rutas deben coincidir. `/session` expone únicamente configuración pública.
- Nombre, proveedor, marca textual, formato de fecha y zona horaria configurables con `APP_NAME`, `APP_PROVIDER`, `APP_BRAND_MARK`, `APP_LOCALE` y `APP_TIMEZONE`. Valores iniciales: M17 Forms, Orange Digital, M, en-GB, UTC. Los locales admitidos son en-GB/en-US; esto no implementa traducción del producto.
- Autorización denegada para roles desconocidos. Hash ficticio precomputado con el coste del hash de cuentas nuevas.
- Migración 004: eventos de acceso y administración de cuentas por CLI en `security_events`, de solo inserción. Nuevos cambios de respuestas registran campos, presencia y cantidad de filas sin duplicar respuestas personales. El historial antiguo se conserva; no se anonimiza retroactivamente.
- `deploy/snapshot.py`: snapshot verificable de SQLite, PDFs referenciados y configuración. El manifiesto no se incluye a sí mismo; corrupción y archivos adicionales impiden restauración. `restore-copy` escribe una carpeta nueva, nunca sustituye el servicio activo.
- El instalador exige checksum, valida inventario/ruta del paquete, migra la base en servicio con el código de staging (ver [runbook actualizado](../deploy/README.md)) y ejecuta comprobación de salud después del cambio. El fallo posterior a la sustitución requiere intervención; no hay rollback automático integral.
- Ocho skills del proyecto en `skills/*/SKILL.md`; las cinco guías antiguas apuntan a sus sustitutas.

## Operación y verificación

Ejecutar con el Python de `.venv`:

```powershell
.venv/Scripts/python.exe tools/verify.py --alternate-path
```

Incluye 39 comprobaciones de base, 20 de fundamentos, 17 pruebas Python y cuatro escenarios de navegador sobre cada build: ruta original y `/portal/client` con marca/configuración alternativa. La segunda compilación queda en `tmp/alternate-build`; no sustituye el build entregable.

El empaquetador ejecuta la verificación completa por defecto. `--skip-tests` queda identificado como `not-run` en RELEASE.json. El manifiesto identifica contenido por hash y commit si existe. Esta copia no contiene repositorio Git; se conservó una copia previa de fuentes en `tmp/phase0-baseline` y no se creó un remoto ni un commit.

## Auditoría posterior

Las pruebas de migración comparan filas completas de expedientes concluidos e historial antes/después y verifican el PDF byte a byte. Las pruebas de recuperación comprueban configuración, base, documentos, rechazo de corrupción y rechazo de destinos existentes/públicos. Se prueba también rechazo de contrato alterado, permiso sobre esquema ajeno y ausencia de contraseñas/tokens/respuestas en eventos nuevos.

La ejecución final aprobó las 39 comprobaciones de base, 20 de fundamentos, 17 pruebas Python y cuatro escenarios de navegador en cada una de las dos rutas. Las ocho skills pasaron su validador; el instalador pasó la comprobación sintáctica Bash. El paquete generado se verificó por inventario y hashes de sus 324 archivos. Se empaquetó con `--skip-build --skip-tests` después de ejecutar la verificación por separado; su manifiesto declara correctamente `not-run` para esa invocación del empaquetador.

La ruta alternativa verifica login, creación, autoguardado, conflictos, firma, PDF, navegación móvil y configuración. No se han probado Apache/PHP-FPM, ACL ni restauración del servidor real. La revisión local no sustituye ese piloto operativo.

## Próxima etapa

Usuarios persistentes, organización, membresías, roles proveedor/administrador/oferente y propiedad de casos. Después SMTP, plantillas y recuperación de acceso. Las capacidades públicas de catálogo, usuarios y SMTP siguen deshabilitadas porque esos servicios no están implementados.

El registro y publicación de un segundo formulario, traducciones, MFA, gestión visual de usuarios y consola de auditoría de seguridad también permanecen pendientes. No cambiar artefactos v1 para introducir esas funciones: ampliar el núcleo y registrar nuevas versiones.
