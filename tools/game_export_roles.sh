#!/bin/bash
# Exports every character of one game server and sends the list to the site (characters table).
# Runs on the GAME server host, from cron, e.g. hourly:
#   15 * * * *  /opt/sam/game_export_roles.sh >> /var/log/sam_export_roles.log 2>&1
#
# Safe for the running server: the game DB tool never touches the live database. It works on a COPY,
# either the latest daily backup (SOURCE=backup, like the original export/bin/jymf_laowang.sh) or a fresh
# copy of dbdata + dblogs (SOURCE=copy), with its own gamesys.conf whose paths and lock files point into
# a temp folder. The copy is read by `./db gamesys.conf listrole` and deleted afterwards.
set -euo pipefail

# ---------------- settings ----------------
CLUSTER=1                                   # ServerClusterId of this server on the site (1 = S1-4 Lumina, 2 = Test)
DB_DIR=/data/server1/net/db                 # folder with the game's `db` tool and gamesys.conf (server2: /data/server2/net/db)
SOURCE=copy                                 # copy = fresh copy of the live files (up to date), backup = last daily backup
BACKUP_GLOB='/export/dbf/backup/* /export/backup/*/*'  # SOURCE=backup: where the YYYYMMDD-... backup folders are
SITE_URL=https://test.snmo.fun              # site that receives the list (HTTP mode)
API_SECRET=''                               # the same value as 'api' => ['secret' => ...] in the site's config.php
SITE_DIR=''                                 # site on THIS host? path to sam_v3: the file is imported directly, no HTTP
# Extra lists of the db tool, sent as they are (Admin > Game shows the first lines of each; mounts, gems, items and souls
# feed the rankings). Empty = only characters. Any `list...` command of the tool is accepted by the site, e.g.
# listrolemount listrolegem listroleitem listroleequipsoul listrolerune listleague listleaguename (guilds).
# An argument goes after a colon: listrolerune needs the minimum level (listrolerune:1).
EXTRA='listleague listleaguename listrolemount listrolegem listroleitem listroleequipsoul listrolerune:1'
WORK_BASE=/tmp                              # where the temporary DB copy goes (needs 2x the DB size free)
# -------------------------------------------

log() { echo "$(date '+%F %T') cluster $CLUSTER: $*"; }
# The tool writes its messages in GBK; the last lines say why it stopped.
err_tail() { tail -c 400 "$1" | iconv -f GBK -t UTF-8 -c 2>/dev/null || tail -c 400 "$1"; }

[ -x "$DB_DIR/db" ] || { log "no db tool in $DB_DIR"; exit 1; }
# A crashing db run must never fill the disk with core files (the game's servman sets ulimit -c unlimited).
ulimit -c 0
# One run at a time; copies left by a killed run (older than 6 h) are removed.
exec 9> "$WORK_BASE/sam_roles_c$CLUSTER.lock"
flock -n 9 || { log "previous run still going, skipped"; exit 1; }
find "$WORK_BASE" -maxdepth 1 -name 'sam_roles.*' -type d -mmin +360 -exec rm -rf {} + 2>/dev/null || true
LAST_FILE="$WORK_BASE/sam_roles_c$CLUSTER.last"   # role count of the last accepted upload

