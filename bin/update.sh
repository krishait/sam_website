#!/usr/bin/env bash
# sam_v3: one-command update of the live site from git.
#
#   sudo bash bin/update.sh                 # update to origin/main
#   sudo bash bin/update.sh v1.4            # update to a tag, branch or commit
#   sudo bash bin/update.sh --status        # current revision, pending SQL, backups
#   sudo bash bin/update.sh --rollback      # code back to the revision before the last update
#   sudo bash bin/update.sh --rollback --with-db   # ...and restore the database dump made then
#   sudo bash bin/update.sh --init          # only create schema_migrations and mark every sql_*.sql as applied
#
# Every update: lock -> backup (revision + mysqldump of the site DB) -> git fetch -> checkout -> php -l of the
# changed PHP files -> new sql_*.sql (tracked in the schema_migrations table) -> chown -> clear caches -> reload
# php-fpm. A failed step puts the code back on the old revision and says so.
#
# Database credentials are read from config/config.php ('db', or an optional 'deploy_db' => ['user' => ..,
# 'pass' => ..] with CREATE/ALTER/INDEX/DROP rights if the site user has none) into a temporary mysql option file (mode 600, removed on
# exit); they are never printed or passed on the command line.
#
# Settings (environment variables): SAM_BACKUP_DIR (default /www/backup/sam_v3), SAM_KEEP_BACKUPS (default 10),
# SAM_WEB_USER (default www), SAM_REMOTE (default origin), SAM_BRANCH (default main).

set -Eeuo pipefail

# git checkout may rewrite this very file while bash is still reading it: run from a private copy.
if [[ -z "${SAM_UPDATE_REEXEC:-}" ]]; then
    SELF_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
    TMP_SELF="$(mktemp /tmp/sam_update.XXXXXX.sh)"
    cp "${BASH_SOURCE[0]}" "$TMP_SELF"
    SAM_UPDATE_REEXEC=1 SAM_REPO_DIR="$(cd "$SELF_DIR/.." && pwd)" SAM_TMP_SELF="$TMP_SELF" exec bash "$TMP_SELF" "$@"
fi

REPO="${SAM_REPO_DIR:?}"
BACKUP_DIR="${SAM_BACKUP_DIR:-/www/backup/sam_v3}"
KEEP="${SAM_KEEP_BACKUPS:-10}"
WEB_USER="${SAM_WEB_USER:-www}"
REMOTE="${SAM_REMOTE:-origin}"
BRANCH="${SAM_BRANCH:-main}"
CONFIG="$REPO/config/config.php"
STATE="$BACKUP_DIR/last_update"     # "<old sha> <new sha> <backup dir>" of the last successful update

MODE=update; TARGET=""; WITH_DB=0; FORCE=0; NO_DUMP=0
while [[ $# -gt 0 ]]; do
    case "$1" in
        --rollback) MODE=rollback ;;
        --with-db)  WITH_DB=1 ;;
        --status)   MODE=status ;;
        --init)     MODE=init ;;
        --force)    FORCE=1 ;;        # update even if tracked files were edited on the server (edits are lost)
        --no-dump)  NO_DUMP=1 ;;      # skip mysqldump (not recommended)
        -h|--help)  sed -n '2,22p' "${SAM_TMP_SELF:-$0}" | sed 's/^# \{0,1\}//'; exit 0 ;;
        -*)         echo "Unknown option: $1" >&2; exit 2 ;;
        *)          TARGET="$1" ;;
    esac
    shift
done

c_red=$'\e[31m'; c_grn=$'\e[32m'; c_yel=$'\e[33m'; c_off=$'\e[0m'
[[ -t 1 ]] || { c_red=; c_grn=; c_yel=; c_off=; }
say()  { echo "${c_grn}==>${c_off} $*"; }
warn() { echo "${c_yel}!!${c_off} $*" >&2; }
die()  { echo "${c_red}XX $*${c_off}" >&2; exit 1; }

MYCNF=""; DBNAME=""
cleanup() { [[ -n "$MYCNF" ]] && rm -f "$MYCNF"; [[ -n "${SAM_TMP_SELF:-}" ]] && rm -f "$SAM_TMP_SELF"; true; }
trap cleanup EXIT

