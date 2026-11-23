#!/bin/sh
# Arranque del contenedor del backend.
#  - Prepara las carpetas de storage (por si vienen vacías desde el volumen/carpeta montada).
#  - Si MIGRAR_AL_INICIAR=true, corre las migraciones pendientes (solo el servicio "backend").
#  - Luego ejecuta el comando del contenedor (servidor web o el programador de tareas).
set -e

cd /app

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views \
         storage/logs storage/app/public storage/app/private bootstrap/cache 2>/dev/null || true

# Paquetes descubiertos (se regenera porque la imagen se instaló sin scripts de Composer)
php artisan package:discover --ansi >/dev/null

if [ "${MIGRAR_AL_INICIAR:-false}" = "true" ]; then
  echo "[otis] Corriendo migraciones pendientes..."
  php artisan migrate --force --no-interaction
fi

exec "$@"
