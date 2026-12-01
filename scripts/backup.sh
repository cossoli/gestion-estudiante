#!/usr/bin/env bash
# Copia de seguridad diaria de sysifdc.
#
#   - Base de datos: pg_dump comprimido, todos los días.
#   - PDF de ingresantes (backend/uploads): un .tar.gz los domingos.
#   - Se guardan los últimos DIAS_A_GUARDAR días; los más viejos se borran solos.
#
# Lo corre cron como root (ver scripts/README-backup.md). También se puede correr a mano:
#   sudo /home/juani/sysifdc/scripts/backup.sh
set -euo pipefail

PROYECTO="${PROYECTO:-/home/juani/sysifdc}"
DESTINO="${DESTINO:-/home/dario/backups/sysifdc}"
DIAS_A_GUARDAR="${DIAS_A_GUARDAR:-14}"
CONTENEDOR_DB="${CONTENEDOR_DB:-ifdc_db}"
# Dueño de las copias: así se pueden bajar a la PC con el usuario dario (scp/rsync)
DUENIO="${DUENIO:-dario}"

FECHA="$(date +%Y-%m-%d_%H%M)"
LOG="$DESTINO/backup.log"

mkdir -p "$DESTINO"
chmod 700 "$DESTINO"
umask 077   # las copias tienen datos personales: solo las puede leer el dueño

log() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*" | tee -a "$LOG"; }

# ── Base de datos ──
ARCHIVO_DB="$DESTINO/sysifdc_db_$FECHA.sql.gz"
TEMPORAL="$ARCHIVO_DB.parcial"

# Usa el usuario y la base que ya tiene configurados el contenedor (no lee el .env)
if ! docker exec "$CONTENEDOR_DB" sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" --no-owner' \
     | gzip -9 > "$TEMPORAL"; then
  rm -f "$TEMPORAL"
  log "ERROR: falló pg_dump (¿está corriendo $CONTENEDOR_DB?)"
  exit 1
fi

# Verificar que el archivo esté completo antes de darlo por bueno
if ! gzip -t "$TEMPORAL" || ! zcat "$TEMPORAL" | tail -n 5 | grep -q "PostgreSQL database dump complete"; then
  rm -f "$TEMPORAL"
  log "ERROR: la copia de la base salió incompleta"
  exit 1
fi
mv "$TEMPORAL" "$ARCHIVO_DB"
log "OK base de datos: $(basename "$ARCHIVO_DB") ($(du -h "$ARCHIVO_DB" | cut -f1))"

# ── PDF de ingresantes (domingos) ──
if [ "$(date +%u)" = "7" ] && [ -d "$PROYECTO/backend/uploads" ]; then
  ARCHIVO_PDF="$DESTINO/sysifdc_uploads_$FECHA.tar.gz"
  tar -czf "$ARCHIVO_PDF" -C "$PROYECTO/backend" uploads
  log "OK PDF de ingresantes: $(basename "$ARCHIVO_PDF") ($(du -h "$ARCHIVO_PDF" | cut -f1))"
fi

# ── Borrar copias viejas (solo archivos de este script) ──
BORRADOS=$(find "$DESTINO" -maxdepth 1 -type f \
  \( -name 'sysifdc_db_*.sql.gz' -o -name 'sysifdc_uploads_*.tar.gz' \) \
  -mtime +"$DIAS_A_GUARDAR" -print -delete | wc -l)
[ "$BORRADOS" -gt 0 ] && log "Se borraron $BORRADOS copias de más de $DIAS_A_GUARDAR días"

if id "$DUENIO" >/dev/null 2>&1; then
  chown -R "$DUENIO": "$DESTINO"
fi

exit 0
