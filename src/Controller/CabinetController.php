<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Core\View;
use Sam\Domain\AccountException;
use Sam\Domain\CharacterSync;
use Sam\Domain\Vip;
use Sam\Security\RateLimiter;
use Sam\Repo\BalanceRepo;
use Sam\Repo\CaseRepo;
use Sam\Repo\CharacterRepo;
use Sam\Repo\UserRepo;

final class CabinetController
{
    public function index(Request $request): void
    {
        $user = Auth::user();
        render('cabinet/index', self::data($user) + self::giveaway((int) $user['id']) + ['title' => t('cabinet.title')]);
    }

    /** «Розіграш тижня» for the cabinet (moved from the top-up page): drawn when due, then this account's part. */
    public static function giveaway(int $userId): array
    {
        if (!\Sam\Domain\Giveaway::enabled()) {
            return ['giveaway' => null, 'gw' => null, 'lastWinners' => [], 'gwOn' => false];
        }
        try {
            \Sam\Domain\Giveaway::processDue();
            $g = \Sam\Domain\Giveaway::active();
            return ['giveaway' => $g, 'gw' => $g ? \Sam\Domain\Giveaway::forUser($g, $userId) : null, 'lastWinners' => \Sam\Domain\Giveaway::lastWinners(), 'gwOn' => true];
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e); // never break the cabinet because of the giveaway
            return ['giveaway' => null, 'gw' => null, 'lastWinners' => [], 'gwOn' => false];
        }
    }

    /** GET /cabinet/characters: every character of the account (details, sync, add / remove) and the main character. */
    public function characters(Request $request): void
    {
        $user = Auth::user();
        render('cabinet/characters', [
            'title' => t('cabinet.characters'),
            'characters' => CharacterRepo::forAccount((string) $user['userId']),
            'mainRef' => \Sam\Repo\MainCharacter::get((int) $user['id']),
        ]);
    }

    /** GET /game/bonuses: the «Бонуси» page for the game client (button under HP), the same as /bonuses. */
    public function bonuses(Request $request): void
    {
        (new BonusCenterController())->index($request);
    }

    /**
     * How many bonuses can be taken right now (red dot on the game button and the Bonuses tab).
     * Cheap enough for every game-mode page and the game's poll.
     */
    public static function bonusCount(array $user): int
    {
        // Kept a minute in the session (every page shows it); any POST drops it (public/index.php), so a claim is
        // seen on the next page at once.
        $cached = $_SESSION['_bonus_n'] ?? null;
        if (is_array($cached) && ($cached['u'] ?? 0) === (int) $user['id'] && ($cached['at'] ?? 0) > time() - 60) {
            return (int) $cached['n'];
        }
        try {
            $n = \Sam\Domain\BonusCenter::count($user); // every mechanic, the same list as /bonuses
            if (session_status() === PHP_SESSION_ACTIVE) {
                $_SESSION['_bonus_n'] = ['u' => (int) $user['id'], 'at' => time(), 'n' => $n];
            }
            return $n;
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
            return 0;
        }
    }
    /** Everything the cabinet and «Бонуси» (reward blocks) show. */
    public static function data(array $user): array
    {
        $id = (int) $user['id'];

        $donated = Vip::totalDonated((string) $user['username']);
        $vip = Vip::info($donated) + ['total' => $donated];
        $cases = CaseRepo::summary($id);

        $characters = CharacterRepo::forAccount((string) $user['userId']);
        try {
            $promos = \Sam\Domain\Promo::availableFor($user, $characters);
            // Already activated codes follow, greyed out.
            $promos = [...$promos, ...array_map(static fn ($g) => $g + ['used' => true], \Sam\Domain\Promo::usedBy($user, $promos))];
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e); // promo DB down: the cabinet still opens
            $promos = [];
        }
        // New badges are given when the owner opens the cabinet (or the badge page).
        $badgesOn = \Sam\Domain\Badges::enabled();
        if ($badgesOn) {
            \Sam\Domain\Badges::sync($user);
        }
        return [
            'user' => $user,
            'balances' => BalanceRepo::forUser($id),
            'bonusCoin' => BalanceRepo::coinColumnForServer(\Sam\Domain\Servers::bonusOf($user)),
            'characters' => $characters,
            'promos' => $promos,
            'cases' => $cases,
            'vipCooldown' => CaseRepo::vipCooldownLeft($cases['vip_last_opened']),
            'vip' => $vip,
            'vipGifts' => \Sam\Domain\VipRewards::claimableCount($user, (int) $vip['level']),
            'guildGifts' => \Sam\Domain\GuildRewards::claimableCount($user) + \Sam\Domain\GuildGoals::claimableCount($user) + \Sam\Domain\GuildFund::claimableCount($user),
            'questsOn' => \Sam\Domain\Quests::enabled() || \Sam\Domain\CheckinCalendar::enabled(),
            'badgesOn' => $badgesOn,
            'questsDone' => \Sam\Domain\Quests::claimableCount($user),
            'ratingGifts' => \Sam\Domain\RatingRewards::enabled() ? \Sam\Domain\RatingRewards::claimableCount($user) : 0,
            'pass' => \Sam\Domain\BattlePass::enabled() ? \Sam\Domain\BattlePass::state($user) : null,
            'logins' => UserRepo::recentLogins($id, 5),
            'bonusTotal' => self::bonusCount($user),
        ];
    }

    // ---------- characters (refreshed from the game servers, read-only) ----------

    /** POST, auto=1 from the page itself (at most every 10 min) or the Refresh button (at most once a minute). */
    public function syncCharacters(Request $request): void
    {
        $user = Auth::user();
        $auto = $request->input('auto') === '1';
        $result = null;
        try {
            if ($auto) {
                $result = CharacterSync::syncIfDue($user);
            } else {
                $limiter = new RateLimiter(1, 1);
                $key = 'csyncm:' . (int) $user['id'];
                if (!$limiter->tooMany($key)) {
                    $limiter->hit($key);
                    $result = CharacterSync::syncAccount($user);
                }
            }
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
        }
        $changes = $result === null ? 0 : $result['added'] + $result['removed'];
        $message = $result === null ? ($auto ? '' : t('chars.sync_wait'))
            : ($result['servers'] === 0 ? ($auto ? '' : t('chars.sync_none'))
                : ($auto && $changes === 0 ? '' : t('chars.sync_done', ['a' => $result['added'], 'u' => $result['updated'], 'r' => $result['removed']])));
        if ($request->wantsJson()) {
            $changed = $result !== null && ($result['added'] + $result['removed'] + $result['updated']) > 0;
            json_response([
                'ok' => true,
                'message' => $message,
                'html' => $changed || !$auto ? View::partial('cabinet_characters', ['characters' => CharacterRepo::forAccount((string) $user['userId'])]) : null,
            ]);
            return;
        }
        if ($message !== '') {
            Session::flash($result === null || $result['servers'] === 0 ? 'warn' : 'success', $message);
        }
        redirect('/cabinet/characters');
    }

    public function addCharacter(Request $request): void
    {
        try {
            $name = CharacterSync::addById(Auth::user(), (int) $request->input('server'), trim($request->input('char')));
            Session::flash('success', t('chars.added', ['name' => $name]));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (\InvalidArgumentException) {
            Session::flash('error', t('account.err_char_bad'));
        }
        redirect('/cabinet/characters');
    }

    public function removeCharacter(Request $request): void
    {
        $ok = CharacterSync::remove(Auth::user(), (int) $request->input('server'), trim($request->input('char')));
        Session::flash($ok ? 'success' : 'error', $ok ? t('chars.removed') : t('account.err_char_bad'));
        redirect('/cabinet/characters');
    }
}
