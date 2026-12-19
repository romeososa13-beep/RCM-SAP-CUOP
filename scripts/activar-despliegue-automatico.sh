#!/usr/bin/env bash
# Prepara este servidor para que GitHub Actions instale cada cambio de main.
#
#   Uso (en el servidor, como el usuario dueño de la carpeta del ERP):
#     cd /var/www/erp-cuop && bash scripts/activar-despliegue-automatico.sh
#
# Crea una llave SSH que SOLO puede ejecutar scripts/desplegar.sh (no abre una terminal ni
# permite otros comandos) y muestra los valores que hay que guardar en GitHub como secretos.
# Volver a correrlo reemplaza la llave anterior. Ver docs/INSTALACION.md §7.
set -euo pipefail
cd "$(dirname "$0")/.."
DIR="$(pwd -P)"
ETIQUETA="erp-cuop-despliegue-github"

dueno="$(stat -c %U "$DIR")"
if [ "$(id -un)" != "$dueno" ]; then
  echo "Corra este script como el usuario «$dueno» (dueño de $DIR), por ejemplo:" >&2
  echo "  sudo -u $dueno bash $DIR/scripts/activar-despliegue-automatico.sh" >&2
  exit 1
fi

llave_servidor=""
for f in /etc/ssh/ssh_host_ed25519_key.pub /etc/ssh/ssh_host_ecdsa_key.pub /etc/ssh/ssh_host_rsa_key.pub; do
  if [ -r "$f" ]; then llave_servidor="$(cut -d' ' -f1,2 "$f")"; break; fi
done
if [ -z "$llave_servidor" ]; then
  echo "No se encontró la llave pública del servidor SSH en /etc/ssh/." >&2
  exit 1
fi

tmp="$(mktemp -d)"
trap 'rm -rf "$tmp"' EXIT
ssh-keygen -q -t ed25519 -N "" -C "$ETIQUETA" -f "$tmp/llave"

install -m 700 -d "$HOME/.ssh"
touch "$HOME/.ssh/authorized_keys"
chmod 600 "$HOME/.ssh/authorized_keys"
# Quita la llave de despliegue anterior, si la hay.
grep -v " $ETIQUETA\$" "$HOME/.ssh/authorized_keys" > "$tmp/autorizadas" || true
printf 'restrict,command="cd %s && scripts/desplegar.sh" %s\n' "$DIR" "$(cat "$tmp/llave.pub")" >> "$tmp/autorizadas"
cat "$tmp/autorizadas" > "$HOME/.ssh/authorized_keys"

# IP y puerto con los que usted entró por SSH (sugerencia para DEPLOY_HOST / DEPLOY_PORT).
read -r _ _ ip puerto <<< "${SSH_CONNECTION:-- - TU-IP-O-DOMINIO 22}"

cat <<EOF

Listo. Este servidor acepta la nueva llave, solo para ejecutar scripts/desplegar.sh.

Ahora, en GitHub: repositorio › Settings › Secrets and variables › Actions › New repository secret.
Cree estos secretos (nombre exacto y el valor que aparece abajo):

  DEPLOY_HOST      $ip
  DEPLOY_PORT      $puerto
  DEPLOY_USER      $(id -un)
  DEPLOY_HOST_KEY  $llave_servidor

  DEPLOY_SSH_KEY   (todo el bloque siguiente, incluidas las líneas BEGIN y END)
EOF
cat "$tmp/llave"
cat <<'EOF'

Esta llave privada no se guarda en el servidor: si cierra la terminal sin copiarla,
vuelva a correr el script. No la comparta por chat ni por correo.
EOF
