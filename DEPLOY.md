# Launching sam_v3

The new site works on the same `jymf` database as the old one, so both can run side by side.
Plan: put v3 on a test subdomain, check it with real accounts, then switch the main domain.
The old site stays on disk as the rollback.

## 1. Before anything: rotate the secrets

The old `sam/config.php`, `sam_v2/core/config.php` and `sam_v2/core/mailer.php` contain in plain text:
DB root password, PayPal client secret, Google client secret, Telegram bot token, SendGrid key,
Gmail app password, BALANCE_SECRET_KEY. Treat them as leaked:

- new DB password for root, and a **new dedicated DB user** for the site:
  ```sql
  CREATE USER 'sam_site'@'127.0.0.1' IDENTIFIED BY '<long random>';
  GRANT SELECT, INSERT, UPDATE, DELETE ON jymf.* TO 'sam_site'@'127.0.0.1';
  GRANT SELECT, INSERT, UPDATE, DELETE ON funpay_orders.* TO 'sam_site'@'127.0.0.1';
  GRANT SELECT, INSERT, UPDATE, DELETE ON sam_db.* TO 'sam_site'@'127.0.0.1';
  ```
- new PayPal secret, Google client secret, Telegram bot token (@BotFather → /revoke), SendGrid key, Gmail app password.
- `BALANCE_SECRET_KEY` **must stay the same** (every balance row is signed with it). Only change it with a
  migration that re-signs all rows.

## 2. Files

Copy `sam_v3/` to the server, e.g. `/www/wwwroot/sam_v3`. Only `public/` is served.

```bash
cd /www/wwwroot/sam_v3
cp config/config.example.php config/config.php     # fill it in (see the comments inside)
chown -R www:www storage public/uploads
chmod 640 config/config.php
php bin/preflight.php                               # must end with "0 blocker(s)"
```

Copy the lang file with item names when it changes in the old site: `sam/lang/item_translations.json` → `sam_v3/lang/items.json`,
and new item icons: `sam/css/img/items/*` → `sam_v3/public/assets/items/`.

## 3. nginx (aaPanel: Website → Add site → Config)

```nginx
server {
    listen 443 ssl http2;
    server_name test.snmo.fun;              # later: snmo.fun
    root /www/wwwroot/sam_v3/public;
    index index.php;

    # ssl_certificate ... (aaPanel SSL tab, Let's Encrypt)

    client_max_body_size 4m;

    location / {
        try_files $uri /index.php?$query_string;
    }

    # Uploaded avatars are images only: never run anything from there.
    location ^~ /uploads/ {
        location ~ \.php$ { deny all; }
    }

    location ~ \.php$ {
        try_files $uri =404;
        fastcgi_pass unix:/tmp/php-cgi-83.sock;   # aaPanel PHP 8.3 socket
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        include fastcgi_params;
    }

    # Static files: long browser cache. Pages link CSS/JS/icons with ?v=<mtime>, the background as ?v=N in app.css.
    location ^~ /assets/ {
        expires 30d;
        add_header Cache-Control "public, max-age=2592000";
        access_log off;
        try_files $uri =404;
    }

    location ~ /\. { deny all; }
}
server {
    listen 80;
    server_name test.snmo.fun;
    return 301 https://$host$request_uri;
}
```

PHP 8.1+ (tested on 8.3 and 8.4) with: mysqli, mbstring, openssl, curl, dom, gd.
If the site is behind Cloudflare or another proxy, set `app.trusted_proxy` to its IP so rate limits see real visitors.

## 4. Cron (outside the web root)

```
*/5 * * * *  php /www/wwwroot/sam_v3/cron/giveaway.php >> /www/wwwroot/sam_v3/storage/logs/cron.log 2>&1
* * * * *    php /www/wwwroot/sam_v3/cron/mass_mail.php >> /www/wwwroot/sam_v3/storage/logs/cron.log 2>&1
*/10 * * * * php /www/wwwroot/sam_v3/cron/game_bans.php >> /www/wwwroot/sam_v3/storage/logs/cron.log 2>&1
0 4 * * *    php /www/wwwroot/sam_v3/cron/promo_cleanup.php >> /www/wwwroot/sam_v3/storage/logs/cron.log 2>&1
*/30 * * * * php /www/wwwroot/sam_v3/cron/sync_characters.php >> /www/wwwroot/sam_v3/storage/logs/cron.log 2>&1
*/5 * * * *  php /www/wwwroot/sam_v3/cron/online.php >> /www/wwwroot/sam_v3/storage/logs/cron.log 2>&1
*/5 * * * *  php /www/wwwroot/sam_v3/cron/launch.php >> /www/wwwroot/sam_v3/storage/logs/cron.log 2>&1
```

`cron/online.php` feeds the "players online" line on the home page: every 5 minutes it asks each server in
`iweb` with the read-only IWEB command `AllLineRoleNum` (reply `rolecount="N"`, characters online on all lines)
for "in game now" per server, and counts "accounts in game today" (distinct `characters.AccountID` with
`LastLoginTime` since midnight in `app.timezone`, all servers). Both go to `storage/cache/online.json` (must be
writable by the cron user and readable by PHP); the page only reads that file, so a slow or dead game server or
a slow query never delays it. A server that does not answer is hidden; if cron stops for 20 minutes the line
disappears. No new tables. The count is one full scan of `characters` every 5 minutes (LastLoginTime is a
varchar, so an index would not help); fine for tens of thousands of rows. The day's peak of players online at
once is kept as a tooltip. The site host must reach each IWEB port (Lumina :21800, Test :31800).