HOME_DIR=$(awk -F= '/^[ \t]*home_dir/ {gsub(/[ \t]/, "", $2); print $2}' "$DB_DIR/gamesys.conf")
DATA_DIR=$(awk -F= '/^[ \t]*data_dir/ {gsub(/[ \t]/, "", $2); print $2}' "$DB_DIR/gamesys.conf")
TLOG_DIR=$(awk -F= '/^[ \t]*tlog_dir/ {gsub(/[ \t]/, "", $2); print $2}' "$DB_DIR/gamesys.conf")
# One-off run from a chosen backup: game_export_roles.sh backup [/export/dbf/backup/YYYYMMDD-HH...]
# It is a dry run (lists are made and counted, nothing is sent): an old backup must not overwrite the site's
# current characters. SEND=1 in front of the command uploads it anyway.
DRY=0
if [ $# -ge 1 ]; then
    SOURCE=$1
    [ "${SEND:-0}" = 1 ] || DRY=1
fi
if [ "$SOURCE" = backup ]; then
    # Newest folder named YYYYMMDD-... among BACKUP_GLOB (the db server's own ones in backupdir, or the daily copies).
    SRC=${2:-$(ls -d $BACKUP_GLOB 2>/dev/null | grep -E '/[0-9]{8}-[0-9][^/]*$' | awk -F/ '{print $NF "\t" $0}' | sort | tail -1 | cut -f2 || true)}
    [ -n "$SRC" ] && [ -d "$SRC" ] || { log "no backup found in $BACKUP_GLOB"; exit 1; }
    log "source: backup $SRC"
    NEED_KB=$(du -sk "$SRC" | awk '{print $1}')
else
    NEED_KB=$(du -sk "$HOME_DIR/$DATA_DIR" "$HOME_DIR/$TLOG_DIR" | awk '{s += $1} END {print s}')
fi
FREE_KB=$(df -Pk "$WORK_BASE" | awk 'NR == 2 {print $4}')
if [ "$FREE_KB" -lt $((NEED_KB * 2)) ]; then
    log "not enough space in $WORK_BASE: $((FREE_KB / 1024)) MB free, DB is $((NEED_KB / 1024)) MB (needs 2x), nothing done"
    exit 1
fi

WORK=$(mktemp -d "$WORK_BASE/sam_roles.XXXXXX")
trap 'rm -rf "$WORK"' EXIT
# The tool and the small files it loads (default roles, configs); the database itself goes to $WORK/dbhome.
find "$DB_DIR" -maxdepth 1 -type f ! -name 'core*' -exec cp -p {} "$WORK/" \;
# Private config: database, backups and the lock files the game server uses all moved into $WORK.
sed -i \
    -e "s#^\([ \t]*home_dir[ \t]*=\).*#\1 $WORK/dbhome#" \
    -e "s#^\([ \t]*backupdir[ \t]*=\).*#\1 $WORK/backup#" \
    -e "s#^\([ \t]*backup_lockfile[ \t]*=\).*#\1 $WORK/.lockdb#" \
    -e "s#^\([ \t]*quit_lockfile[ \t]*=\).*#\1 $WORK/.quitdb#" \
    "$WORK/gamesys.conf"

copy_db() {
    rm -rf "$WORK/dbhome" "$WORK/backup"
    mkdir -p "$WORK/dbhome" "$WORK/backup"
    if [ "$SOURCE" = backup ]; then
        cp -r "$SRC"/. "$WORK/dbhome/"
    else
        # Hot copy in Berkeley DB order: data files first, then logs, so the copy can be recovered consistently.
        cp -r "$HOME_DIR/$DATA_DIR" "$WORK/dbhome/$DATA_DIR"
        cp -r "$HOME_DIR/$TLOG_DIR" "$WORK/dbhome/$TLOG_DIR"
    fi
}

cd "$WORK"
# A hot copy can catch a page the server is writing; then the tool crashes on it. One retry with a fresh copy.
ROLES_OK=0
for TRY in 1 2; do
    copy_db
    RC=0
    nice -n 19 ./db gamesys.conf listrole > roles.csv 2> listrole.err || RC=$?
    if [ "$RC" -eq 0 ] && head -1 roles.csv | grep -q '^roleid,accountid,'; then
        ROLES_OK=1
        break
    fi
    log "listrole try $TRY failed (exit $RC, $(($(wc -l < roles.csv))) lines): $(err_tail listrole.err)"
done
ROWS=$(($(wc -l < roles.csv) - 1))
LAST=$(cat "$LAST_FILE" 2>/dev/null || echo 0)
if [ "$ROLES_OK" = 1 ]; then
    log "listrole: $ROWS roles, $(wc -c < roles.csv) bytes (last accepted: $LAST)"
    # A sharp drop is a broken copy, not players leaving. FORCE=1 sends it anyway.
    if [ "$LAST" -ge 20 ] && [ $((ROWS * 10)) -lt $((LAST * 6)) ] && [ "${FORCE:-0}" != 1 ]; then
        log "only $ROWS roles vs $LAST last time: roles NOT sent (FORCE=1 to send anyway)"
        ROLES_OK=0
    fi
else
    log "listrole failed twice: roles NOT sent"
fi

# Extra lists from the same copy (each one optional: a failing one is skipped and logged).
for ITEM in $EXTRA; do
    KIND=${ITEM%%:*}
    ARG=$([ "$ITEM" != "$KIND" ] && echo "${ITEM#*:}" || true)
    RC=0
    # shellcheck disable=SC2086
    nice -n 19 ./db gamesys.conf "$KIND" $ARG > "$KIND.txt" 2> "$KIND.err" || RC=$?
    if [ "$RC" -eq 0 ] && [ -s "$KIND.txt" ]; then
        log "$KIND: $(wc -l < "$KIND.txt") lines, $(wc -c < "$KIND.txt") bytes"
        gzip -9 "$KIND.txt"
    else
        log "$KIND failed (exit $RC, $(wc -l < "$KIND.txt") lines, not sent): $(err_tail "$KIND.err")"
        rm -f "$KIND.txt"
    fi
done
send_extra() {
    for ITEM in $EXTRA; do
        KIND=${ITEM%%:*}
        [ -f "$KIND.txt.gz" ] || continue
        if [ -n "$SITE_DIR" ]; then
            mkdir -p "$SITE_DIR/storage/data/game_exports"
            cp "$KIND.txt.gz" "$SITE_DIR/storage/data/game_exports/c$CLUSTER-$KIND.txt.gz"
            log "$KIND saved"
        else
            local ts sig resp
            ts=$(date +%s)
            sig=$( { printf '%s\n' "$ts"; cat "$KIND.txt.gz"; } | openssl dgst -sha256 -hmac "$API_SECRET" | awk '{print $NF}')
            resp=$(curl -sS --max-time 300 -X POST \
                -H "X-Timestamp: $ts" -H "X-Signature: $sig" -H 'Content-Type: application/octet-stream' \
                --data-binary @"$KIND.txt.gz" "$SITE_URL/api/characters/extra?cluster=$CLUSTER&kind=$KIND")
            # {"ok":true,"lines":N} = stored; {"ok":false,"error":...} says why the site refused it.
            log "$KIND sent ($(wc -c < "$KIND.txt.gz") bytes gzip) -> $resp"
        fi
    done
}

if [ "$DRY" = 1 ]; then
    log "dry run ($SOURCE): nothing sent (SEND=1 to upload)"
    exit 0
fi
if [ -n "$SITE_DIR" ]; then
    if [ "$ROLES_OK" = 1 ] && php "$SITE_DIR/bin/import_roles.php" "$CLUSTER" roles.csv; then
        echo "$ROWS" > "$LAST_FILE"
    fi
    send_extra
    exit 0
fi

[ ${#API_SECRET} -ge 32 ] || { log "API_SECRET is not set"; exit 1; }
if [ "$ROLES_OK" = 1 ]; then
    gzip -9 roles.csv
    TS=$(date +%s)
    SIG=$( { printf '%s\n' "$TS"; cat roles.csv.gz; } | openssl dgst -sha256 -hmac "$API_SECRET" | awk '{print $NF}')
    RESP=$(curl -sS --max-time 300 -X POST \
        -H "X-Timestamp: $TS" -H "X-Signature: $SIG" -H 'Content-Type: application/octet-stream' \
        --data-binary @roles.csv.gz "$SITE_URL/api/characters/import?cluster=$CLUSTER" || true)
    log "$ROWS roles sent -> $RESP"
    case "$RESP" in *'"ok":true'*) echo "$ROWS" > "$LAST_FILE" ;; esac
fi
send_extra
