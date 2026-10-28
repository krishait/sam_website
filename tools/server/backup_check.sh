#!/bin/bash
# Daily backup check for the GAME host: is there a fresh archive, does it unpack, and does each server's database
# in it still have about as many characters as at the previous check? Uses the export script's dry run (game_export_roles.sh
# backup <archive>: unpacks to a temp folder, runs the db tool read-only, sends nothing, cleans up). Alerts go to the
# site's admins like disk_guard.sh. Optional retention of old archives (DRY_RUN=1 by default: only lists them).
#   cron (once a day, after the :30 archive):  50 3 * * *  /opt/sam/backup_check.sh >> /var/log/sam_backup_check.log 2>&1
set -uo pipefail

# ---------------- settings ----------------
HOST_NAME=$(hostname -s 2>/dev/null || hostname)
ARCHIVE_GLOB='/www/backup/path/export/path_export_*.tar.gz'  # the hourly archives (path_export_YYYYMMDD_HHMMSS_xxx.tar.gz)
MAX_AGE_HOURS=2                                   # the newest one must be younger than this (made every hour at :30)
# The export script of each server (with its CLUSTER/DB_DIR) and a name for it. Its dry run prints "listrole: N roles".
# Each one finds its own db home in the archive (dbf1, dbf2, cross) by the home_dir of its gamesys.conf.
CHECKS='server1:/data/game_export_roles_server1.sh server2:/data/game_export_roles_server2.sh'
MIN_SHARE=90                                      # fewer roles than this % of the previous check = alert
SITE_URL=https://test.snmo.fun
API_SECRET=''
STATE_DIR=/var/lib/sam_backup_check
# Retention: keep every archive of the last KEEP_HOURS hours, then the newest of each day for KEEP_DAYS days and of each
# week for KEEP_WEEKS weeks; DRY_RUN=1 only lists.
RETENTION=0
KEEP_HOURS=48
KEEP_DAYS=14
KEEP_WEEKS=8
DRY_RUN=1
# -------------------------------------------

log() { echo "$(date '+%F %T') $*"; }
mkdir -p "$STATE_DIR" || { log "cannot create $STATE_DIR"; exit 1; }

