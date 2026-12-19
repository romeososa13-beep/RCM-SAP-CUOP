#!/usr/bin/env bash
# Actualiza el sistema en el servidor con lo último de la rama main.
#   Uso (como el usuario dueño de /var/www/erp-cuop): scripts/desplegar.sh
set -euo pipefail
cd "$(dirname "$0")/.."

trap 'echo "ERROR: la actualización se detuvo en la línea $LINENO. El sitio sigue en mantenimiento: corrija y vuelva a correr scripts/desplegar.sh (o «php artisan up» para reabrirlo)." >&2' ERR

php artisan down --retry=30 || true
git pull --ff-only origin main
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
npm ci                        # en líneas separadas: con «a && b», set -e no detiene el script si «a» falla
npm run build
php artisan migrate --force
php artisan optimize          # cachea config, rutas y vistas
php artisan queue:restart     # el worker toma el código nuevo
php artisan up
echo "Listo: $(git log --oneline -1)"
