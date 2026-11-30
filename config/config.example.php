<?php
// Copy to config/config.php and fill in. config.php is never committed to git.
// This folder is outside public/, so the web server never serves it.
return [
    'app' => [
        'name' => 'Sword and Magic',
        'url' => 'https://snmo.fun',          // used in e-mail links
        // Other domains of the same site (Google sign-in returns to the domain it started on; add each one
        // as an authorized origin and redirect URI https://<domain>/auth/google/callback in Google Cloud Console).
        'domains' => [],                    // e.g. ['www.snmo.fun', 'play.example.com']
        'debug' => false,                     // true only on a local machine
        'timezone' => 'Europe/Kyiv',
        'default_lang' => 'uk',               // for visitors who picked none and whose browser language is not in langs
        'langs' => ['uk', 'en', 'ru'],
        'lang_from_browser' => true,          // false: ignore the browser's language (Accept-Language), go straight to default_lang
        'trusted_proxy' => null,              // IP of a reverse proxy (Cloudflare/nginx), if any
    ],

    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'jymf',
        'user' => 'CHANGE_ME',               // a dedicated user, not root
        'pass' => 'CHANGE_ME',
    ],

    'security' => [
        // Must be the same value as BALANCE_SECRET_KEY of the old site, otherwise every balance shows as "check failed".
        'balance_secret' => 'CHANGE_ME',
        // true: new accounts get verified = 0 until the e-mail link is clicked (no cases until then).
        'require_email_verification' => true,
    ],

    // Game login tokens are signed with this secret; the game server's ctrlext.conf must have the same
    // secret= value (64 hex chars: openssl rand -hex 32). Used by GameLogin (Google/Telegram) and samapi/Login.php.
    'game' => [
        'token_secret' => '',
    ],

    // Promo codes (gift_code / gift_logs, also read by the game) and mass mail jobs.
    'db_sam' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'sam_db',
        'user' => 'CHANGE_ME',
        'pass' => 'CHANGE_ME',
    ],

    // Orders written by the FunPay parser bot (read) + donation agreements (write).
    'db_funpay' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'funpay_orders',
        'user' => 'CHANGE_ME',
        'pass' => 'CHANGE_ME',
    ],

    'topup' => [
        'funpay' => [
            'enabled' => true,
            'lot_url' => 'https://funpay.com/lots/offer?id=31467707',
            'title_contains' => 'Sword And Magic',   // orders of other lots are refused
            'statuses' => ['Закрыт', 'Оплачен'],
        ],
        'paypal' => [
            'enabled' => true,
            'mode' => 'sandbox',                  // 'live' | 'sandbox' | 'mock' (mock only works with app.debug)
            'client_id' => '',
            'secret' => '',
            'price_per_coin' => 0.05,                 // USD
            'min' => 100,
            'max' => 50000,
        ],
        // Monobank jar ("банка"), players in Ukraine. Secrets here; on/off, jar link, rate and minimum in admin → Payments.
        // token: personal API token of the jar owner (https://api.monobank.ua/). jar_id may stay empty: it is found
        // by the jar link (admin → Payments); or set it from: php bin/monobank.php jars
        'monobank' => [
            'enabled' => false,
            'token' => '',
            'jar_id' => '',
            'jar_url' => '',              // https://send.monobank.ua/jar/...
            'coins_per_uah' => 1,
            'min_uah' => 10,
        ],
        'premium_bonus' => ['min_coins' => 100, 'days' => 7],
    ],

    'social' => [
        'mock' => false,                       // local fake provider pages (works only with app.debug)
        'google' => [
            'enabled' => false,
            'client_id' => '',                  // Google Cloud console -> OAuth client (Web), redirect URI: <app.url>/auth/google/callback
            'client_secret' => '',
        ],
        'telegram' => [
            'enabled' => false,
            'bot_token' => '',                  // @BotFather token; set the bot's domain with /setdomain
            // Only on a copy of the site on another server whose domain is not the bot's: the bot's domain (a site that
            // lists this domain in its app.domains); Telegram sign-in then goes through it. Same bot_token on both.
            'domain' => '',                     // e.g. 'snmo.fun'
        ],
    ],

    'giveaway' => ['days' => 7, 'pool_percent' => 110, 'min_pool' => 500, 'coins_per_winner' => 500],

    // ServerName values shown in the rating; empty = every server found in characters
    'rating' => ['servers' => ['S1-4 Lumina']],

    'mail' => [
        // Tried in this order until one accepts the letter (failures: storage/logs/mail_errors.log).
        // sendgrid | smtp | smtp2 | mail (PHP mail()) | log (storage/logs/mail.log, local only)
        'transports' => ['sendgrid', 'smtp', 'smtp2', 'mail'],
        'sendgrid_key' => 'CHANGE_ME',
        // 'sendgrid_from' => 'admin@snmo.fun', // must be a verified Sender Identity in SendGrid (default: from)
        'from' => 'admin@snmo.fun',
        'from_name' => 'Sword and Magic',
        // SMTP via PHPMailer. Port 465 = 'ssl', 587 = 'tls'; port 25 is blocked by most VPS providers.
        'smtp' => [
            'host' => '',                     // e.g. the mail server of your domain or provider
            'port' => 465,
            'secure' => 'ssl',
            'user' => '',
            'pass' => '',
            // 'from' => 'admin@snmo.fun',    // sender address if it differs from user
        ],
        // Second SMTP account: the old site used Gmail (an app password, not the account password).
        'smtp2' => [
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'secure' => 'tls',
            'user' => '',                     // the Gmail address
            'pass' => '',                     // Google account -> Security -> App passwords
        ],
    ],

    'cases' => [
        // [min, max] coins for normal players, then for premium (same as the old site)
        'rewards' => [
            'daily' => [[20, 40], [40, 80]],
            'weekly' => [[200, 250], [400, 450]],
            'premium' => [[400, 450], [600, 650]],
        ],
        'vip_per_level' => 100, // G-Coins per VIP level, once a week
        'mystery' => [
            'exclude_categories' => ['gems', 'blessings', 'other', 'vipshop', 'test', 'siteitem'],
            // Empty = every item has the same chance (old site). Example with rarity weights:
            // ['common' => 500, 'uncommon' => 250, 'rare' => 150, 'epic' => 70, 'legendary' => 25, 'mythic' => 4, 'overlord' => 1]
            'rarity_weights' => [],
        ],
    ],

    // bonus_svr / ServerClusterId -> name shown in the cabinet
    'servers' => [
        1 => 'S1-4 Lumina',
        2 => 'Test',
    ],

    // Game servers' IWEB ports by ServerClusterId (characters.ServerClusterId). Only listed servers accept items.
    'iweb' => [
        1 => ['host' => 'eu-gs1.snmo.fun', 'port' => 21800],   // S1-4 Lumina
        2 => ['host' => 'eu-gs1.snmo.fun', 'port' => 31800],   // Test
    ],
    // mail_result: seconds to wait for MailToPlayer's second (final) answer - none = the letter is "uncertain"
    'iweb_timeouts' => ['connect' => 3, 'read' => 10, 'mail_result' => 5],

    'shop' => [
        'per_page' => 48,
        'max_packs' => 999,          // per purchase
        'send_max_batches' => 20,    // letters per send request (items = max_stack * this)
        'mail_title' => 'Sword and Magic',
        'mail_text' => 'Item from the website inventory',
    ],

    'mass_mail' => ['batch' => 50, 'pause_ms' => 50],

    'links' => [
        'discord' => 'https://discord.gg/Stc3UCNf',
        'telegram' => 'https://t.me/sam_mmorpg',
        'youtube' => 'https://www.youtube.com/@SwordAndMagic',
        'download_apk' => 'https://snmo.fun/download/apk/sam2.9.9.apk',
    ],
    // The old site (same server). Photos users uploaded there (user.photo = "uploads/...") are shown from <site_dir>/uploads.
    // With aaPanel anti-XSS (open_basedir) add that folder to open_basedir, otherwise old photos are not shown.
    'legacy' => [
        'site_dir' => '/www/wwwroot/sam',
        // Where the old uploads/ (gallery, guides, chat, photos) are looked for. Default: <site_dir>/uploads, then
        // public/uploads and storage/uploads of this site, so a copy there keeps working after the old site is gone.
        // 'uploads_dirs' => ['/www/wwwroot/sam_v3/public/uploads', '/www/wwwroot/sam/uploads'],
    ],
    // Chat: who gets the "Support" private messages (user.id; the old site used 1), messages per minute per user.
    'chat' => ['support_user_id' => 1, 'rate_per_minute' => 15, 'translate_key' => ''],   // translate_key: Google Cloud Translation API key (empty = no Translate button)
    // Home page defaults (the admin can change them in Admin -> Home page; saved in storage/data/site.json).
    'site' => [
        'trailer' => '0njGDsSpXCs',
        'android_version' => '2.9.9',
        'android_apk' => 'https://snmo.fun/download/apk/sam2.9.9.apk',
        'android_play' => '',
        'windows_version' => '',
        'windows_url' => '',
    ],
    // Scripts on the game server (tools/game_export_roles.sh) sign their uploads with this secret (32+ characters).
    // Empty = the /api endpoints are off. Generate one with: php -r "echo bin2hex(random_bytes(24));"
    'api' => ['secret' => ''],
];