"Accounts today" is only as fresh as `LastLoginTime`: the game has no IWEB command that lists who is online, so
it comes from the hourly role export (`tools/game_export_roles.sh`, see "Characters from the game server" below) and the IWEB character sync for
site users. The export must run on **both** game servers (Lumina's is not set up yet); until then Lumina players
who did not open the site cabinet are missing from the number, and it lags up to an hour.

The same cron also asks each answering server for its lines (IWEB `LineInfo line="1"`, `"2"`, ... until "invalid line";
reply `rolecount` + `forbid` 是/否 = closed/open) for the public page `/status` (linked from the home page). The page
only reads `online.json`. The game's own VIP level is not shown: `QueryChargeAndVipLevel` answers "no record" for
every account on both servers and none of the `db` lists has it. Instead the cabinet cards and the character page
show the owner "diamonds credited" (`cash_add` from `listroleitem`). `storage/cache/gamevip/` from an earlier version
can be deleted.

Remove the old public `sam/cron_apply_bonus.php` from the web root (anyone can trigger it today) and run it
from cron with `php` if the daily bonus coins are still wanted.

## 5. External services

- **Google**: Cloud console → OAuth client (Web) → authorized redirect URI `https://<domain>/auth/google/callback`.
- **Telegram**: @BotFather → `/setdomain` → the new domain.
- **PayPal**: start with `mode => 'sandbox'` and sandbox keys, test one payment, then `live`.
- **SendGrid**: verify the sender `admin@snmo.fun`.
- **E-mail (verification, password reset)**: `mail.transports` in config.php is tried in order until one accepts the
  letter, e.g. `['sendgrid', 'smtp', 'smtp2', 'mail']`. `smtp` / `smtp2` use PHPMailer (bundled in `lib/phpmailer`,
  LGPL, no composer): `host`, `port`, `secure` (`ssl` for 465, `tls` for 587), `user`, `pass`, optional `from`. The old
  site's fallback was Gmail: `smtp.gmail.com`, 587, `tls`, the Gmail address and an *app password* (Google account →
  Security → 2-step verification → App passwords). Admin → Site → "Send a test letter" shows which way worked or each
  exact error; failures are also in `storage/logs/mail_errors.log`. Common causes on a VPS: outbound port 25 is blocked
  by the provider (use 465/587), `mail()` has no sendmail/postfix behind it on aaPanel, Gmail refuses the normal
  password (needs the app password), SendGrid sender not verified ("from address does not match a verified Sender
  Identity": verify the address in SendGrid → Settings → Sender Authentication, or set `mail.sendgrid_from` to a verified one).
  Without `mail.transports` the chain is `mail.driver` then smtp, smtp2, mail(). For letters not to land in spam, add SPF
  (`v=spf1 include:sendgrid.net include:_spf.google.com ~all` or your mail host) and DKIM for the domain in DNS.
- **Game servers**: list every server that accepts items in `iweb` (cluster id → host, port).
- **In-game mail answers twice** (checked on Test 29.10): `MailToPlayer` first replies `return="true"` when ctrl takes
  the letter, then ~0.1 s later the result: `return="true"` = in the mailbox, `return="false" desc="mbox full"` = lost (the
  mailbox holds 200 letters and emptied letters still count). The site waits `iweb_timeouts.mail_result` seconds (default 5)
  for that second answer: "mbox full" returns the items to the inventory, no second answer = "uncertain" for Admin →
  Deliveries. Before 29.10 the site read only the first answer, so letters to full mailboxes were logged "ok" and lost.
- **Admin → player → item operations** (sql_delivery_actions.sql, once): on every send to a character «Відправити повторно»
  (same items, same character, stack-sized letters, the character checked with the game first, the final answer decides)
  and «Повернути в інвентар сайту» (the free stack; an "uncertain" send with its price and currency). delivery_actions
  (key `tl:<id>` / `tlh:<id>`, like resend_log) is the claim under a row lock: one action per send, the two exclude each
  other, only a failed re-send can be tried again or its rest returned; a send Повторна видача re-sent gets no buttons,
  and Повторна видача skips sends handled here; "pending" / "uncertain" sends handled here leave Admin → Deliveries.
  Each action is in the admin log and the player gets a notification.
- **Admin → player → inventory** (admins only, no SQL): per stack «Дії» → new count (up or down, 0 = destroy) or
  «Знищити», and «Знищити вибрані» for ticked stacks; a reason is required, notifying the player is optional. The stack
  row is locked like a player's send / sell and must still hold the count the page showed (else: reload). The stack keeps
  its currency and price. Logged in transaction_logs (admin_penalty / admin_recovery, "inventory a→b · reason · admin",
  shown as «Інвентар (адмін)» in the item operations) and in the admin log (inventory_set / inventory_destroy).
- **Before every send** the game is asked for the character (read-only `GetChar`): a role the game does not know
  (`invalid char`), a deleted one or one of another game account is refused and the items stay on the site.

## 6. Test on the subdomain

1. Log in with an existing account (old password works), check balances show no "check failed".
2. Open a chest, buy a cheap item, send it to a character, check the in-game mail.
3. Claim a small FunPay order, check G-Coins and the payments row.
4. Admin panel: open a player, ban/unban a test account.
5. `storage/logs/app.log` must stay empty.

## 7. Switch

- Point `snmo.fun` to `sam_v3/public` (change `server_name`), set `app.url` to `https://snmo.fun`, update the
  Google redirect URI and Telegram domain.
- Keep the old site reachable only for admins (or on another subdomain) for a week as a fallback.
- Game client links: if the game opens `login?AccountID=...&Password=...`, that link stops working on v3
  (passwords in URLs end up in logs); it needs the one-time-token replacement before the switch.

## Rollback

Point the domain back to the old `sam` folder. Both sites use the same database and table formats,
so nothing has to be migrated back.

## aaPanel quick setup (test.snmo.fun)

- Website → Add site `test.snmo.fun`, root `/www/wwwroot/sam_v3`, PHP 8.3/8.4.
- Site → **Site directory** → *Running directory*: `/public` → Save.
- Site → **URL rewrite** → template `laravel5` (= `location / { try_files $uri $uri/ /index.php?$query_string; }`) → Save.
- Site → **SSL** → Let's Encrypt → **Force HTTPS** (switch it on: without it http:// pages still open, with a
  non-secure session cookie).
- Site → **Config**: aaPanel's default static rule caches only `gif|jpg|jpeg|png|bmp|swf`, so `.webp`/`.svg` come with
  no cache headers and the background is fetched again on every page. Add above the `location ~ .*\.(gif|...` lines:
  ```nginx
  location ^~ /assets/ { expires 30d; add_header Cache-Control "public, max-age=2592000"; access_log off; try_files $uri =404; }
  ```
  (or add `webp|svg|woff2` to that rule). Then Save; nginx reloads.
- aaPanel puts `index.html` / `404.html` into a new site: delete them (they would hide `index.php`).
- If pages show "open_basedir restriction", the anti-XSS option limited PHP to `public/`:
  Site directory → set it to `/www/wwwroot/sam_v3/` (the whole project), not `/public`.
- `config/config.php`: `'url' => 'https://test.snmo.fun'`.
- Old-site files (gallery, guide pictures, chat files, profile photos, all "uploads/...") are looked for in
  `<legacy.site_dir>/uploads`, then in sam_v3's own `public/uploads` and `storage/uploads` (or `legacy.uploads_dirs`).
  Simplest and independent of the old site: copy the old folder once, without overwriting the new files:
  `cp -rn /www/wwwroot/sam/uploads/. /www/wwwroot/sam_v3/public/uploads/ && chown -R www:www /www/wwwroot/sam_v3/public/uploads`.
  Otherwise, with anti-XSS (open_basedir) on, add the old folder in the site's `.user.ini`
  (`open_basedir=/www/wwwroot/sam_v3/:/www/wwwroot/sam/uploads/:/tmp/`), or those files are not shown.

## Game item list (admin item search)

