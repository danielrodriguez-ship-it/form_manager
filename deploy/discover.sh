#!/usr/bin/env bash
# M17: read-only discovery of the developer sandbox. Changes nothing, no sudo.
# Usage: bash discover.sh 2>&1 | tee ~/m17-discover.txt   (then share the output)
set -uo pipefail
U="$(id -un)"; B="/srv/developers/$U"; HOST="${M17_HOST:-$U.dev.orange-digital.co}"

echo "== identity"; id
echo "== php cli"
php -v | head -1
php -m | grep -Ei '^(pdo_sqlite|mbstring|gd|openssl|json)$' | tr '\n' ' '; echo
php -r 'echo "sqlite ", (new PDO("sqlite::memory:"))->query("select sqlite_version()")->fetchColumn(), PHP_EOL;'

echo "== php-fpm pools (user/listen/pm)"
ls -l /run/php/ 2>&1
grep -HsE '^\s*(user|group|listen|listen\.owner|pm|clear_env)\s*=' /etc/php/8.3/fpm/pool.d/*.conf 2>&1
echo "-- running workers (ondemand pools show nothing while idle)"
ps -eo user,args | grep -E '[p]hp-fpm' | sort | uniq -c

echo "== apache: vhosts, mappings, handlers, overrides"
grep -rHnsE '^\s*(<VirtualHost|ServerName|ServerAlias|DocumentRoot|Alias|AliasMatch|ScriptAlias|<Directory|<DirectoryMatch|AllowOverride|SetHandler|ProxyPass|ProxyPassMatch|SSLEngine|RemoteIPHeader|RemoteIPTrustedProxy|RequestHeader|AssignUserID|SuexecUserGroup)' \
  /etc/apache2/sites-enabled/ /etc/apache2/conf-enabled/ 2>&1 | head -150
echo "-- modules"
ls /etc/apache2/mods-enabled/ 2>&1 | grep -E 'rewrite|headers|proxy_fcgi|ssl|remoteip|mpm|php|itk|suexec' | tr '\n' ' '; echo

echo "== workspace permissions/ACLs"
for p in /srv/developers "$B" "$B/projects" "$B/projects/sandbox" "$B/projects/sandbox/m17" "$B/projects/sandbox/m17/app" \
         "$B/projects/cca-training" "$B/data" "$B/data/m17" "$B/data/cca-training" "$B/reference"; do
  if [ -e "$p" ]; then stat -c '%A %U:%G %n' "$p"; getfacl -pc "$p" 2>/dev/null | grep -vE '^(user|group|other)::'; else echo "missing  $p"; fi
done
[ -f "$B/projects/cca-training/.env" ] && stat -c '%A %U:%G %n' "$B/projects/cca-training/.env"

echo "== tools"
for t in setfacl getfacl curl python3 sha256sum; do printf '%-10s %s\n' "$t" "$(command -v "$t" || echo MISSING)"; done

echo "== https reachability ($HOST)"
curl -sS -o /dev/null -w 'GET /              -> %{http_code} via %{scheme} %{remote_ip}\n' "https://$HOST/" 2>&1
curl -sS -o /dev/null -w 'GET /sandbox/m17/  -> %{http_code}\n' "https://$HOST/sandbox/m17/" 2>&1
curl -sS -o /dev/null -w 'GET /cca/          -> %{http_code}\n' "https://$HOST/cca/" 2>&1
echo "== done"