cd "$REPO"
[[ -d .git ]] || die "$REPO is not a git checkout (see DEPLOY_GIT.md, first-time setup)."
[[ -f "$CONFIG" ]] || die "Missing $CONFIG"
command -v php   >/dev/null || die "php not found in PATH"
command -v mysql >/dev/null || die "mysql client not found in PATH"
git config --global --get-all safe.directory 2>/dev/null | grep -qxF "$REPO" || git config --global --add safe.directory "$REPO"

# --- lock: one update at a time --------------------------------------------------------------------------------
mkdir -p "$BACKUP_DIR"; chmod 700 "$BACKUP_DIR"
exec 9>"$BACKUP_DIR/.lock"
flock -n 9 || die "Another update is running."

# --- DB access from config.php ------------------------------------------------------------------------------------
db_init() {
    MYCNF="$(mktemp /tmp/sam_my.XXXXXX.cnf)"; chmod 600 "$MYCNF"
    DBNAME="$(php -r '
        $c = require $argv[1]; $d = array_replace($c["db"] ?? [], array_filter($c["deploy_db"] ?? [], "strlen"));
        $b = chr(92); $q = fn($v) => "\"" . str_replace([$b, "\""], [$b . $b, $b . "\""], (string) $v) . "\"";
        $s = "[client]\nhost=" . $q($d["host"] ?? "127.0.0.1") . "\nport=" . (int) ($d["port"] ?? 3306)
           . "\nuser=" . $q($d["user"] ?? "") . "\npassword=" . $q($d["pass"] ?? "") . "\ndefault-character-set=utf8mb4\n";
        file_put_contents($argv[2], $s); echo $d["name"] ?? "";
    ' "$CONFIG" "$MYCNF")"
    [[ -n "$DBNAME" ]] || die "db.name is empty in config.php"
    sql -e "SELECT 1" >/dev/null || die "Cannot connect to the database with config.php credentials."
}
sql() { mysql --defaults-extra-file="$MYCNF" --batch --skip-column-names "$DBNAME" "$@"; }
sql_quote() { printf "'%s'" "${1//\'/\'\'}"; }

has_table() { [[ -n "$(sql -e "SHOW TABLES LIKE 'schema_migrations'")" ]]; }
ensure_table() {
    sql -e "CREATE TABLE IF NOT EXISTS schema_migrations (
        filename VARCHAR(191) NOT NULL PRIMARY KEY,
        checksum CHAR(40) NOT NULL,
        applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        note VARCHAR(32) NOT NULL DEFAULT 'run'
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
}
# sql_*.sql at the repo root (and sql/*.sql if that folder appears) in the order they were added to git.
migration_files() {
    local rev="$1"
    { git log --reverse --diff-filter=A --format= --name-only "$rev" -- 'sql_*.sql' 'sql/*.sql' 2>/dev/null
      git ls-tree --name-only "$rev" -- . sql/ 2>/dev/null | grep -E '^(sql_[^/]*|sql/[^/]*)\.sql$' | sort
    } | awk 'NF && !seen[$0]++' | while read -r f; do
        if git cat-file -e "$rev:$f" 2>/dev/null; then echo "$f"; fi
    done
}
applied_list() { sql -e "SELECT filename FROM schema_migrations"; }
mark_all_applied() {   # every migration file of <rev> -> applied (note=baseline), without running it
    local rev="$1" f sum n=0
    while read -r f; do
        sum="$(git show "$rev:$f" | sha1sum | cut -c1-40)"
        sql -e "INSERT IGNORE INTO schema_migrations (filename, checksum, note) VALUES ($(sql_quote "$f"), '$sum', 'baseline')"
        n=$((n + 1))
    done < <(migration_files "$rev")
    say "schema_migrations: $n existing SQL file(s) marked as already applied (not run)."
}
pending_list() {
    local rev="$1"
    comm -23 <(migration_files "$rev" | sort) <(applied_list | sort) > /tmp/sam_pending.$$ || true
    migration_files "$rev" | grep -Fxf /tmp/sam_pending.$$ || true
    rm -f /tmp/sam_pending.$$
}

