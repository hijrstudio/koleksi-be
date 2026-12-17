#!/usr/bin/env bash
# Backup ke ~/backups. Pasang di crontab:
#   30 2 * * * bash ~/koleksi/be/deploy/backup.sh >> ~/backups/backup.log 2>&1
#
#   DB (MariaDB Webuzo) : tiap hari, simpan BACKUP_DB_DAYS hari (default 14). Kecil (±1 MB/hari).
#   File upload (storage): seminggu sekali (BACKUP_STORAGE_WEEKDAY, 1=Senin … 7=Minggu, default 7), simpan
#                          BACKUP_STORAGE_KEEP salinan terakhir (default 2). Ukurannya GB (video, PDF, foto) dan
#                          jarang berubah: disalin tiap hari 14 hari akan memenuhi disk 40 GB.
#                          Belum ada salinan sama sekali → langsung dibuat hari itu.
#
# Ditulis ke file .part lalu di-rename setelah berhasil; salinan lama baru dihapus SETELAH yang baru berhasil.
# Sisa disk dicek dulu: tidak cukup → backup storage dilewati (dicatat), disk tidak dibiarkan penuh.
# Salin juga ke luar VPS (mis. `rclone copy ~/backups r2:koleksi-backup`), backup di disk yang sama tidak cukup.
set -euo pipefail
cd "$(dirname "$0")"
set -a; . ./.env; set +a

dir=~/backups
stamp=$(date +%F_%H%M)
db_days=${BACKUP_DB_DAYS:-14}
storage_keep=${BACKUP_STORAGE_KEEP:-2}
storage_weekday=${BACKUP_STORAGE_WEEKDAY:-7}
mkdir -p "$dir"

cnf=$(mktemp)
trap 'rm -f "$cnf" "$dir"/*.part' EXIT
chmod 600 "$cnf"

# --- Database --------------------------------------------------------------------------------------------
dump=$(command -v mysqldump || command -v mariadb-dump || ls /usr/local/apps/mariadb*/bin/mariadb-dump 2>/dev/null | head -1)
# Password lewat file sementara, bukan argumen (tidak terlihat di `ps`)
printf '[client]\nhost=%s\nport=%s\nuser=%s\npassword=%s\n' "${DB_HOST:-127.0.0.1}" "${DB_PORT:-3306}" "$DB_USERNAME" "$DB_PASSWORD" > "$cnf"
"$dump" --defaults-extra-file="$cnf" --single-transaction --routines --triggers "$DB_DATABASE" | gzip > "$dir/db_$stamp.sql.gz.part"
mv "$dir/db_$stamp.sql.gz.part" "$dir/db_$stamp.sql.gz"
find "$dir" -maxdepth 1 -name 'db_*.sql.gz' -mtime +"$db_days" -delete
echo "backup db $stamp ok"

# --- File upload (storage) -------------------------------------------------------------------------------
latest=$(ls -1t "$dir"/storage_*.tar.gz 2>/dev/null | head -1 || true)
if [ -n "$latest" ] && [ "$(date +%u)" != "$storage_weekday" ]; then
  echo "backup storage dilewati (jadwal mingguan, terakhir: $(basename "$latest"))"
  exit 0
fi

# Perlu ruang ±1,2× salinan terakhir (atau 5 GB kalau belum ada), plus cadangan 2 GB untuk sistem
if [ -n "$latest" ]; then
  need_kb=$(( $(du -k "$latest" | cut -f1) * 12 / 10 + 2097152 ))
else
  need_kb=$(( 5242880 + 2097152 ))
fi
free_kb=$(df -Pk "$dir" | awk 'NR==2 {print $4}')
if [ "$free_kb" -lt "$need_kb" ]; then
  echo "backup storage DILEWATI: sisa disk $((free_kb / 1024)) MB, perlu ±$((need_kb / 1024)) MB"
  exit 0
fi

if ! docker compose exec -T app tar -czf - -C /app/storage app </dev/null > "$dir/storage_$stamp.tar.gz.part"; then
  echo "backup storage $stamp GAGAL (salinan lama tetap disimpan)"
  exit 1
fi
mv "$dir/storage_$stamp.tar.gz.part" "$dir/storage_$stamp.tar.gz"
# Simpan N salinan terbaru, sisanya dihapus
ls -1t "$dir"/storage_*.tar.gz | tail -n +"$((storage_keep + 1))" | xargs -r rm -f
echo "backup storage $stamp ok ($(du -h "$dir/storage_$stamp.tar.gz" | cut -f1))"
