<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Repo\CaseRepo;
use Sam\Repo\CharacterRepo;

/**
 * Bonus center (/bonuses): everything the account can take right now, from every bonus mechanic, in one list. Each entry
 * has an id, where it comes from, its rewards and a claim closure that goes through the mechanic's own claim code (its
 * locks, limits and «once» keys), so taking it here or on its own page is the same. Entries marked `auto` need no choice
 * and no payment and are taken by «Забрати все»; the others (cases to open, the wheel; VIP gifts and guild bonuses with
 * items while there is no main character to mail them to) only link to their page. Items go by mail to the main
 * character (Кабінет → Персонажі). CabinetController::bonusCount() counts these.
 *
 * Entry: id, group (label key), icon, title, rewards (list|null), note (?string), href (its page), n (how many it stands
 * for: cases), auto (bool), claim (?callable(): list<array> rewards given).
 */
final class BonusCenter
{
    /**
     * Length of a period in seconds. Entries that go away when their period ends (quests, guild bonuses, guild fund)
     * also carry `until` (timestamp) and `span` (this length): RewardReminders warns before they are lost.
     */
    public const SPAN = ['daily' => 86400, 'weekly' => 7 * 86400, 'monthly' => 30 * 86400];

    /** @return list<array> */
    public static function entries(array $user): array
    {
        $out = [];
        foreach ([
            'cases', 'calendar', 'holiday', 'birthday', 'pass', 'quests', 'vip', 'mod', 'comeback', 'serverBonus', 'launch',
            'guild', 'serverGoals', 'rating', 'ladder', 'wheel',
        ] as $source) {
            try {
                array_push($out, ...self::$source($user));
            } catch (\Throwable $e) {
                \Sam\Core\ErrorHandler::log($e); // one broken mechanic never hides the others
            }
        }
        return $out;
    }

    /** Things to take now (the cabinet / game counter). */
    public static function count(array $user): int
    {
        return array_sum(array_column(self::entries($user), 'n'));
    }

    /**
     * Takes one entry. @return array{ok: bool, title: string, rewards: list<array>, error: ?string}
     */
    public static function claim(array $user, string $id): array
    {
        foreach (self::entries($user) as $e) {
            if ($e['id'] === $id && $e['claim'] !== null) {
                return self::run($e);
            }
        }
        return ['ok' => false, 'title' => t('bcenter.title'), 'rewards' => [], 'error' => 'gone'];
    }

    /** «Забрати все»: every auto entry, one by one (each in its own transaction). @return list<array> results of run() */
    public static function claimAll(array $user): array
    {
        $results = [];
        foreach (self::entries($user) as $e) {
            if ($e['auto'] && $e['claim'] !== null) {
                $results[] = self::run($e);
            }
        }
        return $results;
    }

    private static function run(array $e): array
    {
        try {
            $rewards = ($e['claim'])();
            return ['ok' => true, 'title' => $e['title'], 'rewards' => is_array($rewards) ? $rewards : [], 'error' => null];
        } catch (\Throwable $ex) {
            $class = (new \ReflectionClass($ex))->getShortName();
            $known = str_starts_with(get_class($ex), 'Sam\\Domain\\') || str_starts_with(get_class($ex), 'Sam\\Repo\\Balance') || $class === 'RuntimeException';
            if (!$known) {
                \Sam\Core\ErrorHandler::log($ex);
            }
            return ['ok' => false, 'title' => $e['title'], 'rewards' => [], 'error' => $known ? $ex->getMessage() : 'error'];
        }
    }

    private static function entry(string $id, string $group, string $icon, string $title, ?array $rewards, string $href, ?callable $claim, bool $auto = true, ?string $note = null, int $n = 1): array
    {
        return ['id' => $id, 'group' => $group, 'icon' => $icon, 'title' => $title, 'rewards' => $rewards, 'href' => $href,
            'claim' => $claim, 'auto' => $auto && $claim !== null, 'note' => $note, 'n' => $n];
    }

    private static function hasItems(array $rewards): bool
    {
        return in_array('item', array_column($rewards, 'type'), true);
    }

    /** The account's main character (still owned), or null: rewards with items are mailed to it. */
    private static function mainChar(array $user): ?array
    {
        static $cache = [];
        $id = (int) $user['id'];
        if (!array_key_exists($id, $cache)) {
            $ref = \Sam\Repo\MainCharacter::get($id);
            $cache[$id] = $ref !== null ? CharacterRepo::ownedBy((string) $user['userId'], $ref) : null;
        }
        return $cache[$id];
    }

    /** "Предмети прийдуть поштою персонажу X (S)." */
    private static function itemsTo(array $c): string
    {
        return t('bcenter.items_to', ['name' => char_name($c), 'server' => (string) (($c['ServerName'] ?? '') ?: '#' . $c['ServerClusterId'])]);
    }

