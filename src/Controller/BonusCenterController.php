<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\BonusCenter;

/**
 * «Бонуси» (/bonuses, in the game /game/bonuses): everything to take now, one by one or «Забрати все», then every
 * reward block (cases, launch / server bonuses, streak, battle pass, promo codes; templates/partials/reward_blocks.php).
 */
final class BonusCenterController
{
    public function index(Request $request): void
    {
        $user = Auth::user();
        $data = CabinetController::data($user);
        render('bonuses/index', $data + [
            'blocks' => $data, // for partials/reward_blocks
            'title' => t('nav.bonuses'),
            'entries' => BonusCenter::entries($user),
            'summary' => Session::pull('bonus_summary'),
        ]);
    }

    public function claim(Request $request): void
    {
        ignore_user_abort(true); // items of a guild bonus go to the character: finish even when the tab closes
        set_time_limit(120);
        $r = BonusCenter::claim(Auth::user(), $request->input('id'));
        Session::flash($r['ok'] ? 'success' : 'error', $r['ok']
            ? t('bcenter.claimed_one', ['title' => $r['title'], 'reward' => self::labels($r['rewards'])]) . self::itemNote([$r])
            : t('bcenter.failed_one', ['title' => $r['title'], 'why' => self::why($r['error'])]));
        redirect('/bonuses');
    }

    public function claimAll(Request $request): void
    {
        ignore_user_abort(true);
        set_time_limit(300);
        $results = BonusCenter::claimAll(Auth::user());
        Session::put('bonus_summary', array_map(static fn ($r) => ['ok' => $r['ok'], 'title' => $r['title'],
            'text' => $r['ok'] ? self::labels($r['rewards']) : self::why($r['error'])], $results));
        $ok = count(array_filter($results, static fn ($r) => $r['ok']));
        Session::flash($ok > 0 ? 'success' : 'warn', $results === [] ? t('bcenter.nothing') : t('bcenter.claimed_all', ['n' => $ok, 'of' => count($results)]) . self::itemNote($results));
        redirect('/bonuses');
    }

    /** "100 GC, Преміум 3 дн." or "✔" when the reward has nothing to list (check-in XP). */
    public static function labels(array $rewards): string
    {
        return $rewards ? implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards)) : '✔';
    }

    /** " Предмети відправлено поштою персонажу X (S)." when a claimed reward holds items, like the case says. */
    private static function itemNote(array $results): string
    {
        $items = 0;
        foreach ($results as $r) {
            foreach ($r['ok'] ? (array) $r['rewards'] : [] as $rw) {
                $items += ($rw['type'] ?? '') === 'item' ? 1 : 0;
            }
        }
        return $items > 0 ? ' ' . \Sam\Domain\SendQueue::rewardNote((int) Auth::user()['id'], $items > 1) : '';
    }

    /** A short reason from a mechanic's error code. */
    private static function why(?string $code): string
    {
        return match ($code) {
            'claimed', 'already' => t('bcenter.why_claimed'),
            'gone' => t('bcenter.err_gone'),
            'no_funds', 'not_enough_funds' => t('bcenter.why_funds'),
            'balance_integrity', 'balance' => t('balance.balance_integrity'),
            null, '' => t('bcenter.why_other'),
            default => t('bcenter.why_code', ['code' => $code]),
        };
    }
}
