#!/usr/bin/env bash
# Respaldo de la base de producción: uno por día de la semana (se guardan 7).
# Copiar a /home/ubuntu/respaldar.sh (chmod +x). Cron del usuario ubuntu (hora del servidor = UTC; 07:00 UTC = 02:00 Ecuador,
# antes del snapshot automático, que así también se lleva los respaldos):
#   0 7 * * * /home/ubuntu/respaldar.sh >> /home/ubuntu/respaldos/respaldos.log 2>&1
set -euo pipefail

cd /opt/rm-sports
DEST=/home/ubuntu/respaldos
DIA=$(date +%a)
mkdir -p "$DEST"
TMP="$DEST/.respaldo-$DIA.tmp"

docker compose -f docker-compose.prod.yml exec -T db \
  sh -c 'pg_dump -U "$POSTGRES_USER" "$POSTGRES_DB"' </dev/null | gzip > "$TMP"

# Un volcado completo termina con esta línea; si no está, no se reemplaza el anterior.
if ! gunzip -c "$TMP" | tail -n 5 | grep -q "PostgreSQL database dump complete"; then
  rm -f "$TMP"
  echo "$(date -Is) ERROR: respaldo incompleto, se conserva el anterior"
  exit 1
fi

mv "$TMP" "$DEST/respaldo-$DIA.sql.gz"
echo "$(date -Is) OK respaldo-$DIA.sql.gz $(du -h "$DEST/respaldo-$DIA.sql.gz" | cut -f1)"