    // ---------- sources ----------

    /** Cases ready to open (random prizes, opened on the cabinet with its animation): a link. */
    private static function cases(array $user): array
    {
        $c = CaseRepo::summary((int) $user['id']);
        $n = ((int) $user['bonus_svr'] >= 1 ? $c['daily'] + $c['weekly'] + ((int) $user['premium'] === 1 ? $c['premium'] : 0) : 0) + $c['mystery'];
        $vipLevel = (int) Vip::info(Vip::totalDonated((string) $user['username']))['level'];
        if ($vipLevel > 0 && CaseRepo::vipCooldownLeft($c['vip_last_opened']) === 0) {
            $n++;
        }
        return $n > 0 ? [self::entry('cases', 'bcenter.g_daily', '&#127873;', t('bcenter.cases', ['n' => $n]), null, '/bonuses#cases', null, false, t('bcenter.cases_note'), $n)] : [];
    }

    private static function calendar(array $user): array
    {
        if (!CheckinCalendar::enabled()) {
            return [];
        }
        $out = [];
        $st = CheckinCalendar::state((int) $user['id']);
        if (!isset($st['marked'][$st['today']])) {
            $r = CheckinCalendar::reward((int) $st['today']);
            $out[] = self::entry('calendar', 'bcenter.g_daily', '&#128197;', t('bcenter.calendar'), $r ? [$r] : [], '/cabinet/quests#calendar',
                static fn () => array_filter([CheckinCalendar::mark($user)]));
        }
        foreach ($st['bonuses'] as $b) {
            if ($b['ready'] && !$b['claimed']) {
                $days = (int) $b['days'];
                $out[] = self::entry('calendar-bonus:' . $days, 'bcenter.g_daily', '&#128197;', t('cal.bonus_n', ['n' => $days]), [$b['reward']], '/cabinet/quests#calendar',
                    static fn () => [CheckinCalendar::claimBonus($user, $days)]);
            }
        }
        return $out;
    }

    private static function holiday(array $user): array
    {
        if (!HolidayCalendar::active()) {
            return [];
        }
        $out = [];
        $st = HolidayCalendar::state((int) $user['id']);
        if (!isset($st['taken'][$st['today']])) {
            $r = HolidayCalendar::reward($st['today']);
            $out[] = self::entry('holiday', 'bcenter.g_daily', HolidayCalendar::icon(), HolidayCalendar::title(), $r ? [$r] : [], '/bonuses#holiday',
                static fn () => array_filter([HolidayCalendar::take($user)]));
        }
        $need = HolidayCalendar::grandDays();
        if ($need > 0 && $st['grand'] === null && $st['count'] >= $need) {
            $out[] = self::entry('holiday-grand', 'bcenter.g_daily', HolidayCalendar::icon(), HolidayCalendar::title() . ' · ' . t('hcal.grand'),
                [HolidayCalendar::settings()['grand']], '/bonuses#holiday', static fn () => [HolidayCalendar::claimGrand($user)]);
        }
        return $out;
    }

    private static function birthday(array $user): array
    {
        $c = AccountBirthday::current($user);
        return $c !== null && !$c['claimed'] ? [self::entry('birthday', 'bcenter.g_special', '&#127874;', t('bday.title_n', ['n' => $c['years']]), $c['rewards'],
            '/bonuses#birthday', static fn () => AccountBirthday::claim($user)['rewards'])] : [];
    }

    private static function pass(array $user): array
    {
        if (!BattlePass::enabled()) {
            return [];
        }
        $out = [];
        $st = BattlePass::state($user);
        if (!$st['checked_in']) {
            $out[] = self::entry('pass-checkin', 'bcenter.g_daily', '&#9889;', t('bcenter.pass_checkin'), null, '/bonuses#pass',
                static function () use ($user): array { BattlePass::checkIn($user); return []; }, true, t('bcenter.pass_checkin_note'));
        }
        foreach ($st['levels'] as $i => $def) {
            $level = $i + 1;
            if ($st['xp'] < (int) $def['xp']) {
                break;
            }
            foreach (BattlePass::TRACKS as $track) {
                if (!is_array($def[$track] ?? null) || isset($st['claimed'][$track . ':' . $level]) || ($track === 'paid' && !$st['paid_open'])) {
                    continue;
                }
                $out[] = self::entry("pass:$track:$level", 'bcenter.g_progress', '&#127894;', t('bcenter.pass_level', ['n' => $level, 'track' => t('bp.' . $track)]),
                    [$def[$track]], '/bonuses#pass', static fn () => [BattlePass::claim($user, $level, $track)]);
            }
        }
        return $out;
    }

