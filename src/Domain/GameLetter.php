<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Core\Lang;

/**
 * Title and text of an in-game letter that carries items from the site, in the player's site language, by where the
 * items came from: «Нагорода батл-пасу», «Приз зі скрині», «Покупка на сайті», «Шлях героя: рівень 40»...
 *
 * A letter key is "<source>[:<detail>]": the mechanic's class name as BonusLedger names it (BattlePass, Quests,
 * CaseOpener...), 'shop' for a purchase, '' for a send from «Не доставлені». Plain text only (no emoji: the game font
 * draws Cyrillic and Latin, nothing else is checked), the title at most TITLE_MAX and the text TEXT_MAX characters
 * (the game's mail fields; promo letters use 45 / 128). config 'shop.mail_localized' => false keeps the old fixed
 * config 'shop.mail_title' / 'shop.mail_text' for every letter.
 */
final class GameLetter
{
    public const TITLE_MAX = 40;
    public const TEXT_MAX = 120;

    /** Source class (or key) => the gmail.* lang key suffix. */
    private const KEYS = [
        'shop' => 'shop', '' => 'site',
        'CaseOpener' => 'case', 'BattlePass' => 'bp', 'Quests' => 'quest', 'VipRewards' => 'vip',
        'GuildRewards' => 'guild', 'GuildGoals' => 'guild', 'GuildFund' => 'guild', 'GuildTreasury' => 'guild',
        'ServerLaunch' => 'launch', 'ServerBonus' => 'server', 'ServerGoals' => 'server',
        'AccountBirthday' => 'birthday', 'HeroPath' => 'hero', 'LoginStreak' => 'streak',
        'CheckinCalendar' => 'checkin', 'HolidayCalendar' => 'holiday', 'Events' => 'event', 'Wheel' => 'wheel',
        'Contests' => 'contest', 'ArtContests' => 'contest', 'RatingRewards' => 'rating', 'Predictions' => 'predict',
        'Referrals' => 'friends', 'Mentorship' => 'friends', 'Comeback' => 'comeback', 'FirstSteps' => 'first',
        'FirstTopUp' => 'topup', 'TopUpLadder' => 'topup', 'Badges' => 'badge', 'ModRewards' => 'mod',
        'SocialBonus' => 'social', 'Promo' => 'promo',
    ];

    /** @return array{0: string, 1: string} title, text */
    public static function for(array $user, string $letter): array
    {
        $fallback = [(string) Config::get('shop.mail_title', 'Sword and Magic'), (string) Config::get('shop.mail_text', 'Item from the website inventory')];
        if (Config::get('shop.mail_localized', true) === false) {
            return $fallback;
        }
        [$source, $detail] = array_pad(explode(':', $letter, 2), 2, '');
        $key = self::KEYS[$source] ?? 'reward';
        $prev = Lang::locale();
        try {
            $lang = (string) ($user['lang'] ?? '');
            Lang::set(in_array($lang, (array) Config::get('app.langs', ['uk', 'en', 'ru']), true) ? $lang : 'uk');
            $params = ['n' => $detail, 'name' => (string) ($user['username'] ?? '')];
            $title = t('gmail.t_' . $key . ($detail !== '' && $key === 'hero' ? '_n' : ''), $params);
            $text = t('gmail.x_' . $key, $params);
        } finally {
            if ($prev !== '') {
                Lang::set($prev);
            }
        }
        if (str_starts_with($title, 'gmail.') || str_starts_with($text, 'gmail.')) {
            return $fallback;
        }
        return [self::cut($title, self::TITLE_MAX), self::cut($text, self::TEXT_MAX)];
    }

    /** Source of a send path of Delivery::send ('vip', 'guild') when the caller gave no letter. */
    public static function fromPath(string $path): string
    {
        return match ($path) {
            'vip' => 'VipRewards',
            'guild' => 'GuildRewards',
            default => '',
        };
    }

    private static function cut(string $s, int $max): string
    {
        $s = trim(preg_replace('/\s+/u', ' ', $s) ?? $s);
        return mb_strlen($s) > $max ? rtrim(mb_substr($s, 0, $max - 3)) . '...' : $s;
    }
}
