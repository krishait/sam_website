<?php
// Copy to config/config.php and fill in. config.php is never committed to git.
// This folder is outside public/, so the web server never serves it.
return [
    'app' => [
        'name' => 'Sword and Magic',
        'url' => 'https://snmo.fun',          // used in e-mail links
        'debug' => false,                     // true only on a local machine
        'timezone' => 'Europe/Kyiv',
        'default_lang' => 'uk',
        'langs' => ['uk', 'en'],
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

    'mail' => [
        'driver' => 'sendgrid',               // 'log' writes letters to storage/logs/mail.log instead
        'sendgrid_key' => 'CHANGE_ME',
        'from' => 'admin@snmo.fun',
        'from_name' => 'Sword and Magic',
    ],

    // bonus_svr / ServerClusterId -> name shown in the cabinet
    'servers' => [
        1 => 'EU S4 Elysium',
        2 => 'S2',
        3 => 'S3',
        4 => 'S4',
        5 => 'S5 Sanctuary',
    ],

    'links' => [
        'discord' => 'https://discord.gg/Stc3UCNf',
        'telegram' => 'https://t.me/sam_mmorpg',
        'youtube' => 'https://www.youtube.com/@SwordAndMagic',
        'download_apk' => 'https://snmo.fun/download/apk/sam2.9.9.apk',
    ],
];