    private static function quests(array $user): array
    {
        if (!Quests::enabled()) {
            return [];
        }
        $out = [];
        foreach (Quests::overview($user) as $list) {
            foreach ($list as $q) {
                if ($q['done'] && $q['claimed'] === null) {
                    $id = (string) $q['id'];
                    $out[] = self::entry('quest:' . $id, 'bcenter.g_progress', '&#127919;', \Sam\Controller\QuestController::title($q), $q['rewards'], '/cabinet/quests',
                        static fn () => Quests::claim($user, $id)['rewards'], true, $q['xp'] > 0 ? t('bcenter.xp', ['n' => $q['xp']]) : null)
                        + ['until' => Quests::resetAt($q['period']), 'span' => self::SPAN[$q['period']] ?? 86400];
                }
            }
        }
        return $out;
    }

    /** VIP gifts: one click; items go by mail to the main character (without one, the player picks it on the VIP page). */
    private static function vip(array $user): array
    {
        $level = (int) Vip::info(Vip::totalDonated((string) $user['username']))['level'];
        if ($level < 1 || !VipRewards::ready()) {
            return [];
        }
        $claimed = VipRewards::claimed((int) $user['id']);
        $out = [];
        foreach (array_slice(Vip::levels(), 0, $level) as $i => $l) {
            $n = $i + 1;
            if ($l['rewards'] === [] || isset($claimed[$n])) {
                continue;
            }
            $items = self::hasItems($l['rewards']);
            $main = $items ? self::mainChar($user) : null;
            $ref = $main !== null ? CharacterRepo::ref($main) : '';
            $out[] = self::entry('vip:' . $n, 'bcenter.g_special', '&#128081;', t('bcenter.vip', ['n' => $n]), $l['rewards'], '/cabinet/vip-rewards',
                $items && $main === null ? null : static fn () => VipRewards::claim($user, $n, $ref)['rewards'], true,
                $items ? ($main !== null ? self::itemsTo($main) : t('bcenter.pick_main')) : null);
        }
        return $out;
    }

    private static function mod(array $user): array
    {
        $s = ModRewards::state($user);
        return $s && !$s['claimed'] ? [self::entry('mod', 'bcenter.g_special', '&#128737;', t('bcenter.mod'), $s['rewards'], '/bonuses#mod-reward',
            static fn () => ModRewards::claim((int) $user['id']))] : [];
    }

    private static function comeback(array $user): array
    {
        $o = Comeback::offer($user);
        return $o ? [self::entry('comeback', 'bcenter.g_special', '&#128075;', t('bcenter.comeback'), $o['tier']['rewards'], '/bonuses#comeback',
            static fn () => Comeback::claim($user))] : [];
    }

    private static function serverBonus(array $user): array
    {
        $out = [];
        foreach (ServerBonus::offers($user) as $b) {
            $id = (int) $b['id'];
            $out[] = self::entry('sbonus:' . $id, 'bcenter.g_special', '&#127881;', ServerBonus::title($b), $b['rewards'], '/bonuses#server-bonus',
                static fn () => ServerBonus::claim($user, $id));
        }
        if (($fs = FirstSteps::view($user)) !== null && $fs['complete']) {
            $out[] = self::entry('first_steps', 'bcenter.g_special', '&#128099;', t('fsteps.title'), $fs['rewards'], '/cabinet#first-steps',
                static fn () => FirstSteps::claim($user));
        }
        if (($n = ServerBonus::newbieOffer($user)) !== null) {
            $out[] = self::entry('newbie', 'bcenter.g_special', '&#127793;', t('bcenter.newbie'), $n['rewards'], '/bonuses#server-bonus',
                static fn () => ServerBonus::claimNewbie($user));
        }
        return $out;
    }

    private static function launch(array $user): array
    {
        $v = ServerLaunch::view($user);
        return $v !== null && $v['can'] === 'claim' ? [self::entry('launch', 'bcenter.g_special', '&#128640;', ServerLaunch::text($v['c'], 'title'), $v['c']['rewards'],
            '/bonuses#launch-rewards', static fn () => ServerLaunch::claim($user))] : [];
    }

