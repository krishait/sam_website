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
BACKUP_GLOB='/export/backup/*'              # SOURCE=backup: folders like /export/backup/<x>/YYYYMMDD-000*
SITE_URL=https://test.snmo.fun              # site that receives the list (HTTP mode)
API_SECRET=''                               # the same value as 'api' => ['secret' => ...] in the site's config.php
SITE_DIR=''                                 # site on THIS host? path to sam_v3: the file is imported directly, no HTTP
# Extra lists of the db tool, sent as they are (Admin > Game shows the first lines of each; mounts, gems, items and souls
# feed the rankings). Empty = only characters. Any `list...` command of the tool is accepted by the site, e.g.
# listrolemount listrolegem listroleitem listroleequipsoul listrolerune listleague listleaguename (guilds).
# An argument goes after a colon: listrolerune needs the minimum level (listrolerune:1).
EXTRA='listleague listleaguename listrolemount listrolegem listroleitem listroleequipsoul listrolerune:1'
# -------------------------------------------

[ -x "$DB_DIR/db" ] || { echo "$(date '+%F %T') no db tool in $DB_DIR"; exit 1; }
WORK=$(mktemp -d /tmp/sam_roles.XXXXXX)
trap 'rm -rf "$WORK"' EXIT

# The tool and the small files it loads (default roles, configs); the database itself goes to $WORK/dbhome.
find "$DB_DIR" -maxdepth 1 -type f -exec cp -p {} "$WORK/" \;
HOME_DIR=$(awk -F= '/^[ \t]*home_dir/ {gsub(/[ \t]/, "", $2); print $2}' "$DB_DIR/gamesys.conf")
DATA_DIR=$(awk -F= '/^[ \t]*data_dir/ {gsub(/[ \t]/, "", $2); print $2}' "$DB_DIR/gamesys.conf")
TLOG_DIR=$(awk -F= '/^[ \t]*tlog_dir/ {gsub(/[ \t]/, "", $2); print $2}' "$DB_DIR/gamesys.conf")
mkdir -p "$WORK/dbhome" "$WORK/backup"

if [ "$SOURCE" = backup ]; then
    SRC=$(ls -d $BACKUP_GLOB/????????-000* 2>/dev/null | sort | tail -1 || true)
    [ -n "$SRC" ] || { echo "$(date '+%F %T') no backup found in $BACKUP_GLOB"; exit 1; }
    cp -r "$SRC"/. "$WORK/dbhome/"
else
    # Hot copy in Berkeley DB order: data files first, then logs, so the copy can be recovered consistently.
    cp -r "$HOME_DIR/$DATA_DIR" "$WORK/dbhome/$DATA_DIR"
    cp -r "$HOME_DIR/$TLOG_DIR" "$WORK/dbhome/$TLOG_DIR"
fi

# Private config: database, backups and the lock files the game server uses all moved into $WORK.
sed -i \
    -e "s#^\([ \t]*home_dir[ \t]*=\).*#\1 $WORK/dbhome#" \
    -e "s#^\([ \t]*backupdir[ \t]*=\).*#\1 $WORK/backup#" \
    -e "s#^\([ \t]*backup_lockfile[ \t]*=\).*#\1 $WORK/.lockdb#" \
    -e "s#^\([ \t]*quit_lockfile[ \t]*=\).*#\1 $WORK/.quitdb#" \
    "$WORK/gamesys.conf"

cd "$WORK"
nice -n 19 ./db gamesys.conf listrole > roles.csv 2> listrole.err || true
if ! head -1 roles.csv | grep -q '^roleid,accountid,'; then
    echo "$(date '+%F %T') listrole failed: $(head -c 300 listrole.err)"
    exit 1
fi
ROWS=$(($(wc -l < roles.csv) - 1))

# Extra lists from the same copy (each one optional: a failing one is skipped and logged).
for ITEM in $EXTRA; do
    KIND=${ITEM%%:*}
    ARG=$([ "$ITEM" != "$KIND" ] && echo "${ITEM#*:}" || true)
    # shellcheck disable=SC2086
    if nice -n 19 ./db gamesys.conf "$KIND" $ARG > "$KIND.txt" 2> "$KIND.err" && [ -s "$KIND.txt" ]; then
        echo "$(date '+%F %T') $KIND: $(wc -l < "$KIND.txt") lines, $(wc -c < "$KIND.txt") bytes"
        gzip -9 "$KIND.txt"
    else
        # The tool writes its messages in GBK; the last lines say why it stopped.
        echo "$(date '+%F %T') $KIND failed: $(tail -c 400 "$KIND.err" | iconv -f GBK -t UTF-8 -c 2>/dev/null || tail -c 400 "$KIND.err")"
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
            echo "$(date '+%F %T') cluster $CLUSTER: $KIND saved"
        else
            local ts sig resp
            ts=$(date +%s)
            sig=$( { printf '%s\n' "$ts"; cat "$KIND.txt.gz"; } | openssl dgst -sha256 -hmac "$API_SECRET" | awk '{print $NF}')
            resp=$(curl -sS --max-time 300 -X POST \
                -H "X-Timestamp: $ts" -H "X-Signature: $sig" -H 'Content-Type: application/octet-stream' \
                --data-binary @"$KIND.txt.gz" "$SITE_URL/api/characters/extra?cluster=$CLUSTER&kind=$KIND")
            # {"ok":true,"lines":N} = stored; {"ok":false,"error":...} says why the site refused it.
            echo "$(date '+%F %T') cluster $CLUSTER: $KIND sent ($(wc -c < "$KIND.txt.gz") bytes gzip) -> $resp"
        fi
    done
}

if [ -n "$SITE_DIR" ]; then
    php "$SITE_DIR/bin/import_roles.php" "$CLUSTER" roles.csv
    send_extra
    exit 0
fi

[ ${#API_SECRET} -ge 32 ] || { echo "$(date '+%F %T') API_SECRET is not set"; exit 1; }
gzip -9 roles.csv
TS=$(date +%s)
SIG=$( { printf '%s\n' "$TS"; cat roles.csv.gz; } | openssl dgst -sha256 -hmac "$API_SECRET" | awk '{print $NF}')
RESP=$(curl -sS --max-time 300 -X POST \
    -H "X-Timestamp: $TS" -H "X-Signature: $SIG" -H 'Content-Type: application/octet-stream' \
    --data-binary @roles.csv.gz "$SITE_URL/api/characters/import?cluster=$CLUSTER")
echo "$(date '+%F %T') cluster $CLUSTER: $ROWS roles sent -> $RESP"
send_extra
