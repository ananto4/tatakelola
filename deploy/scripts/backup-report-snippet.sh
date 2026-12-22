#!/usr/bin/env bash
# ============================================================================
# backup-report-snippet.sh — TEMPLATE GENERIK untuk memberi kemampuan lapor
# ke API Monitor Backup pada cron/script apa pun (cron jenis BARU di masa
# depan tidak butuh perubahan kode aplikasi).
#
# Cara pakai: salin blok fungsi ke skrip cron yang sudah ada, sesuaikan
# STATUS/EXIT_CODE/NOTE + loop unit kerjanya, ganti JOB_KEY & CONFIG. Job
# terdaftar otomatis saat report pertama masuk (field "job"), atau pra-
# registrasi manual via panel Monitor Backup sebelum skrip dipasang.
# ============================================================================

# ---- CONFIG (-edit) ----
APP_URL="https://domain-aplikasi"          # tanpa slash akhir
TOKEN="nila...en"           # dari .env aplikasi (JANGAN di-commit)
JOB_KEY="nama-cron-kedua"                   # unik per skrip/server
HOST_LABEL="$(hostname -s 2>/dev/null || echo pelapor)"
LOG_FILE="${LOG_FILE:-/var/log/nama-cron.log}"

RUN_KEY="$(cat /proc/sys/kernel/random/uuid 2>/dev/null || date +%s%N)"
STARTED_AT="$(date '+%Y-%m-%d %H:%M:%S')"
TARGETS_JSON=""

# Sanitasi string untuk JSON: buang karakter kontrol, escape backslash & kutip, potong 200.
json_escape() { printf '%s' "${1:-}" | tr -d '\000-\037\177' | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g' | head -c 200; }

# append_target "<sumber>" "<tujuan|->" "ok|fail" <exit_code|-> "[pesan]"
append_target() {
    local obj="{\"source\":\"$(json_escape "$1")\",\"dest\":\"$(json_escape "${2:--}")\",\"status\":\"$3\""
    [ "${4:--}" != "-" ] && obj="$obj,\"exit_code\":$4"
    [ -n "${5:-}" ] && obj="$obj,\"message\":\"$(json_escape "$5")\""
    obj="$obj}"
    [ -n "$TARGETS_JSON" ] && TARGETS_JSON="$TARGETS_JSON,"
    TARGETS_JSON="$TARGETS_JSON$obj"
}

# kirim_laporan <status:ok|failed|skipped|error> <exit_code> "<note>"
kirim_laporan() {
    local scheme="Bearer"
    local payload
    payload=$(printf '{"job":"%s","run_key":"%s","status":"%s","source_host":"%s","started_at":"%s","finished_at":"%s","exit_code":%s,"note":"%s","targets":[%s]}' \
        "$(json_escape "$JOB_KEY")" "$RUN_KEY" "$1" "$(json_escape "$HOST_LABEL")" \
        "$STARTED_AT" "$(date '+%Y-%m-%d %H:%M:%S')" "$2" "$(json_escape "$3")" "$TARGETS_JSON")
    curl -sS --max-time 15 --connect-timeout 5 -X POST "$APP_URL/api/v1/backup/report" \
        -H "Content-Type: application/json" -H "Authorization: $scheme $TOKEN" -d "$payload" \
        >>"$LOG_FILE" 2>&1 || echo "[WARN] report gagal terkirim — exit code skrip tetap otoritatif" >>"$LOG_FILE"
}

# ---- CONTOH PENGIKATAN DI SKIP ANDA (pseudocode) ----
# STATUS="ok"; EXIT_CODE=0; NOTE="selesai"
# ... jalankan pekerjaan; per unit kerja: append_target ... atau EXIT_CODE+=1 ...
# [ "$EXIT_CODE" -gt 0 ] && STATUS="failed"
# kirim_laporan "$STATUS" "$EXIT_CODE" "$NOTE"
# exit "$EXIT_CODE"