`data/game_items.json` is built from the game's `data_base.bytes` (client and server have the same file).
After a client/server data update (new items in the game), rebuild it and upload `data/game_items.json` (it is also in the update zip).
On the dev machine one command, no arguments (reads `D:\sam\SwordAndMagic3_0_0_full_assets_Unity6/Assets/bundleresources/data`,
the same `data_base.bytes` as the game server's `config/`); it prints the new item ids with their names:

```
php bin/build_game_items.php
```

Or with the client data folder as the one argument, or the three files as before:

```
php bin/build_game_items.php <client>/Assets/bundleresources/data/data_base.bytes <client>/Assets/bundleresources/data/data_path.bytes <client>/Assets/bundleresources/data --items-txt=items.txt
```

Names come from `en_/ru_/zhcn_data_name_essence.bytes` (the game has no Ukrainian names). `--items-txt` also writes
the old site's `adm/items.txt` in its format (id, Russian name, icon file).

## Characters from the game server (all characters, every hour)

The game client no longer sends character data. Two sources keep `characters` current:

1. **Role export (main source, every character):** `tools/game_export_roles.sh` runs on the *game server* host.
   It copies the game DB (fresh copy of dbdata + dblogs, or the last daily backup) into a temp folder,
   gives the `db` tool a private gamesys.conf (home_dir, backupdir and lock files inside the temp folder),
   runs `./db gamesys.conf listrole` on the copy and sends the CSV to the site. The live database is never opened.
   - In the site's `config.php`: `'api' => ['secret' => '<48 hex chars>']` (`php -r "echo bin2hex(random_bytes(24));"`).
   - Copy the script to the game host (e.g. `/opt/sam/`), set CLUSTER, DB_DIR, SITE_URL and the same API_SECRET; one copy per game server.
     If the site runs on the same host, set SITE_DIR instead (imports with `php bin/import_roles.php`, no HTTP).
   - Cron on the game host: `15 * * * * /opt/sam/game_export_roles.sh >> /var/log/sam_export_roles.log 2>&1`
   - nginx: allow the upload size, e.g. `client_max_body_size 20m;` (the gzipped list is usually well under 1 MB).
   - Optional class icons in the cabinet: `ALTER TABLE characters ADD COLUMN Profession TINYINT NULL;` (filled by the import).
   - Removal: only rows of the same ServerClusterId that the game no longer has (or marks deleted). Nothing is removed if
     the list looks partial (alive roles < 50% of the site's rows for that cluster, or more than 40% would go:
     `removal_skipped: true`). Removed rows are saved first to `storage/data/removed_characters/cluster<N>-<date>.sql`
     (INSERT IGNORE, without Password); import that file to put them back.
2. **IWEB refresh (cabinet, instant):** `cron/sync_characters.php` and the cabinet's Refresh button ask the game
   (GetAccCharList / GetChar) for one account at a time.
3. **Extra lists:** `EXTRA='listrolemount listrolegem listroleitem listroleequipsoul listrolerune:1'` in the script (the default; an
   argument goes after a colon, `listrolerune` needs the minimum level). Each list is made from the same DB copy and
   sent gzipped to `POST /api/characters/extra?cluster=N&kind=<name>` (same HMAC), or copied to
   `storage/data/game_exports/` with SITE_DIR. Admin → Game shows the first lines of each. `listrolemount` and
   `listrolegem` (equipped items + gems) are boiled down into `storage/data/game_rankings/c<N>.json` on arrival
   (formats in `src/Domain/GameRankings.php`); the rating gets "Mounts" and "Equipment" tabs for that server and the
   character page and the cabinet cards show equipment (quality dots), mounts and, to the owner, diamonds credited (`listroleitem` cash_add). No gem ranking: on S1-4 Lumina no character has a gem. Mount names and the gear tooltips
   (base stats: required level, damage, HP, defence, accuracy, evasion, power, sockets, set) come from data/game_items.json:
   rebuild it with `php bin/build_game_items.php <data_base.bytes> <data_path.bytes> <client data dir>` when the game data
   changes (it reads EQUIPMENT_ESSENCE, MOUNT_CONFIG, SUITE_CONFIG). `listroleequipsoul` adds the soul of each slot (item,
   stars, level) to the tooltip and the equipment score (quality x10 + soul stars x3 + soul levels). The enhancement
   level of a player's item is in no db list.
   `listroleitem` bags are not used yet; the file can be big: raise
   nginx `client_max_body_size` if the upload fails (up to 200 MB unpacked is accepted).
4. **Names:** the role export leaves a name empty when the `db` tool cannot convert it; such a name never replaces a
   known one, and `cron/sync_characters.php` fills empty names from the game (`GetChar`, read-only, 60 per run).
   Until then the site shows `#<role id>`. Private-use characters ("fancy font" names) are kept since this version
   (the import used to strip them, which emptied such names).

Character page `/character/{server}/{id}` (linked from the rating and the cabinet): level, class, power, faction
from `characters` and equipment/mounts from the extra lists for everyone; gold / diamonds / bound diamonds only for
the owner and staff, read live with `GetChar` (money / cash / bindcash) after the page opens, cached 1 minute in
`storage/cache/wallet/`. (`QueryRoleInfo` does not answer on Test with any attributes tried.)

## Admin → Game (bans in the game, announcements)

Admin only. No SQL, no cron. Every write is in the audit log. Checked on the Test server (Himura2):
- **Ban lists** per server: `QueryForbidRoles` / `QueryForbidAccounts page="0.."`. The game puts the rows in `desc`
  with broken quoting and without the ban kind; the page shows the character/account with its site user, and for
  characters asks `GetRoleForbidLogin` / `GetRoleForbidChat` for kind, time left and reason (two calls per row).
  For accounts a duration of 100000000 is the trade ban.
- **Account bans** (admin → user → "Account in the game"), on every server with the account's characters:
  `AddForbidAccount account forbidtime(seconds) desc` / `DelForbidAccount account`; trade: `AddForbidAccountTrade
  account` / `DelForbidAccountTrade account`. The game ignores any duration for the trade ban: it lasts until lifted.
- **Announcements**: `Bull text` (once) or `LoopBull text starttime endtime interval` (unix seconds) on one server or
  all, with a confirmation tick, 10 per admin per 10 minutes. `StopLoopBull` stops all repeating ones of a server.

## Site language

Order: 1) the visitor's own pick: the language switch sets the `sam3_lang` cookie (1 year) and, when signed in, the
account's `user.lang`, applied at login; 2) the browser's language (Accept-Language) if it is one of `app.langs`;
3) `app.default_lang` in config.php (`'uk'`, `'en'` or `'ru'`) for browsers in other languages.
`'lang_from_browser' => false` in `app` skips step 2 (absent = on). To check the default, clear the site's cookies
(or use a private window), stay signed out and set the browser to a language the site does not have.

## Shop items per page

Admin → Shop → "Items per page" (12–120, default config.php `shop.per_page`) sets the page size of the shop and the
inventory; saved in `storage/data/shop.json`.

## Shop "New" badge

Items show "New" for 14 days after `shop_items.created_at` (no SQL needed). To force or hide the badge per item
from the admin item form, add the optional column (the form shows the switch once it exists):
`ALTER TABLE shop_items ADD COLUMN new_badge TINYINT NULL;` (NULL = by date, 1 = always, 0 = never)

## Avatar picker (settings)

No SQL needed. Stock avatars ship in `public/assets/img/avatars/` (the old site's set from `uploads/avatars/` plus
class portraits); a pick is stored as `uploads/avatars/<file>`, the same value the old site used, and served from assets.
The "From players" tab lists photos other accounts use (one per file content, none of banned accounts); a pick reuses
the same path, and an uploaded file is only deleted once no account uses it. Staff hide pictures at `/admin/avatars`
(saved in `storage/data/hidden_avatars.json`; file hashes are cached in `storage/cache/avatar_hashes.json`).

## Rules / Privacy / About, project finances

No SQL needed.
- `/info/rules`, `/info/privacy`, `/info/about`: footer links and the sign-up form open them in a modal; the URLs work as pages too.
  Default texts are the old site's (`data/info_pages.json`, from `lang/aboutlng.php`); admins edit them at `/admin/pages`
  (saved in `storage/data/info_pages.json`, HTML cleaned by the same whitelist as news).
- `/finance` (old `donations.php`): this month's top-ups (funpay_claim + paypal_topup) against the monthly need, reserve fund,
  12-month chart, TOP-10 and the latest top-ups, cached 10 minutes (`storage/cache/finance.json`). Settings at `/admin/pages#finance`
  (`storage/data/finance.json`): defaults are the old page's $188/month, 123 G-Coins per $1, reserve $627 as of 2026-10 (old
  `reserve.json`), excluded logins Admin, Admin0, Bdhdjks. The top-up page shows a short summary linking to it.

## Payment methods (admin → Оплата) and Monobank jar

No SQL needed. Admin → **Оплата** (`/admin/payments`) switches FunPay / PayPal / Monobank on and off and sets limits, rates,
links and a text shown under each method (saved in `storage/data/payments.json`, laid over config.php `topup`).
A switched-off method is hidden on the top-up page and refused by the server. Secrets stay in config.php only.

Monobank jar ("банка"):
1. config.php → `'topup' => ['monobank' => ['token' => '…']]` (`jar_id` may stay empty: it is found by the jar link). The token is the jar owner's personal
   API token from https://api.monobank.ua/ (read-only). jar_id is optional: the site finds the jar by its link (jar link in admin;
   jar_id may also be the link, its sendId or the real id). `php bin/monobank.php jars` lists the jars, `php bin/monobank.php check` resolves it now.
