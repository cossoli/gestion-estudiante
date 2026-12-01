# Copias de seguridad de sysifdc

`scripts/backup.sh` hace, cada vez que corre:

- **Base de datos:** `sysifdc_db_AAAA-MM-DD_HHMM.sql.gz` (pg_dump comprimido). Verifica que el
  archivo esté completo antes de guardarlo.
- **PDF de ingresantes** (`backend/uploads`): `sysifdc_uploads_….tar.gz`, solo los domingos.
- Guarda las copias de los **últimos 14 días** en `/home/dario/backups/sysifdc` y borra las más viejas.
- Anota cada copia (o error) en `/home/dario/backups/sysifdc/backup.log`.

Las copias tienen datos personales de estudiantes: solo las puede leer el usuario `dario`.
**Nunca se suben a GitHub.**

## Instalar (una sola vez, en svr2, como root)

```bash
chmod +x /home/juani/sysifdc/scripts/backup.sh
/home/juani/sysifdc/scripts/backup.sh          # primera copia, para probar
echo '17 3 * * * root /home/juani/sysifdc/scripts/backup.sh >/dev/null 2>&1' > /etc/cron.d/sysifdc-backup
```

Desde ahí corre todos los días a las 3:17.

## Revisar que ande

```bash
tail /home/dario/backups/sysifdc/backup.log
ls -lh /home/dario/backups/sysifdc
```

## Bajar las copias a la PC (copia fuera del servidor)

Si el disco de svr2 falla, las copias que están en svr2 se pierden con él. Desde la PC, cada tanto:

```bash
rsync -av dario@100.119.251.53:/home/dario/backups/sysifdc/ ~/backups-sysifdc/
```

## Probar que una copia se puede restaurar (sin tocar la base real)

```bash
docker exec ifdc_db sh -c 'createdb -U "$POSTGRES_USER" prueba_restauracion'
zcat /home/dario/backups/sysifdc/sysifdc_db_<FECHA>.sql.gz \
  | docker exec -i ifdc_db sh -c 'psql -q -U "$POSTGRES_USER" -d prueba_restauracion' >/dev/null
docker exec ifdc_db sh -c 'psql -U "$POSTGRES_USER" -d prueba_restauracion -c "select count(*) from estudiantes;"'
docker exec ifdc_db sh -c 'dropdb -U "$POSTGRES_USER" prueba_restauracion'
```

## Restaurar de verdad

Reemplaza **todos** los datos actuales por los de la copia. Antes, hacé una copia del estado
actual (`scripts/backup.sh`) y pará la API para que nadie escriba mientras tanto:

```bash
docker compose stop api
docker exec ifdc_db sh -c 'dropdb -U "$POSTGRES_USER" "$POSTGRES_DB" && createdb -U "$POSTGRES_USER" "$POSTGRES_DB"'
zcat /home/dario/backups/sysifdc/sysifdc_db_<FECHA>.sql.gz \
  | docker exec -i ifdc_db sh -c 'psql -q -U "$POSTGRES_USER" -d "$POSTGRES_DB"'
docker compose start api
```
