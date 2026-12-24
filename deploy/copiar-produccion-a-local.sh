#!/usr/bin/env bash
# Copia la base de PRODUCCIÓN a una base LOCAL nueva para revisar datos reales
# sin tocar producción. En producción solo se lee (pg_dump); en local se
# BORRA y se vuelve a crear la base destino (por defecto rm_sports_prod_copia,
# nunca la base de tests rm_sports_prod_copia_pests).
#
# Uso (Git Bash, desde la raíz del proyecto):
#   bash deploy/copiar-produccion-a-local.sh            # → rm_sports_prod_copia
#   bash deploy/copiar-produccion-a-local.sh otra_base  # → otra_base
# Luego, para abrir el sistema con esa copia:
#   DB_DATABASE=rm_sports_prod_copia php artisan serve --port=8011
#
# El volcado trae datos reales (nombres, correos, contraseñas cifradas): queda
# en ~/respaldos-rmsports, fuera del repositorio (que es público). Nunca
# subirlo a git. Los correos en local van al log (MAIL_MAILER=log): el código
# de dos pasos del administrador general aparece en storage/logs.
set -euo pipefail

# El servidor (usuario@IP) NO va en el repositorio, que es público: se lee
# de RMS_SERVIDOR o del archivo ~/.rmsports-servidor (una línea: ubuntu@IP).
SERVIDOR="${RMS_SERVIDOR:-$(cat "$HOME/.rmsports-servidor" 2>/dev/null || true)}"
[ -n "$SERVIDOR" ] || { echo "Falta el servidor: crea ~/.rmsports-servidor con una línea ubuntu@IP (la IP está en la consola de Lightsail)."; exit 1; }
LLAVE="${RMS_LLAVE:-$HOME/.ssh/rmsports_azure}"
CONTENEDOR_LOCAL="${RMS_DB_LOCAL:-rm_sports_db}"
USUARIO_LOCAL="${RMS_DB_USUARIO:-rm_sports}"
DESTINO="${1:-rm_sports_prod_copia}"

case "$DESTINO" in
  rm_sports_prod_copia_pests|postgres)
    echo "No se copia sobre $DESTINO: elige otro nombre."; exit 1 ;;
esac

CARPETA="$HOME/respaldos-rmsports"
mkdir -p "$CARPETA"
ARCHIVO="$CARPETA/prod-$(date +%F-%H%M).dump"

echo "1/3 Volcando producción (solo lectura)…"
ssh -i "$LLAVE" -o BatchMode=yes "$SERVIDOR" \
  'cd /opt/rm-sports && docker compose -f docker-compose.prod.yml exec -T db sh -c "pg_dump -Fc --no-owner --no-privileges -U \"\$POSTGRES_USER\" \"\$POSTGRES_DB\""' \
  </dev/null > "$ARCHIVO"
[ -s "$ARCHIVO" ] || { echo "El volcado salió vacío."; exit 1; }

echo "2/3 Recreando la base local $DESTINO…"
docker exec "$CONTENEDOR_LOCAL" psql -U "$USUARIO_LOCAL" -d postgres -v ON_ERROR_STOP=1 \
  -c "DROP DATABASE IF EXISTS \"$DESTINO\" WITH (FORCE)" -c "CREATE DATABASE \"$DESTINO\""
docker cp "$ARCHIVO" "$CONTENEDOR_LOCAL:/tmp/prod.dump"
# Se guarda el resultado de pg_restore (no el de rm): si falla, el script se detiene.
docker exec "$CONTENEDOR_LOCAL" sh -c "pg_restore --exit-on-error --no-owner --no-privileges -U $USUARIO_LOCAL -d $DESTINO /tmp/prod.dump; r=\$?; rm -f /tmp/prod.dump; exit \$r" \
  || { echo "La restauración falló: la base $DESTINO quedó incompleta. Revisa el mensaje de arriba."; exit 1; }

echo "3/3 Limpiando sesiones y caché copiadas…"
docker exec "$CONTENEDOR_LOCAL" psql -U "$USUARIO_LOCAL" -d "$DESTINO" -qc "TRUNCATE sessions, cache, cache_locks"
docker exec "$CONTENEDOR_LOCAL" psql -U "$USUARIO_LOCAL" -d "$DESTINO" -tAc \
  "SELECT 'Listo: ' || (SELECT count(*) FROM colegios) || ' colegios, ' || (SELECT count(*) FROM modelos) || ' productos, ' || (SELECT count(*) FROM movimientos_inventario) || ' movimientos.'"
echo "Volcado guardado en $ARCHIVO"
