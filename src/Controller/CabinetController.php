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
        render('cabinet/index', $this->data(Auth::user()) + ['title' => t('cabinet.title')]);
    }

    /** GET /game/bonuses: only the bonus blocks of the cabinet, for the game client (button under HP). */
    public function bonuses(Request $request): void
    {
        render('cabinet/index', $this->data(Auth::user()) + ['title' => t('nav.bonuses'), 'gameBonus' => true]);
    }

    /**
     * How many bonuses can be taken right now (red dot on the game button and the Bonuses tab).
     * Cheap enough for every game-mode page and the game's poll.
     */
    public static function bonusCount(array $user): int
    {
        $id = (int) $user['id'];
        $n = 0;
        try {
            $cases = CaseRepo::summary($id);
            if ((int) $user['bonus_svr'] >= 1) {
                $n += $cases['daily'] + $cases['weekly'] + ((int) $user['premium'] === 1 ? $cases['premium'] : 0);
            }
            $n += $cases['mystery'];
            $vipLevel = (int) Vip::info(Vip::totalDonated((string) $user['username']))['level'];
            if ($vipLevel > 0 && CaseRepo::vipCooldownLeft($cases['vip_last_opened']) === 0) {
                $n++;
            }
            $n += \Sam\Domain\VipRewards::claimableCount($user, $vipLevel);
            $n += \Sam\Domain\GuildRewards::claimableCount($user) + \Sam\Domain\GuildGoals::claimableCount($user) + \Sam\Domain\GuildFund::claimableCount($user);
            if (\Sam\Domain\Quests::enabled()) {
                $n += \Sam\Domain\Quests::claimableCount($user);
            }
            if (\Sam\Domain\BattlePass::enabled() && !\Sam\Domain\BattlePass::state($user)['checked_in']) {
                $n++;
            }
            $mod = \Sam\Domain\ModRewards::state($user);
            if ($mod && !$mod['claimed']) {
                $n++;
            }
            if (\Sam\Domain\Comeback::offer($user)) {
                $n++;
            }
            $n += \Sam\Domain\ServerBonus::claimableCount($user); // server bonuses and the new player bonus
            if (\Sam\Domain\AccountBirthday::claimable($user)) { // the account's birthday gift
                $n++;
            }
            $n += \Sam\Domain\ServerGoals::enabled() ? \Sam\Domain\ServerGoals::claimableCount($user) : 0;
            if (\Sam\Domain\HolidayCalendar::todayOpen($id)) { // today's holiday gift
                $n++;
            }
            if (\Sam\Domain\RatingRewards::enabled()) {
                $n += \Sam\Domain\RatingRewards::claimableCount($user);
            }
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e);
        }
        return $n;
    }

    private function data(array $user): array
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
            'bonusCoin' => BalanceRepo::coinColumnForServer((int) $user['bonus_svr']),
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
        redirect('/cabinet#characters');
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
        redirect('/cabinet#characters');
    }

    public function removeCharacter(Request $request): void
    {
        $ok = CharacterSync::remove(Auth::user(), (int) $request->input('server'), trim($request->input('char')));
        Session::flash($ok ? 'success' : 'error', $ok ? t('chars.removed') : t('account.err_char_bad'));
        redirect('/cabinet#characters');
    }
}
