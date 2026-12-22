#!/usr/bin/env bash
# ============================================================================
# sync-sipp.sh — cron harian: sinkronisasi data SIPP dari VPS ke server
# aplikasi + laporan hasil eksekusi otomatis ke API Monitor Backup.
#
# CARA PAKAI (template Task 4 modul Monitor Backup website-satker):
#   1. Edit blok CONFIG di bawah (APP_URL, TOKEN, dan target rsync asli).
#   2. Salin ke server pelapor, mis. /opt/scripts/sync-sipp.sh; chmod +x.
#   3. Pasang cron, misal tiap hari 02:15:
#        15 2 * * * /opt/scripts/sync-sipp.sh >> /var/log/sync-sipp.cron.log 2>&1
#   4. TOKEN = nilai backup.api.token dari .env aplikasi (JANGAN di-commit).
#
# Jaminan perilaku:
#   - Exit code skrip tetap otoritatif dari rsync; kegagalan terkirim report
#     hanya WARN ke log lokal (tidak mengubah hasil).
#   - Overlap flock -> mengirim report status "skipped" (bahan deteksi SKIP
#     berurutan di watchdog aplikasi) lalu exit 0.
#   - Galat sebelum loop (SSH/prasyarat gagal) -> report status "error".
#   - Tiap eksekusi memakai run_key UUID baru => retry/replay aman (API
#     idempoten per client_run_key).
# ============================================================================
set -uo pipefail

# ------------------------------ CONFIG (EDIT) ------------------------------
APP_URL="https://GANTI-dengan-domain-aplikasi"  # tanpa slash di akhir
TOKEN="GANT...en"     # dari .env aplikasi
JOB_KEY="sync-sipp"                             # identifier job (unik per skrip/server)
HOST_LABEL="$(hostname -s 2>/dev/null || echo pelapor)"

# Target rsync asli satker — pertahankan struktur/isi sesuai kebutuhan.
# Format baris: "sumber|tujuan"
SYNC_TARGETS=(
    "/backup/|/var/backups/app/"
    "/var/www/html/menpan|/var/www/menpan/"
    "/var/www/html/pendukung|/var/www/pendukung/"
)

LOCK_DIR="/tmp/sync-sipp.lock"
LOG_FILE="${LOG_FILE:-/var/log/sync-sipp.log}"
REPORT_TIMEOUT=15
# ----------------------------------------------------------------------------

STARTED_AT="$(date '+%Y-%m-%d %H:%M:%S')"
FINISHED_AT=""
RUN_KEY="$(cat /proc/sys/kernel/random/uuid 2>/dev/null || (date +%s%N; echo) | md5sum | cut -d' ' -f1)"
TARGETS_JSON=""
STATUS="ok"
EXIT_CODE=0
NOTE=""

log() { echo "[$(date '+%F %T')] $*" >>"$LOG_FILE"; }

# Sanitasi string untuk JSON: buang karakter kontrol, escape backslash & kutip, potong 200 char.
json_escape() {
    printf '%s' "${1:-}" | tr -d '\000-\037\177' | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' | head -c 200
}

# Tambah satu entri target ke akumulator JSON.
# params: $1=sumber $2=tujuan $3=ok|fail $4=exit_code (- bila nihil) $5=pesan (opsional)
append_target() {
    local obj="{\"source\":\"$(json_escape "$1")\",\"dest\":\"$(json_escape "$2")\",\"status\":\"$3\""
    if [ "${4:--}" != "-" ]; then obj="$obj,\"exit_code\":$4"; fi
    if [ -n "${5:-}" ]; then obj="$obj,\"message\":\"$(json_escape "$5")\""; fi
    obj="$obj}"
    if [ -n "$TARGETS_JSON" ]; then TARGETS_JSON="$TARGETS_JSON,"; fi
    TARGETS_JSON="$TARGETS_JSON$obj"
}

# Kirim report ke API Monitor Backup (memakai STATUS/EXIT_CODE/NOTE/TARGETS_JSON global).
send_report() {
    local finished_json="null"
    [ -n "$FINISHED_AT" ] && finished_json="\"$(json_escape "$FINISHED_AT")\""
    local scheme="Bearer"
    local payload
    payload=$(printf '{"job":"%s","run_key":"%s","status":"%s","source_host":"%s","started_at":"%s","finished_at":%s,"exit_code":%s,"note":"%s","targets":[%s]}' \
        "$(json_escape "$JOB_KEY")" "$RUN_KEY" "$STATUS" "$(json_escape "$HOST_LABEL")" \
        "$(json_escape "$STARTED_AT")" "$finished_json" "$EXIT_CODE" "$(json_escape "$NOTE")" "$TARGETS_JSON")

    if curl -sS --max-time "$REPORT_TIMEOUT" --connect-timeout 5 \
        -X POST "$APP_URL/api/v1/backup/report" \
        -H "Content-Type: application/json" \
        -H "Authorization: $scheme $TOKEN" \
        -d "$payload" >>"$LOG_FILE" 2>&1; then
        log "Report terkirim: job=$JOB_KEY status=$STATUS run_key=$RUN_KEY"
    else
        log "WARN: report GAGAL terkirim (jaringan/token?) — exit code rsync tetap otoritatif"
    fi
}

# --------------------- overlap lock -> report skipped ----------------------
mkdir -p "$LOCK_DIR"
exec 9>"$LOCK_DIR/lock"
if ! flock -n 9; then
    STATUS="skipped"
    EXIT_CODE=0
    NOTE="flock overlap — proses sync sebelumnya masih berjalan"
    log "SKIP: $NOTE — kirim report skipped lalu keluar"
    send_report
    exit 0
fi

# ------------------ prasyarat (struktur asli dipertahankan) -----------------
if ! ssh -o BatchMode=yes -o ConnectTimeout=10 pelorsources@example.com "test -d /backup" >>"$LOG_FILE" 2>&1; then
    STATUS="error"
    EXIT_CODE=1
    NOTE="prasyarat gagal: target sumber tidak terjangkau (ssh/test -d)"
    log "ERROR: $NOTE"
    FINISHED_AT="$(date '+%Y-%m-%d %H:%M:%S')"
    send_report
    exit "$EXIT_CODE"
fi

# ------------------------------- loop rsync ---------------------------------
for entry in "${SYNC_TARGETS[@]}"; do
    src="${entry%%|*}"
    dst="${entry##*|}"
    log "RSYNC $src -> $dst"
    if rsync -az --delete --partial -e ssh "$src" "$dst" >>"$LOG_FILE" 2>&1; then
        append_target "$src" "$dst" "ok" "0"
    else
        rc=$?
        EXIT_CODE=$((EXIT_CODE + 1))
        append_target "$src" "$dst" "fail" "$rc" "lihat $LOG_FILE"
        log "FAIL target $src (exit $rc)"
    fi
done

FINISHED_AT="$(date '+%Y-%m-%d %H:%M:%S')"
if [ "$EXIT_CODE" -gt 0 ]; then
    STATUS="failed"
    NOTE="=== Selesai sync (gagal: $EXIT_CODE) ==="
else
    STATUS="ok"
    NOTE="=== Selesai sync (gagal: 0) ==="
fi

send_report
log "Selesai: status=$STATUS exit=$EXIT_CODE run_key=$RUN_KEY"
exit "$EXIT_CODE"