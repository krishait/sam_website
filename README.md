# Sword and Magic — site v3

New player website, written from scratch in plain PHP 8 (no framework).
It works on the **same MySQL/MariaDB database** as the old site (`jymf`) and does not change its structure.

## Structure

```
public/        <- the ONLY folder the web server may serve (DocumentRoot)
  index.php      front controller: every request goes through it
  assets/        css, js
src/           application code (namespace Sam\)
  Core/          router, request, session, CSRF, DB wrapper, views, translations
  Auth/          login, logout, remember-me
  Repo/          queries to existing tables (user, user_balances, characters, user_case_status)
  Security/      rate limiter, TOTP
templates/     HTML templates (all output escaped with e())
lang/          uk.php, en.php
config/        config.php (secrets, NOT in git), config.example.php
storage/logs/  app.log, mail.log
dev/           local development helpers (schema.sql = structure only, no player data)
```

## Security rules of this codebase

- SQL only through `Db::get()->one/all/exec($sql, $params)` — prepared statements, never values inside SQL text.
- Every POST is rejected without a valid CSRF token (form field `_csrf` or `X-CSRF-Token` header) and from a foreign `Origin`.
- Passwords: bcrypt (`user.password` is varchar(60)). Old plain-text passwords are accepted once and re-hashed.
- Login is limited to 5 failed attempts per IP per 15 minutes (shared `login_attempts` table).
- Remember-me tokens are stored hashed (sha256) and rotated on every use.
- Session cookie: HttpOnly, SameSite=Lax, Secure on HTTPS, new id after login.
- Strict Content-Security-Policy: no inline scripts or styles.
- Secrets live only in `config/config.php`, outside `public/`.

## Local development (Windows)

Requirements: PHP 8.1+ (`winget install PHP.PHP.8.3`), MariaDB (`winget install MariaDB.Server`).

1. Local DB (once): data dir in `%LOCALAPPDATA%\sam_v3_dev`, database `jymf_dev` on `127.0.0.1:3307`,
   structure imported from `dev/schema.sql`.
2. `config/config.php` points to that local DB, `mail.driver = log` (letters go to `storage/logs/mail.log`).
3. Test account: `php dev/seed.php <username> <password>` (refuses to run unless the DB name ends with `_dev`).
4. Run: `powershell -ExecutionPolicy Bypass -File dev\serve.ps1` → http://localhost:8080
5. Item delivery without a real game server: `php dev/fake_iweb.php 21899` (config `iweb` points to it locally;
   player ids ending in 999 get "mailbox full" after 2 letters, 666 are rejected). Log: `storage/logs/fake_iweb.log`.

## Production deployment (later)

- DocumentRoot → `sam_v3/public` (Apache: `.htaccess` included; nginx: `try_files $uri /index.php?$query_string;`).
- `config/config.php` from `config.example.php`: dedicated DB user (not root), `balance_secret` = old `BALANCE_SECRET_KEY`,
  `debug => false`, `mail.driver => sendgrid`.
- `storage/logs` and `public/uploads/avatars` must be writable by PHP; nothing in `public/uploads` is ever executed (nginx: `location ^~ /uploads/ { location ~ \.php$ { deny all; } }`).
- PayPal: `topup.paypal.mode = sandbox` with sandbox keys first, then `live`. `mock` works only with `app.debug = true`.

## Milestones

Launch instructions: see DEPLOY.md. Pre-launch check: `php bin/preflight.php`.

- [x] 1. Core, login / registration / e-mail confirmation / 2FA (email + authenticator), player cabinet (read-only)
- [x] 2. Opening cases (daily / weekly / rare / VIP / mystery), bonus server choice
- [x] 3. Shop + inventory (buy, sell, send to a character) with safe IWEB delivery
- [x] 4. Top-up (FunPay claim, PayPal redirect flow), settings (profile, password, 2FA email/app with local QR, avatar), password reset
- [x] 5. Rating, news (HTML whitelist), Google/Telegram login (no account takeover), weekly giveaway (+ cron/giveaway.php)
- [x] 7. Promo codes (shared with the in-game redemption, race-safe) and in-game mass mail (background worker, pause/stop, retry of missing letters)
- [x] 6. Admin panel: roles (admin / moderator), audit log, players (bans, balances, premium, chests, roles, 2FA reset), mass chests, news, shop editor, stuck deliveries, in-game mail