# --- shared steps ------------------------------------------------------------------------------------------------
fix_perms() {
    if id "$WEB_USER" >/dev/null 2>&1; then
        chown -R "$WEB_USER:$WEB_USER" storage public/uploads
    else
        warn "User $WEB_USER does not exist, chown skipped."
    fi
}
clear_caches() {
    # Short-lived JSON caches only; thumbs/ and translate/ (paid API answers) stay.
    find storage/cache -maxdepth 1 -type f ! -name '.gitkeep' -delete 2>/dev/null || true
    rm -rf storage/cache/wallet 2>/dev/null || true
    local s reloaded=0
    for s in /etc/init.d/php-fpm-*; do
        [[ -x "$s" ]] || continue
        "$s" reload >/dev/null 2>&1 && reloaded=1
    done
    if [[ $reloaded -eq 0 ]] && command -v systemctl >/dev/null; then
        for s in $(systemctl list-units --type=service --no-legend 'php*-fpm*' 2>/dev/null | awk '{print $1}'); do
            systemctl reload "$s" >/dev/null 2>&1 && reloaded=1
        done
    fi
    [[ $reloaded -eq 1 ]] && say "php-fpm reloaded (opcache cleared)." || warn "php-fpm was not reloaded: restart PHP in aaPanel if old code is still served."
}
checkout() { git -c advice.detachedHead=false checkout --quiet --force --detach "$1"; }
prune_backups() {
    ls -1dt "$BACKUP_DIR"/20*/ 2>/dev/null | tail -n +"$((KEEP + 1))" | xargs -r rm -rf || true
}

# --- status ------------------------------------------------------------------------------------------------------
if [[ $MODE == status ]]; then
    db_init
    echo "Revision: $(git log -1 --format='%h %ad %s' --date=short)"
    git status --porcelain --untracked-files=no | sed 's/^/  edited on server: /'
    if has_table; then
        git fetch --quiet "$REMOTE" || warn "git fetch failed"
        echo "SQL not applied yet (in $REMOTE/$BRANCH):"; pending_list "$REMOTE/$BRANCH" | sed 's/^/  /'
    else
        echo "schema_migrations does not exist yet (created on the first update)."
    fi
    [[ -f "$STATE" ]] && echo "Last update: $(cat "$STATE")"
    echo "Backups:"; ls -1dt "$BACKUP_DIR"/20*/ 2>/dev/null | head -n "$KEEP" | sed 's/^/  /' || true
    exit 0
fi

# --- init --------------------------------------------------------------------------------------------------------
if [[ $MODE == init ]]; then
    db_init; ensure_table; mark_all_applied HEAD; exit 0
fi

# --- rollback ----------------------------------------------------------------------------------------------------
if [[ $MODE == rollback ]]; then
    [[ -f "$STATE" ]] || die "No previous update recorded in $STATE"
    read -r OLD NEW BK < "$STATE"
    say "Rolling code back: $(git log -1 --format='%h %s' "$OLD")"
    checkout "$OLD"
    if [[ $WITH_DB -eq 1 ]]; then
        [[ -f "$BK/db.sql.gz" ]] || die "No database dump in $BK"
        db_init
        warn "The database $DBNAME will be replaced by the dump from $BK."
        warn "Everything written to it since then (payments, registrations, chat...) will be LOST."
        read -r -p "Type YES to continue: " ans
        [[ "$ans" == YES ]] || die "Database not touched (code is already rolled back)."
        gunzip -c "$BK/db.sql.gz" | sql
        say "Database restored from $BK/db.sql.gz"
    fi
    fix_perms; clear_caches
    echo "$NEW $OLD $BK" > "$STATE"   # a second --rollback goes forward again
    say "Rollback done. Now on $(git log -1 --format='%h %ad %s' --date=short)."
    exit 0
fi

# --- update ------------------------------------------------------------------------------------------------------
db_init
OLD="$(git rev-parse HEAD)"

dirty="$(git status --porcelain --untracked-files=no)"
if [[ -n "$dirty" && $FORCE -eq 0 ]]; then
    echo "$dirty" | sed 's/^/  /' >&2
    die "Tracked files were edited on the server (above). Commit them on the PC, or run with --force to discard them."
fi

say "Fetching $REMOTE ..."
git fetch --prune --quiet "$REMOTE" "+refs/heads/*:refs/remotes/$REMOTE/*" "+refs/tags/*:refs/tags/*" || die "git fetch failed (deploy key? network?)."
REF="${TARGET:-$REMOTE/$BRANCH}"
NEW="$(git rev-parse --verify --quiet "$REF^{commit}" || git rev-parse --verify --quiet "$REMOTE/$REF^{commit}" || true)"
[[ -n "$NEW" ]] || die "Unknown revision: $REF"

if ! has_table; then
    say "First run: creating schema_migrations."
    ensure_table; mark_all_applied "$OLD"
fi

