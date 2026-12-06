#!/usr/bin/env bash
# Publica el código en Hostinger por SSH desde GitHub Actions (versión Linux de tools/deploy-ssh.ps1).
# Deploys the code to Hostinger over SSH from GitHub Actions (Linux version of tools/deploy-ssh.ps1).
#
# Sube app/, database/ y public/ (salvo app-path.php, que en el servidor apunta distinto).
# NO toca config/config.php, storage/ (la base SQLite) ni vendor/, salvo con WITH_VENDOR=true.
#
# Variables de entorno:
#   DEPLOY_HOST, DEPLOY_PORT, DEPLOY_USER  servidor SSH
#   DEPLOY_SSH_KEY                         clave privada (contenido, no ruta)
#   DEPLOY_KNOWN_HOSTS                     líneas de known_hosts del servidor (se exige que coincida)
#   DEPLOY_DOMAIN                          ej. midominio.com
#   DEPLOY_SUBDIR                          opcional, ej. diagnostico (vacío = raíz del dominio)
#   WITH_VENDOR                            true para subir también vendor/ (ya instalado sin dev)
set -euo pipefail

for v in DEPLOY_HOST DEPLOY_PORT DEPLOY_USER DEPLOY_SSH_KEY DEPLOY_KNOWN_HOSTS DEPLOY_DOMAIN; do
    if [ -z "${!v:-}" ]; then echo "Falta la variable $v" >&2; exit 1; fi
done

root="$(cd "$(dirname "$0")/.." && pwd)"
subdir="${DEPLOY_SUBDIR:-}"
priv="domains/$DEPLOY_DOMAIN/pmr-diagnostico"
pub="domains/$DEPLOY_DOMAIN/public_html${subdir:+/$subdir}"
if [ -n "$subdir" ]; then up='/../..'; else up='/..'; fi

work="$(mktemp -d)"
trap 'rm -rf "$work"' EXIT
stage="$work/stage"
mkdir -p "$stage"

# 1. Armar el paquete
cp -a "$root/app" "$stage/app"
rm -rf "$stage/app/dev"
cp -a "$root/database" "$stage/database"
cp -a "$root/public" "$stage/public"
# app-path.php del repo apunta a ../app (desarrollo). En el servidor se usa uno propio:
# se manda como app-path.new.php y solo se instala si todavía no existe.
rm -f "$stage/public/app-path.php"
printf "<?php\nreturn __DIR__ . '%s/pmr-diagnostico/app';\n" "$up" > "$stage/public/app-path.new.php"

vendor_step=''
if [ "${WITH_VENDOR:-false}" = 'true' ]; then
    if [ ! -f "$root/vendor/autoload.php" ]; then echo 'WITH_VENDOR=true pero no hay vendor/ instalado' >&2; exit 1; fi
    cp -a "$root/vendor" "$stage/vendor"
    vendor_step="rm -rf $priv/vendor.old && { [ ! -d $priv/vendor ] || mv $priv/vendor $priv/vendor.old; } && mv ~/.pmr-deploy/vendor $priv/vendor && rm -rf $priv/vendor.old &&"
    echo 'Incluye vendor/'
fi

tar -czf "$work/pmr-deploy.tgz" -C "$stage" .

# 2. SSH: clave en un archivo temporal y verificación estricta del servidor
umask 077
# Normaliza lo que se pegó desde Windows: saca \r y un posible BOM al principio.
clean() { printf '%s\n' "$1" | tr -d '\r' | sed '1s/^\xEF\xBB\xBF//'; }
clean "$DEPLOY_SSH_KEY" > "$work/key"
clean "$DEPLOY_KNOWN_HOSTS" > "$work/known_hosts"
if ! ssh-keygen -y -f "$work/key" > "$work/key.pub" 2>/dev/null; then
    echo 'DEPLOY_SSH_KEY no es una clave privada válida (¿se copió completa, con BEGIN y END?).' >&2
    exit 1
fi
echo "Clave de deploy: $(ssh-keygen -lf "$work/key.pub" | awk '{print $2}')"
opts=(-i "$work/key" -o BatchMode=yes -o StrictHostKeyChecking=yes -o "UserKnownHostsFile=$work/known_hosts" -o ConnectTimeout=30)
target="$DEPLOY_USER@$DEPLOY_HOST"

scp "${opts[@]}" -P "$DEPLOY_PORT" "$work/pmr-deploy.tgz" "$target:pmr-deploy.tgz"

# app-path.php solo se instala si no existe (servidor nuevo); nunca se pisa.
app_path_step="{ [ -f $pub/app-path.php ] || mv $pub/app-path.new.php $pub/app-path.php; } && rm -f $pub/app-path.new.php &&"
remote="set -e; rm -rf ~/.pmr-deploy && mkdir -p ~/.pmr-deploy && tar -xzf ~/pmr-deploy.tgz -C ~/.pmr-deploy && \
mkdir -p $priv/app $priv/database $priv/config $priv/storage $pub && cp -a ~/.pmr-deploy/app/. $priv/app/ && cp -a ~/.pmr-deploy/database/. $priv/database/ && \
cp -a ~/.pmr-deploy/public/. $pub/ && $app_path_step $vendor_step \
php -l $priv/app/src/App.php >/dev/null && rm -rf ~/.pmr-deploy ~/pmr-deploy.tgz && echo DEPLOY_OK"

ssh "${opts[@]}" -p "$DEPLOY_PORT" "$target" "$remote"

# 3. Prueba rápida
url="https://$DEPLOY_DOMAIN${subdir:+/$subdir}/api/preguntas.php?n=$RANDOM"
code="$(curl -s -o /dev/null -w '%{http_code}' --max-time 20 "$url" || true)"
echo "preguntas.php -> HTTP $code"
if [ "$code" != '200' ]; then echo "El sitio no respondió 200 después del deploy" >&2; exit 1; fi
echo 'Listo.'
