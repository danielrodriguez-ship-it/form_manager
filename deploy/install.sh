#!/usr/bin/env bash
# M17 installer for the developer sandbox. Run with your own account; never root/sudo.
#
#   bash install.sh install  m17-release-XXXX.zip   # first install or upgrade (backs up first)
#   bash install.sh admin                           # create ADMIN/PROVIDER account (prompts, no argv secrets)
#   bash install.sh check                           # HTTPS smoke tests
#   bash install.sh backup                          # private snapshot in ~/reference
#   bash install.sh rollback <reference/m17-app-STAMP>
#
# Required: M17_PHP_USER = the account PHP-FPM uses for this vhost ("$USER" for a
# per-developer pool, or www-data for a shared pool). See discover.sh output.
set -Eeuo pipefail
umask 077

U="$(id -un)"
BASE="/srv/developers/$U"
# sandbox-kit publishes /sandbox/<project>/ from projects/sandbox/<project>/app/public
APP_DIR="${M17_APP_DIR:-$BASE/projects/sandbox/m17/app}"
DATA_DIR="${M17_DATA_DIR:-$BASE/data/m17}"
APP_URL="${M17_APP_URL:-https://$U.dev.orange-digital.co/sandbox/m17}"
REF="$BASE/reference"
PHP_USER="${M17_PHP_USER:-}"
STAMP="$(date +%Y%m%d-%H%M%S)"
SCRIPT_DIR="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")" && pwd)"