2. Admin → Оплата → Monobank: jar link (https://send.monobank.ua/jar/…), G-Coins per 1 UAH, minimum, Enabled.
3. Cron (safety net): `*/2 * * * * php /www/wwwroot/sam_v3/cron/monobank_sync.php >> /www/wwwroot/sam_v3/storage/logs/cron.log 2>&1`
4. Optional, for instant credit: `php bin/monobank.php webhook https://snmo.fun/api/monobank/webhook`.
   The webhook body is not trusted: it only wakes the sync, which reads the statement from Monobank itself.

How it works: every player has a permanent code (e.g. `SM-1K3-Q7`, shown on the top-up page) to put in the payment comment.
The sync reads the jar statement (Monobank allows one call a minute; the last 7 days are re-read) and credits each incoming
payment with a valid code: floor(UAH × rate) G-Coins, action `monobank_jar`, order id `mono:<transaction id>` (credited once).
Payments without a valid code (or below the minimum) are listed in `storage/logs/monobank_unmatched.log` to credit by hand.

Bonus code: every credited Monobank payment also gets a personal one-time code `BNS-MB<12 hex of the payment id>` in
`gift_code`, with the FunPay bot's reward (`bots/funpay_parser`, BNS-<order>): per 100 G-Coins 1 000 000 Gold and
100 000 B.Diamond (at least 10 coins counted), one use, any server, no expiry, mail title in the player's language.
It shows in the player's cabinet promo list. When `db` and `db_sam` in config.php have the same host, port and user
(one MySQL server, the user can write both databases), the code is written in the credit's own transaction (both or
nothing). Otherwise it is written right after the credit; if that fails the error log has
"Monobank: bonus code ... not created, add it by hand". No SQL needed.

"Top-up" everywhere (giveaway tickets, battle pass paid track, finances, admin stats; VIP and history also count
manual credits) is the list `TopUp::ACTIONS` in `src/Domain/TopUp.php`: FunPay, PayPal and Monobank.

## Battle pass (cabinet → Bonuses)

**SQL (run once on the site database):** the file `sql_battlepass.sql` in the project root:
```sql
CREATE TABLE IF NOT EXISTS bp_progress (
    user_id INT NOT NULL, season CHAR(7) NOT NULL, xp INT NOT NULL DEFAULT 0, last_checkin DATE NULL,
    PRIMARY KEY (user_id, season)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS bp_claims (
    user_id INT NOT NULL, season CHAR(7) NOT NULL, level SMALLINT NOT NULL, track ENUM('free', 'paid') NOT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, season, level, track)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
```
Admin → **Бойовий пропуск** (`/admin/battlepass`): on/off for everyone, XP per daily check-in / opened case / shop purchase,
the paid-track threshold (G-Coins topped up this month via FunPay / PayPal / Monobank) and the levels: the XP each level needs
since the start of the month, and a reward per track (G-Coins, premium days, or a shop item into the site inventory).
Saved in `storage/data/battlepass.json`. A season is the calendar month ('YYYY-MM' in the tables): on the 1st everyone starts
from zero, no cron needed. Players claim rewards themselves; each reward once per month.

## VIP levels 1-100, VIP rewards, shop discounts, "online" in the mini profile

**SQL (run once on the site database):** the file `sql_vip_rewards.sql` in the project root:
```sql
CREATE TABLE IF NOT EXISTS vip_reward_claims (
    user_id INT NOT NULL, level SMALLINT NOT NULL, character_id VARCHAR(32) NULL, server_id INT NULL,
    claimed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id, level)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
ALTER TABLE shop_items
    ADD COLUMN vip_discount TINYINT(1) NOT NULL DEFAULT 1,
    ADD COLUMN discount TINYINT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE user ADD COLUMN last_seen DATETIME NULL;
```
The site works before the SQL (no rewards, VIP discount on every item, no online status) and picks the new parts up
at once after it. The old site is not affected (its INSERTs name their columns; the new columns have defaults).

- **VIP levels** (Admin → **VIP**, `/admin/vip`, saved in `storage/data/vip.json`): levels 1-100, each with the G-Coins total
  it needs (same donation total as before: `TopUp::DONATED_ACTIONS` by username), its shop discount (0-95%) and a gift.
  Without the file levels 1-20 are the old ones (30 … 50 500, 5 … 80%) and 21-100 continue them: +5 000 per level, discount
  rising evenly to 95% at level 100 (450 500). "Fill levels" computes levels N..100 from a step (+ growth %) and the discount
  at level 100; nothing is saved until Save. The page posts its ~1 100 fields as one JSON field (PHP's `max_input_vars`).
  Levels 21-100 have their own animated avatar frames and VIP plates: eight tiers of ten levels (Ember, Frost, Storm, Nebula,
  Aurora, Solar, Void, Celestial), each level in its own colour; pure CSS in app.css (vip-tier-N, vip-lv-N), still with
  prefers-reduced-motion; plates in lists only shine on hover. Preview at the top of Admin → VIP. Titles above 20 stay "Creator".
  "Chest/week" per level sets the G-Coins of the weekly VIP chest at that level (server side, CaseOpener); empty = level ×
  `cases.vip_per_level` (100), as before. The fill helper can set it as G-Coins × level with a cap, only in empty fields.
- **VIP rewards** (`/cabinet/vip-rewards`, linked from the cabinet's VIP block and profile buttons, with the number of gifts
  waiting): up to 3 rewards per level, like the battle pass (G-Coins, premium days, a site item). A player claims each level's
  gift once when their VIP level reaches it. Items go to the site inventory (a 'free' stack: sendable, not sellable) and, when a
  character is picked, straight on to it by the inventory's delivery (Delivery::send: same mail, same log, unsent items stay
  in the inventory). `vip_reward_claims` (primary key user_id + level) is written in the same transaction as the rewards,
  so a level can never be claimed twice.
- **Shop discounts** (Admin → Shop → item): "VIP discount applies to this item" (default on = as before) and the item's own
  discount 0-95%. The buyer pays with the larger of the two (VIP only if the item allows it), never the sum; the shop shows the
  old price struck through and the −N% badge, and the purchase is charged the same on the server.
- **Item form**: picking a game item (itemid search) fills the names (uk takes the English game name), icon, stack (max per
  letter) and rarity from `data/game_items.json` where those fields are empty or still hold the previous pick; "Fill from the
  game" overwrites them. Everything stays editable.
- **Online / last seen** in the account mini profile: `user.last_seen` is set on site activity at most once a minute per session;
  "Online" within 5 minutes, otherwise "On the site: 2 h ago". "In game: …" is the latest `LastLoginTime` of the account's characters.

Characters with the same CharacterId on several servers: every place that picks one character now uses the server too.
The inventory "send to character", promo code activation and VIP rewards post `<server>:<CharacterId>`; Admin → send to a
character carries the server of the picked character (a bare id that exists on two servers is refused). Logs
(`transaction_logs.character_id`, `gift_logs`) keep the id only; `gift_logs.serverid` and `vip_reward_claims.server_id` have the server.

## Letters the game did not answer (Admin → Deliveries)

No SQL needed. A full mailbox or any other refusal (`return="false"`) works as before: unsent items go back to the
inventory, a promo code is not used up. When the game gets the letter but sends no (readable) answer — timeout, dropped
connection — the site cannot know whether it arrived, so nothing is returned automatically any more (that could give the
items twice):
- inventory send and VIP rewards: the unanswered batch gets its own `transaction_logs` row with
  `server_response = 'uncertain c<server> <inventory|vip> p=<unit price>'`; letters before it count as sent, the rest goes back.
  The player is told that an admin is checking the delivery.
- promo code: the use stays counted and the activation is marked (`gift_logs.ip` starts with `uncertain `).
- Admin → **Відправки** lists both at once (player, character + server, items, time, origin); each is decided once —
  "delivered" or "return" (items back at their original price and currency / the promo use given back), audited.
