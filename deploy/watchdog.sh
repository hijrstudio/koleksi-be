#!/usr/bin/env bash
# Watchdog container app & fe — dijalankan cron tiap 2 menit (README "Watchdog").
#
# Kenapa perlu: di OpenVZ, saat batas thread penuh, proses bisa crash (mis. Next.js exit 139) dan start ulang
# otomatis Docker ikut gagal ("OCI runtime create failed ... runc exit 134"). Setelah itu Docker BERHENTI
# mencoba, sehingga container mati sampai dinyalakan manual (pernah ±12 jam, 16 Des 2026).
#
# Yang dicek tiap jalan:
#   1. container tidak berjalan / tidak ada         → `docker compose up -d <svc>` (gagal → dicoba lagi 2 menit kemudian)
#   2. fe berjalan tapi http://127.0.0.1:3000 tidak menjawab, atau app "unhealthy",
#      FAIL_LIMIT kali berturut-turut (±6 menit)    → container di-restart
#
# Ringan: tanpa container tambahan; GOMAXPROCS=1 supaya CLI docker tidak membuat banyak thread.
# Tidak berjalan saat deploy.sh sedang jalan (lock yang sama), jadi tidak bentrok dengan penggantian container.
set -uo pipefail
cd "$(dirname "$0")"

LOG="${WATCHDOG_LOG:-$HOME/koleksi-watchdog.log}"
STATE_DIR="${WATCHDOG_STATE_DIR:-/tmp/koleksi-watchdog}"
FAIL_LIMIT="${WATCHDOG_FAIL_LIMIT:-3}"
FE_URL="http://127.0.0.1:${FE_PORT:-3000}/"

export GOMAXPROCS=1
mkdir -p "$STATE_DIR"

log() { echo "$(date '+%Y-%m-%d %H:%M:%S') $*" >> "$LOG"; }

# Log tidak membesar tanpa batas: simpan ±1 MB terakhir
if [ -f "$LOG" ] && [ "$(stat -c %s "$LOG" 2>/dev/null || echo 0)" -gt 1048576 ]; then
  tail -c 524288 "$LOG" > "$LOG.tmp" && mv "$LOG.tmp" "$LOG"
fi

# Deploy sedang berjalan → lewati (deploy.sh memegang lock ini selama mengganti container)
exec 9>/tmp/koleksi-deploy.lock
flock -n 9 || exit 0

# Hitungan gagal berturut-turut per service (disimpan antar-run cron)
fail_count() { cat "$STATE_DIR/$1.fail" 2>/dev/null || echo 0; }
set_fail() { echo "$2" > "$STATE_DIR/$1.fail"; }

check() {
  local svc=$1 cid running health ok
  cid=$(docker compose ps -a -q "$svc" </dev/null 2>/dev/null)
  running=$([ -n "$cid" ] && docker inspect -f '{{.State.Running}}' "$cid" 2>/dev/null)

  if [ "$running" != "true" ]; then
    local why="tidak ada"
    [ -n "$cid" ] && why=$(docker inspect -f 'status={{.State.Status}} exit={{.State.ExitCode}} oom={{.State.OOMKilled}} error={{.State.Error}}' "$cid" 2>/dev/null)
    log "$svc mati ($why) -> up -d"
    if docker compose up -d --no-deps "$svc" </dev/null >> "$LOG" 2>&1; then
      log "$svc dinyalakan"
    else
      log "$svc GAGAL dinyalakan, dicoba lagi run berikutnya"
    fi
    set_fail "$svc" 0
    return
  fi

  # Berjalan: pastikan juga benar-benar melayani
  if [ "$svc" = fe ]; then
    curl -s -o /dev/null -m 10 "$FE_URL" && ok=1 || ok=0
  else
    health=$(docker inspect -f '{{if .State.Health}}{{.State.Health.Status}}{{end}}' "$cid" 2>/dev/null)
    [ "$health" = unhealthy ] && ok=0 || ok=1
  fi

  if [ "$ok" = 1 ]; then
    [ "$(fail_count "$svc")" = 0 ] || { log "$svc normal kembali"; set_fail "$svc" 0; }
    return
  fi

  local n=$(( $(fail_count "$svc") + 1 ))
  set_fail "$svc" "$n"
  log "$svc berjalan tapi tidak sehat ($n/$FAIL_LIMIT)"
  if [ "$n" -ge "$FAIL_LIMIT" ]; then
    log "$svc -> restart"
    docker compose restart "$svc" </dev/null >> "$LOG" 2>&1 || log "$svc GAGAL di-restart, dicoba lagi run berikutnya"
    set_fail "$svc" 0
  fi
}

check app
check fe