if [[ "$NEW" == "$OLD" ]]; then
    say "Already on $(git log -1 --format='%h %s' "$NEW")."
    mapfile -t PENDING < <(pending_list "$NEW")
    [[ ${#PENDING[@]} -eq 0 ]] && { fix_perms; clear_caches; exit 0; }
fi

STAMP="$(date +%Y%m%d_%H%M%S)"
BK="$BACKUP_DIR/$STAMP"
mkdir -p "$BK"
echo "$OLD" > "$BK/revision"
git log -1 --format='%H %ad %s' "$OLD" > "$BK/revision.txt"
git diff --binary HEAD > "$BK/local_changes.diff" || true
if [[ $NO_DUMP -eq 0 ]]; then
    say "Backing up database $DBNAME ..."
    dump() { mysqldump --defaults-extra-file="$MYCNF" --single-transaction --quick --triggers --no-tablespaces "$@" "$DBNAME" | gzip > "$BK/db.sql.gz"; }
    # Stored procedures need extra rights (SHOW CREATE PROCEDURE) the site's DB user often lacks: then tables only.
    if ! dump --routines 2>"$BK/dump.err"; then
        if grep -qi "privilege" "$BK/dump.err" && dump 2>"$BK/dump.err"; then
            warn "No rights to dump stored procedures: tables and data are backed up, procedures are not (they do not change on updates)."
        else
            cat "$BK/dump.err" >&2
            die "mysqldump failed, nothing was changed."
        fi
    fi
    rm -f "$BK/dump.err"
    say "Backup: $BK ($(du -h "$BK/db.sql.gz" | cut -f1))"
else
    warn "--no-dump: database not backed up."
fi

FAILED=""
rollback_code() {
    warn "$1"
    warn "Putting the code back on $(git log -1 --format='%h %s' "$OLD") ..."
    checkout "$OLD" || true
    fix_perms || true; clear_caches || true
    echo
    echo "${c_red}UPDATE FAILED, code rolled back to ${OLD:0:7}.${c_off}"
    if [[ -n "$FAILED" ]]; then
        echo "The database may be partly changed by $FAILED (MySQL cannot undo CREATE/ALTER)."
        echo "Database dump from before the update: $BK/db.sql.gz"
        echo "$OLD $OLD $BK" > "$STATE"
        echo "To restore it as well:  sudo bash bin/update.sh --rollback --with-db"
    fi
    exit 1
}

say "Switching code: ${OLD:0:7} -> $(git log -1 --format='%h %ad %s' --date=short "$NEW")"
git --no-pager log --oneline --no-decorate "$OLD..$NEW" 2>/dev/null | head -n 30 | sed 's/^/    /'
checkout "$NEW" || rollback_code "git checkout failed."
trap 'rollback_code "Unexpected error (line $LINENO)."' ERR

# Syntax check of every PHP file the update changed.
while read -r f; do
    [[ -f "$f" ]] || continue
    php -l "$f" >/dev/null 2>/tmp/sam_lint.$$ || { cat /tmp/sam_lint.$$ >&2; rm -f /tmp/sam_lint.$$; rollback_code "PHP syntax error in $f"; }
done < <(git diff --name-only --diff-filter=AM "$OLD" "$NEW" -- '*.php')
rm -f /tmp/sam_lint.$$

# New SQL files.
mapfile -t PENDING < <(pending_list "$NEW")
for f in "${PENDING[@]}"; do
    say "SQL: $f"
    if ! sql < "$f"; then
        FAILED="$f"
        rollback_code "SQL file $f failed."
    fi
    sum="$(sha1sum "$f" | cut -c1-40)"
    sql -e "INSERT INTO schema_migrations (filename, checksum) VALUES ($(sql_quote "$f"), '$sum')"
done
[[ ${#PENDING[@]} -eq 0 ]] && say "No new SQL files."

# Applied files that were edited afterwards are not run again: just say so.
while read -r f sum; do
    [[ -f "$f" ]] || continue
    [[ "$(sha1sum "$f" | cut -c1-40)" == "$sum" ]] || warn "$f changed after it was applied (not run again: check it by hand)."
done < <(sql -e "SELECT filename, checksum FROM schema_migrations")

trap - ERR
fix_perms
clear_caches
echo "$OLD $NEW $BK" > "$STATE"
prune_backups
say "${c_grn}Done.${c_off} Now on $(git log -1 --format='%h %ad %s' --date=short)."
say "Undo: sudo bash bin/update.sh --rollback   (code only; add --with-db to restore the dump too)"
