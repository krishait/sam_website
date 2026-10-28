#!/bin/bash
# Disk guard for the GAME host: watches free space where the game DB, the servers and the backups live, warns the
# site's admins (banner in Admin, notification, e-mail) and, only if AUTO_STOP=1, stops the game servers cleanly
# before the disk is full (a full disk while the db writes is what broke the Lumina and cross databases).
#   cron:  */5 * * * *  /opt/sam/disk_guard.sh >> /var/log/sam_disk_guard.log 2>&1
# Test without a real disk:  FAKE_DF='/dev/x 100 95 5 95% /export' ./disk_guard.sh  (a normal run then closes it)
set -uo pipefail

# ---------------- settings ----------------
HOST_NAME=$(hostname -s 2>/dev/null || hostname)                    # shown in the alert
PATHS='/export/dbf /data /www/backup / /tmp'  # what to watch (the filesystem of each; one alert per filesystem)
WARN=85                                     # % used: warning
CRIT=93                                     # % used: critical
SITE_URL=https://test.snmo.fun              # the site (Admin shows the alerts); empty = log only
API_SECRET=''                               # the same value as 'api' => ['secret' => ...] in the site's config.php
AUTO_STOP=0                                 # 1 = at CRIT stop server1, server2, cross (game lines, then net, db last)
BASE_DIR=/data                              # where servman.sh keeps server1/server2/cross
SERVERS='server1 server2 cross'             # stop order: the servers first, cross last
STATE_DIR=/var/lib/sam_disk_guard           # last level per filesystem, last alert time, "stopped" flag
REPEAT=3600                                 # the same level again at most once an hour
# -------------------------------------------

log() { echo "$(date '+%F %T') $*"; }
mkdir -p "$STATE_DIR" || { log "cannot create $STATE_DIR"; exit 1; }

# Signed POST like the export script: X-Signature = HMAC-SHA256(secret, "<ts>\n<body>").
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

df_line() { # path -> "filesystem size used avail pct mount" (POSIX df), FAKE_DF for tests
    if [ -n "${FAKE_DF:-}" ]; then echo "$FAKE_DF"; return; fi
    df -P "$1" 2>/dev/null | awk 'NR==2 {print "fs", $(NF-4), $(NF-3), $(NF-2), $(NF-1), $NF}'   # a device name may have spaces
}

# Clean stop, the same commands as servman.sh (stop_gs, then stop_net), the db last and waited for.
stop_servers() {
    local srv n
    for srv in $SERVERS; do
        log "AUTO_STOP: stopping game lines of $srv"
        pkill -f "$BASE_DIR/$srv/game/gs" 2>/dev/null
    done
    sleep 15
    for srv in $SERVERS; do
        for p in ctrl gate query; do killall "$BASE_DIR/$srv/net/$p/$p" 2>/dev/null && log "$srv $p stopped"; done
    done
    sleep 5
    for srv in $SERVERS; do
        killall "$BASE_DIR/$srv/net/db/db" 2>/dev/null && log "$srv db: stop sent"
        for n in $(seq 1 60); do # up to 2 minutes for the db to write and exit
            pgrep -f "$BASE_DIR/$srv/net/db/db" >/dev/null || break
            sleep 2
        done
        pgrep -f "$BASE_DIR/$srv/net/db/db" >/dev/null && log "$srv db still running after 2 min (not killed)" || log "$srv db stopped"
    done
}

SEEN=' '
KEYS=' '
for p in $PATHS; do
    [ -e "$p" ] || continue
    read -r fs size used avail pct mount <<< "$(df_line "$p")"
    [ -n "${mount:-}" ] || { log "no df for $p"; continue; }
    case "$SEEN" in *" $mount "*) continue ;; esac   # one filesystem holds several paths
    SEEN="$SEEN$mount "
    pct=${pct%\%}
    key=$(echo "$mount" | tr '/' '_')
    level=ok
    [ "$pct" -ge "$WARN" ] && level=warn
    [ "$pct" -ge "$CRIT" ] && level=crit
    prev=$(cat "$STATE_DIR/level$key" 2>/dev/null || echo ok)
    last=$(cat "$STATE_DIR/at$key.$level" 2>/dev/null || echo 0)
    now=$(date +%s)
    text="disk $mount ($p): ${pct}% used, $((avail / 1024)) MB free"
    if [ "$level" != ok ]; then
        log "$level: $text"
        if [ "$level" != "$prev" ] || [ $((now - last)) -ge "$REPEAT" ]; then
            alert "$level" "disk:$mount" "$text"
            echo "$now" > "$STATE_DIR/at$key.$level"
        fi
        if [ "$level" = crit ] && [ "$AUTO_STOP" = 1 ] && [ ! -e "$STATE_DIR/stopped" ]; then
            alert crit "autostop" "disk $mount ${pct}% used: stopping the game servers ($SERVERS)"
            stop_servers
            date '+%F %T' > "$STATE_DIR/stopped"   # once: start them again by hand (servman.sh), then rm this file
        fi
    elif [ "$prev" != ok ]; then
        log "back to normal: $text"
        alert ok "disk:$mount" "back to normal: $text"
    fi
    echo "$level" > "$STATE_DIR/level$key"
    KEYS="$KEYS$key "
done

# A filesystem no longer watched (or the FAKE_DF test's made-up mount): close its alert so the banner goes away.
if [ -z "${FAKE_DF:-}" ]; then
    for f in "$STATE_DIR"/level_*; do
        [ -e "$f" ] || continue
        key=${f#"$STATE_DIR"/level}
        case "$KEYS" in *" $key "*) continue ;; esac
        mount=$(echo "$key" | tr '_' '/')
        [ "$(cat "$f")" != ok ] && alert ok "disk:$mount" "back to normal: disk $mount is not watched any more"
        rm -f "$f" "$STATE_DIR/at$key".*
    done
fi
