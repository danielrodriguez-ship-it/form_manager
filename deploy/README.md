> Fase 1: ver [migración de identidad y restricciones de rollback](../docs/FASE-1.md). No volver al código de fase 0 sobre una base con oferentes: ese código interpretaría sus credenciales como oficiales.

# Operación vigente

Actualizado: 10 de diciembre de 2026. Este procedimiento sustituye las instrucciones históricas de lab.py. No se ha ejecutado en el VPS durante esta implementación.

## Preparación

PHP 8.3 con extensiones del composer.json, Python 3.11 o superior en servidor, Apache y PHP-FPM. Node y Composer solo se necesitan localmente para construir el paquete. Confirmar usuario del pool y Alias hacia `app/public`; mantener almacenamiento y configuración privados. Un pool compartido puede permitir acceso entre aplicaciones del mismo usuario; preferir aislamiento por cliente.

Desde Windows: `.venv/Scripts/python.exe tools/package.py`. Ejecuta PHP, Python, compilación y E2E sobre el build. Para comprobar además otra ruta usar primero `tools/verify.py --alternate-path`. El ZIP contiene raíz `m17/` y RELEASE.json. Transferir ZIP, `.sha256`, `install.sh`, `discover.sh` y `snapshot.py` a una carpeta privada fuera de la raíz web.

El prefijo inicial es `/sandbox/m17`. Para otro prefijo, compilar con `M17_BASE_PATH` y configurar `M17_APP_URL` con esa misma ruta HTTPS. La configuración PHP deriva su base de APP_URL; no editar constantes del código. El vhost debe publicar la ruta elegida. La aplicación usa rutas hash y front controller, sin depender de .htaccess. Las cabeceras HSTS y frame-ancestors de la página requieren configuración del vhost cuando AllowOverride está deshabilitado.

## Instalar y verificar

```bash
bash discover.sh
export M17_PHP_USER=$USER  # confirmar usuario real del pool; no asumirlo
bash install.sh install m17-release-FECHA.zip
bash install.sh admin
bash install.sh check
```

Sin sudo. Las rutas iniciales son `/srv/developers/$USER/projects/sandbox/m17/app`, datos en `/srv/developers/$USER/data/m17` y copias en `/srv/developers/$USER/reference`. Se pueden configurar M17_APP_DIR, M17_DATA_DIR y M17_APP_URL. No usar permisos 777 ni abrir recursivamente el proyecto. El instalador concede tránsito a Apache y acceso explícito al proceso PHP cuando corresponde.

El instalador exige checksum, valida el inventario, conserva .env y su APP_AUTH_KEY, activa el modo mantenimiento (`$DATA_DIR/MAINTENANCE`: las escrituras responden 503 y las lecturas siguen), crea snapshot si hay base existente, aplica las migraciones a la **base de datos en servicio** ejecutando el código nuevo desde staging, sustituye el código y libera el mantenimiento. Cualquier salida anticipada también lo libera. El código anterior a esta versión ignora el indicador: la primera actualización que lo incorpora no queda protegida. Después verifica salud (solo HTTP; no prueba login ni escrituras). Si falla la migración, el código publicado no cambia. Si falla la comprobación posterior, revisar el diagnóstico: no hay rollback automático integral. Para revertir solo código: `bash install.sh rollback RUTA_VERSION_ANTERIOR`. Se bloquea si el destino no contiene todas las migraciones del código actual; en ese caso hay que restaurar código y snapshot juntos, fuera de servicio. `bash install.sh admin` solicita rol ADMIN o PROVIDER; los oferentes se crean desde Users. No confundirlo con recuperar datos.

Las migraciones 003 y 004 conservan compatibilidad con el escritor M17 anterior. No extender esta garantía a futuras migraciones sin verificarla.

## Configuración privada

El archivo de configuración es `app/.env`, junto a public y fuera de ella. Contiene APP_URL, CCA_STORAGE, APP_AUTH_KEY y opcionalmente M17_TRUSTED_PROXY (IP exacta). No cambiar APP_AUTH_KEY en despliegues rutinarios. Guardarla fuera del servidor junto con el respaldo.

La presentación admite APP_NAME, APP_PROVIDER, APP_BRAND_MARK, APP_LOCALE (en-GB/en-US) y APP_TIMEZONE (zona IANA, UTC por defecto). No hay credenciales SMTP ni envío implementado todavía.

## Respaldar y ensayar recuperación

```bash
bash install.sh backup
python3 snapshot.py verify /ruta/privada/m17-snapshot-FECHA
python3 snapshot.py restore-copy /ruta/privada/m17-snapshot-FECHA /ruta/privada/ensayo-nuevo
```

El destino de restore-copy debe ser inexistente. Produce `storage/` con base/documentos y `config.env` con la configuración original. No copia sesiones ni cambia la instalación activa. Comprueba integridad de SQLite, relaciones, hashes de PDFs e inventario completo; SHA256SUMS excluye su propio archivo. Un respaldo fallido no se presenta como válido.

Para un ensayo ejecutable, preparar una copia privada del código y colocar config.env como su .env ajustando CCA_STORAGE a la copia restaurada y APP_URL a su URL aislada; conservar la clave. Verificar migraciones, acceso y descargas allí. Para recuperar el servicio real, detener escrituras y peticiones, conservar el almacenamiento anterior y coordinar el cambio de configuración/ACL al almacenamiento restaurado. Las escrituras posteriores al snapshot no están en la copia. No reemplazar una base activa ni borrar WAL/SHM de una conexión abierta.

Programar respaldos externos, retención, alertas y ensayos periódicos con el operador. No están configurados por generar el paquete. Los snapshots contienen secretos y datos personales: mantenerlos privados.