- admin "send to character" stops and says the game did not answer (check before retrying).
- mass mail: such a letter stays `no_response` and "Retry failed" skips that player; the mass mail page lists these letters
  (job, character + server, time) with "Delivered" (counts as sent: a retry continues with the next letter) or "Send again"
  (counts as failed: the next "Retry failed" sends it). Once per letter, audited; `mass_mail_log.response_data` keeps the
  decision ("confirmed by admin: …" / "resend by admin: …").

## Notifications (toasts and the bell)

**SQL (run once):** `sql_notifications.sql` (table `user_notifications`). Without it the messages still pop up as toasts,
only the history is missing (the bell's list says so).

- Every message (the old green/red bars at the top) is now a pop-up toast: bottom right on computers, at the top on phones,
  stacked; success/info go after 5 s, warnings after 7 s, errors stay until closed; the timer stops while the pointer is over
  one. A short sound made in the browser (no sound file; different for errors); browsers only allow it after the visitor has
  clicked or typed on the site, so the very first page may stay silent. Sound on/off in the bell's window, remembered in this
  browser per account. `prefers-reduced-motion` turns the animation off.
- The bell (header, phones too) opens the history: newest first, type icon, text, time ago, unread highlighted; opening it marks
  everything read; delete one (×), "Clear all" with a confirmation, "Show more" (30 at a time). Kept: last 200 per account, at
  most 60 days (pruned on insert).
- Events that happen while the player is not looking also land there, in the player's language, and pop up on the next page
  or within ~45 s (the open page asks `/notifications/poll`, two indexed queries, only while the tab is visible): Monobank
  top-up credited (cron), a new VIP level (any top-up), giveaway win (cron), the admin's decision on an unanswered delivery or
  promo letter. Chat messages keep their own counter.

## Re-send after a game DB restore (Admin → Повторна видача)

**SQL (run once):** `sql_resend.sql` (table `resend_log`). Without it the page only says so.

For when a game server's database was restored from a backup and everything since the backup is gone in the game.
Pick the server and the backup's time **in Kyiv time** (the page shows the same moment in the DB's time zone and UTC;
e.g. a host backup at 01:30 +0400 on 26.10 is 25.10 23:30 Kyiv). It lists what the site mailed to that server's characters
since then:

- inventory and VIP deliveries and admin item sends (`transaction_logs` and `transaction_logs_history`, the delivered quantity,
  split into the same stacks);
- gold/diamonds of Admin → Send to character (from the audit log, its items are in the rows above);
- promo code activations (`gift_logs`, same attachments; title/text from the code when it still exists) - the site's and the
  game client's (`game/samapi/Getcode.php` writes the same table, so FunPay/Monobank bonus codes are here too);
- mass mail letters that reached a player (`mass_mail_log`, rebuilt from the job's payload);
- in-game purchases paid with site coins (`game/samapi/Buybin.php` → `billnotable` / `billnotable_history`, status 1 = the
  bill daemon credited it): charged again on the game's billing port (`http://<iweb host>:10002/longtu/chargenotify`, or
  `resend.charge_url.<server>` in config.php) with the **same billno** (the game answers 5 if it still has it, so a repeat is
  harmless), then the daemon's bonus letter if it went out then. Pending bills (status 0) stay with the daemon.

For Lumina (1) the rows of the old cluster id 3 (Getcode and the daemon send it to the same host) are listed too.
Site balances (G-Coins, `user_balances`) are in MySQL and are not touched by a game DB restore.

Nothing is ticked on load: tick a group (the box in its heading) or single rows. Rows of a missing character (not on the
site, or created after the cutoff, i.e. gone with the restore) and rows already sent cannot be ticked; check the warned ones
yourself ("the game did not answer then", an id on several servers, old cluster id 3). The send bar (selected rows/letters,
confirm box, button) stays at the top while scrolling; the ticked keys go as one field, so `max_input_vars` does not matter.
"Send ticked" sends at most 200 letters per click and stops at once when the game or its billing port is unreachable.
Every letter is claimed in `resend_log` first (unique key + letter number), so nothing goes out twice; a failed letter
(mailbox full, rejected, unreachable) can be sent again, one without an answer is shown as "no answer, check in the game"
and is not retried. Each run is in the audit log (`resend`).

## Mass coin credit (Admin → Overview)

**SQL (run once):** `sql_mass_credit.sql` (tables `mass_credit_jobs`, `mass_credit_log`). Without them the section only says so.

Currency (G-Coins or a B-Coins column), amount for each account (1 … 10 000 000), reason (players see it), and who: all active
accounts (players and moderators, verified, not banned), optionally only those with a character on a server and/or a site
login since a date - or a pasted list of logins, emails, account ids or game userIds (up to 5000; unknown ones are listed).
"Show who" makes a job with its accounts fixed and shows count and total, crediting nothing. "Credit" in the jobs table
credits up to 1000 accounts per click (click again until done); "Cancel" drops the rest. Each account is one transaction:
its `mass_credit_log` row must still be pending, the balance changes through the signed balance code, the row becomes done -
a double click or two admins never credit twice. G-Coins also get a `payments` row (`admin_comp`, order `MASS-<job>-<user>`,
shown in the top-up history, not counted for VIP); every account gets a notification with the reason. Audit:
`mass_credit_new`, `mass_credit_run`, `mass_credit_cancel`.

## Guilds (rating tab, guild pages, guild tags)

No SQL. Built from the game exports into `storage/data/guilds/` (like the mount/equipment rankings):
members from the role list (`listrole` columns `league_id`, `league_caste`, `league_join_time`, `league_contribution`,
`league_contribution_total`) on every role import, names from the guild lists `listleague` / `listleaguename`
(`/api/characters/extra`, columns found by header name, GB18030 names). Ranks: 5 leader, 4 deputy, 1-3 officer, 0 member.
A member list much shorter than the kept one (broken export) is ignored, like the role import's guard.

- Rating → "Гільдії" (per server): name, leader, members, total and average power; `/guild/<server>/<id>`: members with
  rank, level, power, contribution, join date; a guild tag next to character names (rating, character page, cabinet,
  mini profile). Admin → Game shows guilds/members and when they were built.
- Until a role list with members arrives, guilds come from `listleague` alone (member count, no members / power).
  The site keeps the last role list (`game_exports/c<N>-listrole.txt.gz`). Build at once, as the web user:
  `sudo -u www php bin/import_guilds.php 1` (prints the files it found, header lines, counts, where it wrote);
  or with a file: `sudo -u www php bin/import_guilds.php 1 /path/to/listrole.csv[.gz]`


### Guild war territories

The owners are not in any db tool list or IWEB command. ctrl keeps them in the game DB table `commondata`: key
10000 + map id, a string value with the owner guild id in hex. The export script sends that small table file from its
offline copy as `listterritory` (in `EXTRA`; taken after the db tool opened the copy, so its logs are applied) and the
site decodes it (`Guilds::territoryOwners`). The 9 guild war maps (InstanceInfoConfig `leagueWarLine`) each have their own
owner: Dragon Wasteland 20+/50+, The Wild, Magic Forest, Moonlight Iceland, Purgatory Island 40+/60+, Shadow Jungle,
Eternal Frozen; one active map per guild war line (1-5), so only held maps are listed. Shown above the guild rating and on guild pages. **On the game server:** copy the new
`tools/game_export_roles.sh` (keep your settings at the top: CLUSTER, DB_DIR, SITE_URL, API_SECRET, ...) or add
`listterritory` to `EXTRA` together with the new `listterritory` block of the extras loop.

## Guild bonuses (cabinet → Бонуси гільдії, Admin → Бонуси гільдій) and guild colours

**SQL (run once):** `sql_guild_rewards.sql` (table `guild_reward_claims`). Without it nothing can be claimed.