die() { echo "ERROR: $*" >&2; exit 1; }
say() { echo "==> $*"; }
[[ $(id -u) -ne 0 ]] || die "No ejecutar como root ni con sudo."
[[ -d $BASE && ! -L $BASE ]] || die "Workspace $BASE no disponible."
for p in "$APP_DIR" "$DATA_DIR" "$REF"; do
  [[ $p == "$BASE"/* && $p != *..* ]] || die "Ruta fuera del workspace: $p"
  [[ ! -L $p ]] || die "Ruta es symlink: $p"
done
mkdir -p "$REF"

need_php_user() {
  if [[ -z $PHP_USER ]]; then
    if grep -qsE "^\s*user\s*=\s*$U\s*$" /etc/php/8.3/fpm/pool.d/*.conf; then PHP_USER="$U"
    else die "Define M17_PHP_USER ($U si el pool PHP-FPM es tuyo, www-data si es compartido). Ver discover.sh."; fi
  fi
  id "$PHP_USER" >/dev/null 2>&1 || die "Usuario PHP inexistente: $PHP_USER"
  say "PHP-FPM ejecuta como: $PHP_USER"
}
shared() { [[ $PHP_USER != "$U" ]]; }

# Apache (www-data) only needs to traverse to public/ and read static files.
grant_web() {
  local dir="$1"
  command -v setfacl >/dev/null || die "setfacl no disponible."
  # Transit only (--x), never listing, on the project root and any parent we created.
  local p="$(dirname "$APP_DIR")"
  while [[ $p == "$BASE"/* ]]; do
    if [[ -O $p ]]; then setfacl -m u:www-data:--x "$p"; fi
    p="$(dirname "$p")"
  done
  setfacl -m u:www-data:--x "$dir"
  find "$dir/public" -type d -exec chmod 755 {} + ; find "$dir/public" -type f -exec chmod 644 {} +
  if shared; then
    # Shared pool: PHP must read code (not write). Never world-readable outside public/.
    setfacl -R -m "u:$PHP_USER:rX" "$dir"
    setfacl -m "u:$PHP_USER:r" "$dir/.env"
    chmod 640 "$dir/.env"
  fi
}

# Writable private storage. With a shared pool both accounts get explicit ACLs;
# files keep group bits 6 so the ACL mask stays rw (SQLite copies the DB mode to -wal/-shm).
grant_data() {
  mkdir -p "$DATA_DIR"; chmod 700 "$DATA_DIR"
  for d in sessions signed pdf-cache; do mkdir -p "$DATA_DIR/$d"; chmod 700 "$DATA_DIR/$d"; done
  shared || return 0
  local parent; parent="$(dirname "$DATA_DIR")"
  setfacl -m "u:$PHP_USER:--x" "$parent" 2>/dev/null || echo "AVISO: no se pudo dar tránsito a $PHP_USER en $parent (pedir al administrador)."
  for d in "$DATA_DIR" "$DATA_DIR/sessions" "$DATA_DIR/signed" "$DATA_DIR/pdf-cache"; do
    setfacl -m "u:$PHP_USER:rwx,u:$U:rwx,m::rwx" "$d"
    setfacl -d -m "u:$PHP_USER:rwx,u:$U:rwx,m::rwx" "$d"
  done
  find "$DATA_DIR" -type f -user "$U" -exec chmod 660 {} + -exec setfacl -m "u:$PHP_USER:rw,u:$U:rw,m::rw" {} +
}

php_app() { (cd "$1" && php "${@:2}"); }

snapshot() {
  [[ -f $DATA_DIR/applications.sqlite ]] || { say "Sin base de datos todavía: no hay nada que respaldar."; return 0; }
  local dest="$REF/m17-snapshot-$STAMP"
  python3 "$SCRIPT_DIR/snapshot.py" create --app "$APP_DIR" --storage "$DATA_DIR" --destination "$dest"
  say "Snapshot privado: $dest"
}

write_env() {
  local target="$1/.env"
  [[ ! -e $target ]] || die "$target ya existe."
  local key; key="$(python3 -c 'import secrets; print(secrets.token_hex(32))')"
  ( set -o noclobber
    printf '%s\n' "# M17 private configuration. Never inside public/, never in the ZIP." \
      "APP_URL=$APP_URL" "CCA_STORAGE=$DATA_DIR" "APP_AUTH_KEY=$key" \
      "# Only if TLS terminates in a reverse proxy: its exact IP address." "M17_TRUSTED_PROXY=" > "$target" )
  chmod 600 "$target"
}

cmd_install() {
  local zip="${1:-}"; [[ -f $zip ]] || die "Uso: install.sh install m17-release-XXXX.zip"
  need_php_user
  if [[ -f $zip.sha256 ]]; then (cd "$(dirname "$zip")" && sha256sum -c "$(basename "$zip").sha256") || die "Checksum del ZIP inválido."
  else die "Falta $zip.sha256; el paquete debe verificarse antes de instalar."; fi
  php -r 'if(PHP_VERSION_ID<80300)exit(1);foreach(["pdo_sqlite","mbstring","gd","openssl"] as $e)if(!extension_loaded($e)){fwrite(STDERR,"Falta $e\n");exit(1);}' || die "PHP CLI incompatible."

  local stage; stage="$(dirname "$APP_DIR")/.m17-stage-$STAMP"
  mkdir -p "$(dirname "$APP_DIR")"
  mkdir -m 700 "$stage"
  python3 - "$zip" "$stage" <<'PY'
import sys, zipfile, pathlib
zip_path, stage = sys.argv[1], pathlib.Path(sys.argv[2]).resolve()
with zipfile.ZipFile(zip_path) as z:
    for info in z.infolist():
        name = info.filename
        if not name.startswith('m17/') or '..' in pathlib.PurePosixPath(name).parts or name.startswith('/'):
            sys.exit(f'Entrada no permitida en el ZIP: {name}')
        if (info.external_attr >> 16) & 0o170000 == 0o120000:
            sys.exit(f'Symlink no permitido en el ZIP: {name}')
    z.extractall(stage)
PY
  local new="$stage/m17"
  [[ -f $new/public/index.html && -f $new/vendor/autoload.php && -f $new/RELEASE.json ]] || die "ZIP incompleto."
  (cd "$new" && python3 - "$APP_URL" <<'PY'
import hashlib, json, pathlib, sys, urllib.parse
manifest = json.loads(pathlib.Path('RELEASE.json').read_text())
if manifest.get('base_path', '/sandbox/m17') != urllib.parse.urlsplit(sys.argv[1]).path.rstrip('/'):
    sys.exit('La ruta del build no coincide con APP_URL; recompilar con M17_BASE_PATH')
root = pathlib.Path.cwd().resolve()
actual = {p.relative_to(root).as_posix() for p in root.rglob('*') if p.is_file()}
if actual != set(manifest['files']) | {'RELEASE.json'}: sys.exit('Inventario del paquete no coincide')
for rel, digest in manifest['files'].items():
    path = pathlib.Path(rel)
    if path.is_absolute() or '..' in path.parts or not path.resolve().is_relative_to(root): sys.exit('Ruta de manifest inválida')
    if hashlib.sha256(path.read_bytes()).hexdigest() != digest: sys.exit('Archivo alterado: ' + rel)
print('Manifest OK:', len(manifest['files']), 'archivos, build', manifest['build'])
PY
  ) || die "Manifest inválido."

  if [[ -f $APP_DIR/.env ]]; then cp -p "$APP_DIR/.env" "$new/.env"; say "Se conserva .env existente."
  else write_env "$new"; say "Creado .env con APP_AUTH_KEY nueva (resguardarla junto a los datos)."; fi
  grep -qFx "CCA_STORAGE=$DATA_DIR" "$new/.env" || die "CCA_STORAGE de .env difiere de DATA_DIR."
  grep -qFx "APP_URL=$APP_URL" "$new/.env" || die "APP_URL existente difiere de la URL de instalación."

  grant_data
  # Writes wait (HTTP 503) from the snapshot until the new code is in place; any exit releases it.
  MAINT="$DATA_DIR/MAINTENANCE"; : > "$MAINT"; chmod 644 "$MAINT"
  trap 'rm -f "$MAINT"' EXIT
  if [[ -d $APP_DIR ]]; then snapshot; fi
  grant_web "$new"

  # Migrations are additive. Once identity roles are used, phase-0 code is NOT
  # compatible with the credential store; see the rollback guard below.
  # Validate and migrate from staging before exposing the new application code.
  if ! php_app "$new" bin/migrate.php; then
    die "Migración fallida; el código publicado no se sustituyó y el lote se revirtió."
  fi
  grant_data

  local previous=""
  if [[ -d $APP_DIR ]]; then previous="$REF/m17-app-$STAMP"; mv "$APP_DIR" "$previous"; fi
  mv "$new" "$APP_DIR"; rmdir "$stage"
  rm -f "$MAINT"; trap - EXIT
  say "Instalado en $APP_DIR${previous:+ (anterior: $previous)}"
  cmd_check
  say "Siguiente: bash install.sh admin (solo la primera vez)."
}

cmd_admin() {
  [[ -f $APP_DIR/bin/admin.php ]] || die "Instalar primero."
  local mode="${1:-}"
  python3 -c 'import getpass, json, sys
reset = len(sys.argv) > 1 and sys.argv[1] == "--reset-password"
sys.stderr.write("Email de la cuenta: "); sys.stderr.flush()
email = sys.stdin.readline().strip()
data = {"email": email}
if not reset:
    sys.stderr.write("Nombre: "); sys.stderr.flush(); data["name"] = sys.stdin.readline().strip()
    sys.stderr.write("Rol (ADMIN o PROVIDER; los oferentes se crean desde Users): "); sys.stderr.flush()
    data["role"] = sys.stdin.readline().strip().upper()
    if data["role"] not in ("ADMIN", "PROVIDER"): sys.exit("Rol no permitido.")
p1 = getpass.getpass("Contraseña (12-72 bytes): "); p2 = getpass.getpass("Repetir: ")
if p1 != p2: sys.exit("Las contraseñas no coinciden.")
data["password"] = p1
print(json.dumps(data))' $mode < /dev/tty | (cd "$APP_DIR" && php bin/admin.php $mode)
}

cmd_check() {
  local fail=0 body headers asset status
  t() { if eval "$2"; then echo "OK   $1"; else echo "FAIL $1"; fail=1; fi; }
  # Gate: if the site itself does not answer, every "blocked" check would pass vacuously.
  status="$(curl -sS -o /dev/null -w '%{http_code}' "$APP_URL/" 2>&1 || true)"
  if [[ $status != 200 ]]; then
    echo "FAIL $APP_URL/ responde '$status' (se esperaba 200). Diagnóstico:"
    echo "-- cabeceras"; curl -sSI "$APP_URL/" 2>&1 | head -8
    echo "-- cuerpo"; curl -sS "$APP_URL/" 2>&1 | head -c 400; echo
    echo "-- recorrido de permisos hasta index.html (www-data necesita x en cada carpeta y r en el archivo)"
    namei -l "$APP_DIR/public/index.html" 2>&1
    echo "-- ACL con www-data"
    local p="$APP_DIR/public"
    while [[ $p != / ]]; do getfacl -pc "$p" 2>/dev/null | grep -q 'www-data' && echo "acl www-data en $p"; p="$(dirname "$p")"; done
    echo "-- últimos errores de Apache/PHP de tu cuenta"
    tail -n 15 "$BASE"/logs/*error* 2>/dev/null || echo "(sin logs legibles en $BASE/logs)"
    echo "Causas: 403 = permisos/tránsito o vhost que deniega; 404 = no hay Alias de /sandbox/m17 hacia $APP_DIR/public; 000 = DNS/TLS/curl."
    die "El sitio no responde; no se ejecutan el resto de comprobaciones."
  fi
  # The sandbox ignores .htaccess (AllowOverride None): the API is addressed through its real
  # file (api/index.php?r=/route) and the SPA uses hash routes (#/login), so no rewrite is needed.
  local API="$APP_URL/api/index.php?r="
  w() { if eval "$2"; then echo "OK   $1"; else echo "WARN $1 — $3"; fi; }
  local nl=$'\n'
  body="$(curl -sS -w "${nl}%{http_code}" "${API}/session" 2>&1 || true)"; status="${body##*"$nl"}"; body="${body%"$nl"*}"
  t "PHP se ejecuta (no se sirve código fuente)" '[[ $body != *"<?php"* ]]'
  t "API /session 200 JSON con csrf_token" '[[ $status == 200 && $body == *csrf_token* ]]'
  if [[ $status != 200 ]]; then
    echo "     -> HTTP $status: ${body:0:300}"
    echo "     -> 500 con 'incident' suele ser el usuario de PHP-FPM sin permiso en $DATA_DIR o en .env:"
    echo "        reinstala con otro M17_PHP_USER (p. ej. www-data) y revisa: tail -n 20 $BASE/logs/*error*"
  fi
  headers="$(curl -sS -D - -o /dev/null "${API}/session" || true)"
  t "Cookie M17SESSION Secure+HttpOnly" 'grep -qi "set-cookie: M17SESSION=.*secure.*httponly" <<<"$headers"'
  t "SPA index 200" '[[ $(curl -s -o /dev/null -w "%{http_code}" "$APP_URL/") == 200 ]]'
  t "CSP en index.html (meta)" 'curl -sS "$APP_URL/" | grep -qi "http-equiv=\"Content-Security-Policy\""'
  t "API con cabeceras de seguridad (nosniff, no-store, DENY)" 'grep -qi "^x-content-type-options: nosniff" <<<"$headers" && grep -qi "^cache-control: no-store" <<<"$headers" && grep -qi "^x-frame-options: DENY" <<<"$headers"'
  headers="$(curl -sSI "$APP_URL/" || true)"
  w "HSTS presente" 'grep -qi "^strict-transport-security:" <<<"$headers"' "lo debe poner el vhost (Tecnología); .htaccess está deshabilitado"
  asset="$(grep -oE 'assets/index-[A-Za-z0-9_-]+\.js' "$APP_DIR/public/index.html" | head -1)"
  t "Asset JS 200" '[[ $(curl -s -o /dev/null -w "%{http_code}" "$APP_URL/$asset") == 200 ]]'
  w "Asset JS cacheable immutable" 'curl -sSI "$APP_URL/$asset" | grep -qi "cache-control:.*immutable"' "solo rendimiento; requiere el vhost"
  # Without a session, unknown routes are answered 401 before routing (no route enumeration).
  t "Ruta API inexistente sin sesión 401/404" '[[ $(curl -s -o /dev/null -w "%{http_code}" "${API}/nope") =~ ^(401|404)$ ]]'
  t "Ruta API maliciosa rechazada 404" '[[ $(curl -s -o /dev/null -w "%{http_code}" "${API}/../../.env") == 404 ]]'
  t "Asset inexistente 404" '[[ $(curl -s -o /dev/null -w "%{http_code}" "$APP_URL/assets/missing.js") == 404 ]]'
  for f in .env .htaccess api/../../.env vendor/autoload.php src/Config.php bin/migrate.php RELEASE.json; do
    t "Privado no servido: $f" '[[ $(curl -s -o /dev/null -w "%{http_code}" --path-as-is "$APP_URL/$f") =~ ^(403|404)$ ]]'
  done
  t "POST sin CSRF rechazado 403" '[[ $(curl -s -o /dev/null -w "%{http_code}" -X POST -H "Content-Type: application/json" -d "{}" "${API}/auth/login") == 403 ]]'
  t "Datos fuera del árbol web" '[[ $(realpath "$DATA_DIR") != "$(realpath "$APP_DIR")"/* ]]'
  t ".env no legible por otros" '[[ $(stat -c %a "$APP_DIR/.env") =~ ^6[04]0$ ]]'
  [[ $fail -eq 0 ]] && say "Todas las comprobaciones pasaron." || die "Hay comprobaciones fallidas."
}

cmd_rollback() {
  local target="${1:-}"
  [[ -d $target && $(realpath "$target") == "$REF"/m17-app-* ]] || die "Uso: install.sh rollback $REF/m17-app-STAMP"
  # Code may only go back to a release that knows every migration already applied by the current one.
  # Example: phase-0 code without 005_identity would treat offerer credentials as officers.
  local missing=() f
  for f in "$APP_DIR"/schema/[0-9][0-9][0-9]_*.sql; do
    [[ -f $target/schema/$(basename "$f") ]] || missing+=("$(basename "$f")")
  done
  if ((${#missing[@]})); then
    die "Rollback bloqueado: el destino no conoce las migraciones ${missing[*]}. Requiere restaurar código y el snapshot anterior juntos, fuera de servicio."
  fi
  mv "$APP_DIR" "$REF/m17-rolledback-$STAMP"; mv "$(realpath "$target")" "$APP_DIR"
  say "Código restaurado. La base de datos no se modifica: si hace falta, restaurar el snapshot del mismo STAMP con la aplicación fuera de servicio."
}

case "${1:-}" in
  install) cmd_install "${2:-}" ;;
  admin) cmd_admin "${2:-}" ;;
  check) cmd_check ;;
  backup) need_php_user; snapshot ;;
  rollback) cmd_rollback "${2:-}" ;;
  *) sed -n '2,11p' "$0"; exit 1 ;;
esac