    /**
     * Guild bonuses, guild goals, guild fund. A guild bonus with items goes to the main character when it qualifies,
     * else to the only one that does; with several and none of them the main one, the pick is on its page.
     */
    private static function guild(array $user): array
    {
        $out = [];
        if (GuildRewards::ready()) {
            foreach (GuildRewards::overview($user) as $r) {
                if ($r['claimed'] !== null || $r['chars'] === []) {
                    continue;
                }
                $items = self::hasItems($r['rewards']);
                $main = self::mainChar($user);
                $mainRef = $main !== null ? CharacterRepo::ref($main) : null;
                $char = $r['chars'][0];
                foreach ($r['chars'] as $c) {
                    if (CharacterRepo::ref($c) === $mainRef) {
                        $char = $c;
                    }
                }
                $ref = CharacterRepo::ref($char);
                $pick = $items && count($r['chars']) > 1 && $ref !== $mainRef;
                $row = (string) $r['key'];
                $out[] = self::entry('gbonus:' . $r['server'] . ':' . $row, 'bcenter.g_guild', '&#9873;', t('gbonus.title') . ' · ' . $r['name'], $r['rewards'], '/cabinet/guild-rewards',
                    $pick ? null : static fn () => GuildRewards::claim($user, $row, $ref)['rewards'], true, $pick ? t('bcenter.pick_char') : ($items ? self::itemsTo($char) : null))
                    + ['until' => GuildRewards::nextResetFor($row)->getTimestamp(), 'span' => Purgatory::isPurgatory($row) ? 14 * 86400 : self::SPAN[GuildRewards::settings()['period']]];
            }
        }
        foreach (GuildGoals::overview($user) as $g) {
            if ($g['char'] === null) {
                continue;
            }
            $ref = CharacterRepo::ref($g['char']);
            foreach ($g['goals'] as $goal) {
                if ($goal['done'] && $goal['claimed'] === null) {
                    $gid = (string) $goal['id'];
                    $out[] = self::entry('ggoal:' . $g['key'] . ':' . $gid, 'bcenter.g_guild', '&#127919;', \Sam\Controller\GuildRewardController::goalTitle($goal), $goal['rewards'],
                        '/cabinet/guild-rewards#goals', static fn () => GuildGoals::claim($user, $gid, $ref)['rewards']);
                }
            }
        }
        foreach (GuildFund::overview($user) as $f) {
            if ($f['claimed'] === null && $f['amount'] > 0 && $f['chars']) {
                $ref = CharacterRepo::ref($f['chars'][0]);
                $out[] = self::entry('gfund:' . $f['server'] . ':' . $f['guild']['id'], 'bcenter.g_guild', '&#129689;', t('gfund.title') . ' · ' . $f['guild']['name'], [$f['reward']],
                    '/cabinet/guild-rewards#fund', static fn () => [GuildFund::claim($user, $ref)['reward']])
                    + ['until' => $f['until'], 'span' => self::SPAN[GuildRewards::settings()['period']]];
            }
        }
        return $out;
    }

    private static function serverGoals(array $user): array
    {
        $out = [];
        foreach (ServerGoals::overview($user) as $s) {
            if (!$s['joined']) {
                continue;
            }
            $server = (int) $s['server'];
            foreach ($s['goals'] as $g) {
                if ($g['done'] && $g['claimed'] === null) {
                    $gid = (string) $g['id'];
                    $out[] = self::entry('sgoal:' . $server . ':' . $gid, 'bcenter.g_progress', '&#127757;', \Sam\Controller\CommunityRewardController::goalTitle($g), $g['rewards'],
                        '/bonuses#server-goals', static fn () => ServerGoals::claim($user, $server, $gid)['rewards']);
                }
            }
        }
        return $out;
    }

    /** A free spin of the wheel of fortune today: a link (the spin is random and animated on its page). */
    private static function wheel(array $user): array
    {
        if (!Wheel::enabled() || ($free = Wheel::state((int) $user['id'])['free']) < 1) {
            return [];
        }
        return [self::entry('wheel', 'bcenter.g_daily', '&#127905;', t('wheel.free_spins', ['n' => $free]), null, '/wheel', null, false, t('wheel.center_note'), $free)];
    }

    private static function ladder(array $user): array
    {
        if (!TopUpLadder::enabled()) {
            return [];
        }
        $out = [];
        foreach (TopUpLadder::state((int) $user['id'])['steps'] as $s) {
            if ($s['reached'] && $s['claimed'] === null) {
                $amount = (int) $s['amount'];
                $out[] = self::entry('ladder:' . $amount, 'bcenter.g_special', '&#128200;', t('ladder.title') . ' · ' . t('ladder.from', ['n' => number($amount)]), $s['rewards'],
                    '/topup#ladder', static fn () => TopUpLadder::claim($user, $amount));
            }
        }
        return $out;
    }

    private static function rating(array $user): array
    {
        if (!RatingRewards::enabled()) {
            return [];
        }
        RatingRewards::freezeDue();
        $out = [];
        foreach (RatingRewards::won($user) as $w) {
            if ($w['claimed'] === null) {
                $server = (int) $w['server'];
                $board = (string) $w['board'];
                $out[] = self::entry('rating:' . $server . ':' . $board, 'bcenter.g_progress', '&#127894;', RatingRewards::boardName($board) . ' · ' . t('rrew.place', ['n' => $w['place']]),
                    $w['rewards'], '/cabinet/rating-rewards', static fn () => RatingRewards::claim($user, $server, $board)['rewards']);
            }
        }
        return $out;
    }
}