Admin → Бонуси гільдій: one row per guild war map plus "Без території" (guilds holding none), each on/off with up to
3 rewards like the VIP gifts (G-Coins, premium days, site items); period weekly (Monday 00:00 Kyiv) or daily; minimum
days in the guild (league_join_time, default 3) and character level. A guild holding several maps gets each one's row.
Cabinet → Бонуси гільдії lists what the account's guild characters can claim; an account claims a row once per period per
server through one of its qualifying characters (primary key user + server + row + period, in the same transaction as
the rewards). Items go to the site inventory and on to that character (like the VIP gifts). Guild data is up to an hour
old (the hourly export). Settings: `storage/data/guild_rewards.json`.

Guild names are coloured as in the game: blue = no territory, orange = a territory, red = Purgatory Island (wins).

### Weekly guild goals (same page, above the treasury; a block on the guild page)

**SQL (run once, after `sql_activity.sql`):** `sql_guild_goals.sql` (table `guild_goal_claims`). Without it goals are hidden.

Admin → Бонуси гільдій → «Цілі гільдії на тиждень»: up to 10 goals, the same for every guild, per ISO week (Kyiv), from the
character snapshots (the guild = characters with its id in the newest snapshot): power growth (total or % of the
members' power at the week's start), levels gained (total), members in the game this week, gifts to the guild treasury.
Up to 2 rewards each. When the guild reaches a goal, each member account with a character in the guild for `min_days`
claims it once per server and week, whatever guild (primary key user + server + week + goal). Settings:
`storage/data/guild_goals.json`; the starter goals are off until rewards are added.

### Guild treasury (same page, below the bonuses; a block on the guild page)

**SQL (run once):** `sql_guild_treasury.sql` (tables `guild_treasury`, `guild_treasury_log`). Without them the treasury is
hidden and Admin → Бонуси гільдій shows a warning.

Members put items from their site inventory into their guild's pool (guild = server + league id of the latest export);
members whose power is below `threshold`% of the guild's average power, in the guild for `min_days`, take up to
`daily_takes` times a day (Kyiv), never their own lots; donors can take back what is left of their lots. Taken items land in
the taker's 'free' stack, and free items (rewards, cases) cannot be given unless `allow_free` is on, so no coins can be
moved through the treasury. The donor gets a notification when someone takes. Every move is in Admin → user → item
operations (filter «Скарбниця гільдії»). Settings (Admin → Бонуси гільдій, below the bonuses): `storage/data/guild_treasury.json`.

## Character snapshots and quests (cabinet → Завдання, Admin → Завдання)

**SQL (run once):** `sql_activity.sql` (tables `char_snapshots`, `quest_claims`). Without it quests are hidden.

Every role import (the hourly export script) also records per character: power, level, achievement points, time played,
unlocked mounts, guild id and last login (`Snapshots`): the newest values plus the first values of each Kyiv day and ISO
week; day / week rows older than 60 days are removed. Growth over a period = newest (or the next period's first) values
minus the period's first ones. Quests, and next the weekly growth contests and guild goals, are counted from it. The role
list must have the columns `achievement_point`, `time_used`, `unlock_mount_cnt`, `league_id` (the current export script
sends them); without them those quests stay at 0.

Admin → Завдання: up to 30 quests, daily (Kyiv day) or weekly (Monday 00:00), each with a type and target (game login /
days, minutes played, power growth % or number, levels, new mounts, achievement points, being in a guild, cases opened,
shop purchases, items sent to a character, guild treasury gifts, battle pass check-in), battle pass XP and up to 2 rewards
like the VIP gifts (items go to the site inventory's free stack). Growth uses the account's best character, minutes all its
characters. Claimed once per period (primary key user + period + quest). Settings: `storage/data/quests.json`; the starter
set is off until rewards are added and quests are switched on.

## Login streak (cabinet block, settings in Admin → Завдання)

**SQL (run once):** `sql_streak.sql` (tables `login_streaks`, `login_streak_rewards`). Without it the streak is hidden.

A logged-in player's first page view of a Kyiv day continues the streak (counted once per session and day in
`public/index.php`), a missed day starts it again from 1. Milestone days (up to 8, e.g. 1, 3, 7, 14, 30) give up to 2
rewards each automatically on that day (one row per account and day, so a day never pays twice) and a notification;
after the largest day the cycle repeats. The cabinet shows the streak, the best one and the milestones. Settings:
`storage/data/streak.json`.

## Invite a friend (cabinet → Запроси друга, Admin → Запрошення)

**SQL (run once):** `sql_referrals.sql` (tables `referrals`, `referral_claims`). Without it invitations do not work.

Every account has a link `/r/{code}` (id + a short check derived from `security.balance_secret`, so codes cannot be
guessed and stay valid). A guest visit keeps the inviter in the `sam3_ref` cookie for 30 days; an account registered with
it (form, Google or Telegram) becomes the inviter's friend. When one of the friend's characters reaches `level` (default
50), the inviter and the friend each claim their rewards (up to 2 each), once. Never oneself; a friend registered from an
IP the inviter logged in from is marked "under review" and gives nothing (the admin can remove the mark); an inviter
claims at most `monthly` friends in 30 days. Settings: `storage/data/referrals.json`.

## Returning players (cabinet block, settings in Admin → Завдання)

**SQL (run once):** `sql_comeback.sql` (tables `account_activity`, `comeback_claims`). Without it nothing happens.

Every role import passes each game account's latest login to `Comeback::record()`; an account seen for the first time
starts at its latest login on any server. A login at least the smallest threshold's days after the previous one is a
return: for `window` days (default 14) the cabinet shows the gift of the largest threshold the break reached (up to 4
thresholds, up to 3 rewards each), claimed once per return and at most once every `cooldown` days (default 90). Counting
starts with the first export after the update. Settings: `storage/data/comeback.json`.

## Mentorship (cabinet → Наставництво, Admin → Наставництво)

**SQL (run once):** `sql_mentorship.sql` (tables `mentors`, `mentorships`, `mentorship_claims`; a generated column needs
MySQL 5.7+ / MariaDB 10.2+). Without it mentorship is hidden.

An account with a character of at least `mentor_level` (default 80) offers to mentor on that server; an account with a
character below `student_max_level` (default 50) asks one with a free place (`max_students`, default 3); the mentor accepts
or declines. Milestones = levels of the student's character (hourly role import), each with up to 2 rewards for the mentor
and 2 for the student, claimed once per side; only levels above the student's level when it asked count. Ends after
`days` (default 60), when both sides took every milestone, or when either ends it. A student account gets one mentorship
that is not declined, ever. Settings: `storage/data/mentorship.json`.

**Against farming with second accounts (29.10)** - SQL (run once): `sql_mentorship_review.sql` (claim status, mentorship flag;
without it the checks below still run, but flagged claims are refused instead of reviewed). Both accounts need a confirmed
e-mail (offer, ask, accept, claim). The k-th milestone above the start opens k × `claim_days` days (default 1) after the
mentor accepted. When mentor and student logged in from the same IP within 90 days (checked at accept and at every claim)
the claim is kept «на перевірці» with nothing paid; Admin → Наставництво lists the claims of 60 days (hours after the
start, «fast» under 24 h, unconfirmed e-mails) with approve / reject for those under review (once, under a row lock), and
«cancel» for a running mentorship. Given rewards are taken back on the player page (balance, premium days).

**Power (29.10)** - SQL (run once): `sql_mentorship_power.sql` (`mentorships.start_power`). Next to the levels: `mentor_power` (at
least) and `student_max_power` (below, at the request), 0 = not checked; a stage needs a level, a power or both (key = the
level, or -power for power alone, so old claims stay); power and level both come from the hourly import. A stage counts
when one of its requirements was not met at the request (start_level / start_power). The admin form shows the median power
of the characters at the mentor and student levels and, in a stage's power field, at the stage's level.

**Bans (29.10)**, no SQL (`storage/data/mentor_bans.json`): Admin → Наставництво → «Заборони» (or «заборонити» next to a mentor,
or the player page → «Наставництво: заборона»): a reason, 7 days / 30 days / forever, as mentor and / or as student, and
optionally «end the running mentorships» (given rewards stay; claims «на перевірці» stay for the admin). A banned mentor
loses the offer, is not listed, cannot accept or claim the mentor side; a banned student cannot ask. The player sees the
ban (and its end) in the cabinet and gets a notification; the admin list lifts bans; mentorship_ban / _unban in the admin log.

## Badges (profile, cabinet → Значки, Admin → Значки)

**SQL (run once):** `sql_badges.sql` (table `user_badges`). Without it badges are hidden.

25 badges in `Badges::CATALOG` (metric + threshold): character level 50/80/100, power 500k/1M/3M, top 100 / top 10 by
power on a server, mounts 5/15 and achievement points 2k/10k (role list extras), hours played 100/1000, guild leader, VIP
1/5/10, 1/2 years on the site, quests done 10/100, a weekly contest prize place / first place, 10 guild treasury gifts. A
badge is given when the owner opens the cabinet or the badge page and meets it (with its optional one-time reward) and
stays. Earned badges show on the public profile (/u/{id}). Admin → Значки: on / off per badge, one reward each. Settings:
`storage/data/badges.json`.

## Weekly growth contests (/contests, Admin → Змагання)

**SQL (run once, after `sql_activity.sql`):** `sql_contests.sql` (tables `contest_weeks`, `contest_results`). Without it
contests are hidden. No cron: the first role import (or page view) of a new week freezes last week.

Per server chosen in Admin → Змагання and ISO week (Monday 00:00 – Sunday 23:59 Kyiv): who grew the most in power, levels
and achievement points (each category on/off), from the character snapshots. One entry per account and category: its best
character. Not counted: characters not on a site account, banned / frozen accounts, the accounts excluded in the settings,
characters below the minimum level (default 30). /contests shows the live top 20 per category, the prizes, the viewer's
place and last week's winners (linked from the rating and the cabinet). Prizes per place 1, 2, 3 and 4–10 (up to 3 each,
like the VIP gifts). A finished week is frozen once (top 20 per category) and its winners are notified, but nothing is
given until the admin presses «Підтвердити видачу»; rows can be excluded before that (the other places do not move).
Given prizes appear in Admin → user → item operations (filter «Змагання тижня»). Settings: `storage/data/contests.json`.