alert() { # level subject text
    local body ts sig resp text
    text=$(printf '%s' "$3" | tr -d '"\\' | tr '\n\r\t' '   ')   # stays valid JSON
    body=$(printf '{"level":"%s","host":"%s","subject":"%s","text":"%s"}' "$1" "$HOST_NAME" "$2" "$text")
    if [ -z "$SITE_URL" ] || [ ${#API_SECRET} -lt 32 ]; then
        log "alert (not sent, no SITE_URL/API_SECRET): $1 $2: $3"
        return
    fi
    ts=$(date +%s)
    sig=$( { printf '%s\n' "$ts"; printf '%s' "$body"; } | openssl dgst -sha256 -hmac "$API_SECRET" | awk '{print $NF}')
    resp=$(curl -sS --max-time 20 -X POST -H "X-Timestamp: $ts" -H "X-Signature: $sig" -H 'Content-Type: application/octet-stream' \
        --data-binary "$body" "$SITE_URL/api/server/alert" 2>&1 || true)
    log "alert $1 $2 sent -> $resp"
}

# shellcheck disable=SC2086
NEWEST=$(ls -1t $ARCHIVE_GLOB 2>/dev/null | head -1)
if [ -z "$NEWEST" ]; then
    alert crit backup "no backup archive found ($ARCHIVE_GLOB)"
    exit 1
fi
AGE_H=$(( ($(date +%s) - $(stat -c %Y "$NEWEST")) / 3600 ))
SIZE_MB=$(( $(stat -c %s "$NEWEST") / 1048576 ))
log "newest archive: $NEWEST (${SIZE_MB} MB, ${AGE_H} h old)"
PROBLEMS=''
[ "$AGE_H" -lt "$MAX_AGE_HOURS" ] || PROBLEMS="$PROBLEMS newest archive is ${AGE_H} h old;"
if ! gzip -t "$NEWEST" 2>/dev/null; then
    PROBLEMS="$PROBLEMS archive is damaged (gzip -t failed);"
fi

# Each server's database inside the archive: role count vs the previous check.
if [ -z "$PROBLEMS" ]; then
    for C in $CHECKS; do
        NAME=${C%%:*}
        SCRIPT=${C#*:}
        if [ ! -x "$SCRIPT" ]; then
            PROBLEMS="$PROBLEMS $NAME: no export script $SCRIPT;"
            continue
        fi
        for TRY in 1 2 3 4 5 6; do   # the hourly export of the same server holds its lock: wait (up to 30 min)
            OUT=$("$SCRIPT" backup "$NEWEST" 2>&1)   # a dry run: nothing is sent
            case "$OUT" in *'previous run still going'*) log "$NAME: export running, waiting"; sleep 300 ;; *) break ;; esac
        done
        N=$(printf '%s\n' "$OUT" | sed -n 's/.*listrole: \([0-9][0-9]*\) roles.*/\1/p' | tail -1)
        PREV=$(cat "$STATE_DIR/roles.$NAME" 2>/dev/null || echo 0)
        if [ -z "$N" ]; then
            PROBLEMS="$PROBLEMS $NAME: the db tool could not read the backup ($(printf '%s' "$OUT" | tail -1 | tr -d '"\\' | cut -c1-120));"
        elif [ "$PREV" -gt 0 ] && [ $((N * 100)) -lt $((PREV * MIN_SHARE)) ]; then
            PROBLEMS="$PROBLEMS $NAME: only $N roles (previous check $PREV);"
        else
            log "$NAME: $N roles (previous check $PREV)"
            echo "$N" > "$STATE_DIR/roles.$NAME"
        fi
    done
fi

if [ -n "$PROBLEMS" ]; then
    alert crit backup "backup check failed for $(basename "$NEWEST"):$PROBLEMS"
else
    log "backup OK: $(basename "$NEWEST")"
    [ -e "$STATE_DIR/failed" ] && alert ok backup "backup OK again: $(basename "$NEWEST")"
fi
if [ -n "$PROBLEMS" ]; then touch "$STATE_DIR/failed"; else rm -f "$STATE_DIR/failed"; fi

# Retention by the time in the name (YYYYMMDD_HHMMSS), newest first: everything of the last KEEP_HOURS hours, then the
# newest of each day for KEEP_DAYS days, then the newest of each week for KEEP_WEEKS weeks.
if [ "$RETENTION" = 1 ]; then
    declare -A DAY_KEPT=() WEEK_KEPT=()
    NOW=$(date +%s)
    FREED=0
    COUNT=0
    KEPT=0
    # shellcheck disable=SC2086
    for F in $(ls -1 $ARCHIVE_GLOB 2>/dev/null | sort -r); do
        T=$(basename "$F" | grep -oE '_[0-9]{8}_[0-9]{6}_' | head -1)
        [ -n "$T" ] || continue
        D=${T:1:8}
        AT=$(date -d "$D ${T:10:2}:${T:12:2}:${T:14:2}" +%s 2>/dev/null) || continue
        HOURS=$(( (NOW - AT) / 3600 ))
        DAYS=$(( HOURS / 24 ))
        WEEK=$(date -d "$D" +%G-%V)
        # A kept archive covers its day and its week (newest first, so it is the newest of both).
        if [ "$HOURS" -lt "$KEEP_HOURS" ] \
            || { [ "$DAYS" -lt "$KEEP_DAYS" ] && [ -z "${DAY_KEPT[$D]:-}" ]; } \
            || { [ "$DAYS" -lt $((KEEP_WEEKS * 7)) ] && [ -z "${WEEK_KEPT[$WEEK]:-}" ]; }; then
            DAY_KEPT[$D]=1; WEEK_KEPT[$WEEK]=1; KEPT=$((KEPT + 1)); continue
        fi
        FREED=$((FREED + $(stat -c %s "$F")))
        COUNT=$((COUNT + 1))
        if [ "$DRY_RUN" = 1 ]; then
            log "retention (dry run): would delete $F"
        else
            rm -f -- "$F" && log "retention: deleted $F"
        fi
    done
    log "retention$([ "$DRY_RUN" = 1 ] && echo ' (dry run)'): $KEPT kept, $COUNT $([ "$DRY_RUN" = 1 ] && echo 'would be deleted' || echo deleted), $((FREED / 1048576)) MB"
fi