## Guild war predictions (/predictions, Admin → Прогнози)

**SQL (run once):** `sql_predictions.sql` (tables `predictions`, `prediction_results`). Without it predictions are hidden.

Until the weekly close (admin day and hour, Kyiv) a logged-in player picks for each held territory of a server the guild
that will hold it after the war, and can change the pick until then. `resolve_after` hours after the close the week is
resolved once, by the first territory export (listterritory), role import or page view after that time, but only from a
territory export made after the close (an older one still shows the owners before the war). The owners are kept in
`prediction_results` (a territory without an owner is kept with no guild: every pick on it loses), every right pick gets
the rewards at once with a notification; a second run reuses the kept owners and rewards nobody twice. Settings:
`storage/data/predictions.json`.

## Scheduled events (Admin → Події)

**SQL (run once):** `sql_events.sql` (tables `site_events`, `site_event_opens`). Without it there are no events.

Each event has a start and an end (Kyiv), a title in uk (en / ru optional, empty = uk), an on switch and a type:
- **XP multiplier** (e.g. 2 for a weekend): multiplies every battle pass XP gain (check-in, cases, purchases, quest XP);
- **shop discount**: a % for chosen categories (none = the whole shop), only on items that allow the VIP discount; never
  added to the VIP or the item's own discount (the largest counts, `ShopRepo::discountFor`), still capped at 95% and at
  least 1 per pack, so the shown price and the charged price are the same;
- **limited case**: a card in cabinet → cases with N opens per account, an optional G-Coins price, up to 8 prizes
  (G-Coins, premium days, items to the unsellable free stack) chosen by weight; the user row is locked per open, so
  parallel requests cannot pass the limit. Opens are kept in `site_event_opens` (shown in the admin list); an opened case
  can be switched off but not deleted or turned into another type.

Overlapping events of one type: the largest multiplier / discount counts. While an event runs (and a day before it
starts) every non-admin page shows a banner with a countdown; a player can close it (kept in the browser per event).

## Screenshot / art contests (/art-contests, Admin → Конкурси робіт)

**SQL (run once):** `sql_art_contests.sql` (tables `art_contests`, `art_entries`, `art_votes`, `art_prizes`). Without it
the contests are hidden.

The admin creates a contest: title and description (uk, en / ru optional), entries from / until, voting from / until
(Kyiv; voting not before the entries) and up to 2 rewards for each of places 1-3. While entries are open a logged-in
player with a confirmed e-mail (not chat-banned) uploads one image per account (JPG / PNG / GIF / WebP up to 8 MB,
re-encoded to WebP at most 2560 px and stored in `public/uploads/gallery/` like the gallery uploads, `ac{contest}_{user}_…`)
and may withdraw it (the file and its votes go). While voting is open every account with a confirmed e-mail has one vote
per contest, never for its own entry, and may move it; counts are shown only after the voting. Moderators and admins
hide / show entries (hidden ones leave the voting and the ranking). After the voting the ranking is by votes (ties: the
earlier entry); on Admin → Конкурси робіт → the contest, «Підтвердити видачу» gives a place's prize to the entry now on
that place, once per place and once per entry (like the VIP rewards, with a notification). Hide rule breakers before
confirming. A contest with entries is only switched off, never deleted. PHP's `upload_max_filesize` / `post_max_size`
must allow 8 MB (as for the gallery).

## Moderator elections (/elections, Admin → Вибори модераторів)

**SQL (run once):** `sql_elections.sql` (tables `elections`, `election_candidates`, `election_votes`). Without it the
elections are hidden.

The admin creates an election: title and description (uk, en / ru optional), seats, applications from / until, voting
from / until (Kyiv; voting not before the applications end) and the requirements (defaults: to apply an account older
than 30 days with a character of level 50+, to vote 7 days and level 30+; both need a confirmed e-mail and no site, chat
or account ban — game bans follow the site ban). While applications are open an account (not admin / moderator already)
applies once with one of its characters, motivation (50+ characters), online hours and languages, and can edit (it goes
back to review) or withdraw it. Until the voting ends the admin approves or rejects applications (a reason is required to
reject; the applicant is notified); rejected ones are not on the ballot. While voting is open every eligible account has
one movable vote, never for itself; counts are shown after the voting. Then the candidates are ranked by counted votes
(ties: the earlier application), the first `seats` with at least one vote are elected, and every candidate is notified
once (the first page view after the end). «Призначити модератором» on the admin page gives the site moderator role
through the same `UserAdmin::setRole` as the user page (audit log `role` + `election_appoint`); nothing is granted
automatically. The admin page flags votes whose voter used an IP the candidate used (login history of 90 days and the
vote IP) or whose vote IP was used by 3+ voters, and votes can be voided / restored (a voided vote stays voided if the
voter votes again). An election with applications is only switched off, never deleted.

## Daily moderator reward (cabinet block, Admin → Модератори)

**SQL (run once):** `sql_mod_rewards.sql` (table `moderator_rewards`). Without it the reward is hidden.

Admin → Модератори: on / off, up to 3 rewards (G-Coins, premium days, items to the unsellable free stack, given like the
VIP gifts) and «also for admins» (off by default). An account with the moderator role claims them with a button in the
cabinet block «Нагорода модератора» once per Kyiv day (primary key user + day; a countdown shows the next one); missed
days do not add up. The role is read from the database at the claim, so a removed role stops it at once. Claims show in
Admin → user → item operations (filter «Нагорода модератора»). The same page reports every moderator for the last 30
days: days rewarded, their entries in the admin action log (`storage/logs/admin.log`, by type) and last seen. Settings:
`storage/data/mod_rewards.json`.

## Disk and backup alerts from the game host (tools/server/)

`tools/server/disk_guard.sh` (cron every 5 min) and `backup_check.sh` (nightly) run on the game host and send signed alerts
(same API secret as the export script) to `/api/server/alert`: a banner on every admin page while fresh, a notification
and an e-mail to the admins at most once an hour per level; "back to normal" clears it. Stored in
`storage/data/server_alerts.json` (works even when the database is down). Optional AUTO_STOP stops the game servers cleanly
at the critical level. Instructions in Ukrainian: `tools/server/README_UA.md`. No SQL.

## B-Coins as a reward (every reward form)

Wherever an admin picks a reward (VIP gifts, battle pass, quests, login streak, comeback, guild territory rewards and
guild goals, badges, mentorship, referrals, contests, art contests, predictions, event case, moderator reward), the
type list has "B-Coins · <server>" next to G-Coins, one per server in config `servers` (type `bcoins<N>`, credited to
`coins` for server 1 and `coinsN` for 2-5 through `BalanceRepo::change`, so the balance checksum and the secret are
unchanged). Saved configs keep working: `coins` still means G-Coins. The weekly VIP chest stays G-Coins (its own
number per level). No SQL.

## Moderator permissions (Admin → Права модераторів, admins only)

Per-section checkboxes, stored in `storage/data/mod_perms.json` (no SQL; a missing file = all on). Sections: events,
quests (+ streak, comeback), guild bonuses (+ goals, treasury settings), VIP, battle pass, contests, art contests,
predictions, badges, mentorship, referrals. Routes use the guard `perm:<section>`: admins always pass, moderators when
the section is on; menu items follow the same rule; POSTs keep the CSRF check. Everything else stays `admin`.
Moderator actions go to the admin log with their name and "(модератор)". A moderator cannot reward his own account:
contest prize delivery for a week where he is a winner, contest exclude / include of his own row, art contest prize
for his entry, mentorship review of a mentorship he is part of, mentorship ban / unban of himself (an admin does these).

## Site background and home video (Admin → Головна сторінка → Фон сайту, admins only)

- Background image: upload JPG / PNG / WebP (up to 10 MB, re-encoded to WebP, max 3840 px) or pick an earlier upload;
  "Скинути на стандартний" goes back to /assets/img/hero.webp. Applied on every page through
  `public/uploads/backgrounds/site-bg.css` (`--site-bg`, read by app.css; the CSP allows no inline styles) and the
  preload link in layout.php.
- Home video: upload MP4 / WebM (checked by signature) or a direct https link. Muted, autoplay, loop, playsinline,
  the background image as the poster, under the same dark overlay. app.js loads it only on screens wider than 760 px
  (unless "Показувати відео на мобільних" is on), never with prefers-reduced-motion, and removes it on a load error.
- Settings: `storage/data/background.json`; files: `public/uploads/backgrounds/` (must be writable by PHP, listed on the
  dashboard check). No SQL. Changes go to the admin log (`site_background`).
- Upload limit for videos = min(upload_max_filesize, post_max_size) shown in the form. For videos raise them in php.ini
  (e.g. `upload_max_filesize = 64M`, `post_max_size = 70M`) and nginx `client_max_body_size 70m;`, or use a link.

## Home header layout (Admin → Головна сторінка → Головний блок, admins only)

`storage/data/hero.json` (no SQL; missing = defaults): full screen (on), show logo (on), where the logo and the text stand: horizontal (left / center / right / spread = logo
left, text right) and vertical (top / center / bottom / split = logo at the top, text at the bottom), any pair; the old
single position is read as a pair (center → center/center, left → left/center, right → right/center, top → center/split)
until the form is saved; the «download» link is always centred; logo size (s / m / l), side characters (on), and an own logo (PNG / WebP with
transparency, re-encoded to `public/uploads/backgrounds/logo_*.webp`; reset = `/assets/img/logo.webp`; the header logo
is not changed). Full screen: the hero is `100svh` minus the sticky top bar (measured by app.js into `--topbar-h`),
content centred, "download" hint at the bottom, characters on the bottom edge sized by the height. On screens up to
760 px every position is centred. A hidden logo keeps the h1 for screen readers. Changes go to the admin log
(`site_hero`).

## Hero class videos (home «Класи героїв», Admin → Головна сторінка → Відео класів)

Per class 3 videos: «Вигляд» (looped) and two element attacks (played once, then back to the look), shown in place of
the static class art with buttons «Вигляд», «Атака: <стихія>» and a sound toggle (muted by default). Settings:
`storage/data/class_videos.json`, files: `public/uploads/classes/` (not in git, not in sam_v3_update.zip: they come as
`sam_v3_class_videos.zip`, unzip in the site root; the folder must be writable by PHP). No SQL.
- Loading: nothing until the section is near the screen, then only the selected class (preload none for the rest).
  Phones / touch screens and prefers-reduced-motion show the poster with ▶, a video starts only on a tap.
- MP4 uploads are rewritten with the index in front ("faststart", lossless, src/Repo/Mp4Faststart.php). There is no
  ffmpeg on the server or the dev PC, so the videos are not re-encoded (1280×720 H.264, 7-10 Mbit/s, 6-22 MB each).
- Posters: «Створити постери» / «Оновити всі постери» grab a frame in the admin's browser (needs HTTP range requests:
  nginx has them; the dev server got them in public/router.php).
- Import a folder (names <Class>.mp4 / <Class>_<element>.mp4, e.g. Warrior_feng.mp4):
  `php bin/import_class_videos.php <folder>` (classes Warrior 1, Assassin 2, Magician 3, Dancer 4, Archer 5,
  Nightblade 6; elements huo fire, shui water, feng wind, bing ice, guang light, an dark, tu earth, lei thunder, du poison).
- nginx: mp4 is served as a static file with ranges by default; `client_max_body_size` must allow the upload size
  for uploads through the admin page (or use the import script).

## New server launch (Admin → Новий сервер, admins only)

**SQL (run once):** `sql_server_launch.sql` (tables `launch_campaigns`, `launch_preregs`). Without it the admin page
says so and nothing is shown.

A campaign = server name, launch time (site time), optional end of the bonus, the server the bonus items are bound to
(or «ще не додано»), title / text in uk / en / ru, up to 5 rewards (shared reward picker), optional banner image
(`public/uploads/launch/`, re-encoded to WebP, not in git), «show count», «email at launch». Campaigns are kept as
history; ticking «Показувати банер» on one turns the others off. Every save / image / CSV export goes to the admin log.
- Before the launch: banner under the home hero (home page only) with a countdown (seconds from the server
  clock, launch time in the visitor's time zone), the bonus preview and «Передреєструватися». An account must be logged
  in, have a confirmed email and not be banned; once per campaign. Guests go to /launch/login → login or register →
  back to the banner. Several accounts from one IP are only flagged (red row, «IP ×N») in the admin list and the CSV.
- At the launch the page reloads itself; the banner says «Сервер відкрито». A pre-registered account takes the bonus
  once («Забрати бонус» on the home page): coins / premium as everywhere, items into an inventory stack bound to the
  target server (`user_inventory.currency_type = 'free@<cluster>'`: free, not sellable, not for the guild treasury,
  shown as «лише для <server>», only that server's characters in the send form; Delivery refuses another server
  before asking the game). With items and no target server the claim waits («скоро буде доступний»).
- The banner disappears after «бонус можна забрати до» or when the campaign is turned off.
- Launch notices: `cron/launch.php` (every 5 minutes) sends the site notification to every pre-registered account and,
  if the campaign has «email» ticked, a letter; without cron the home page sends site notifications in batches of 30.
