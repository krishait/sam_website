<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Config;
use Sam\Core\Db;
use Sam\Core\Lang;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\CaseException;
use Sam\Domain\CaseOpener;
use Sam\Repo\BalanceException;

final class CaseController
{
    /** POST /cabinet/cases/{type}: JSON for the page script, redirect + message without JS. */
    public function open(Request $request, string $type): void
    {
        if ($type === 'mystery' && (int) $request->input('count') === CaseOpener::MANY) {
            $this->openMany($request);
            return;
        }
        try {
            $result = CaseOpener::open(Auth::user(), $type);
        } catch (CaseException $e) {
            $this->fail($request, t('cases.err_' . $e->getMessage()));
        } catch (BalanceException $e) {
            $this->fail($request, t('balance.' . $e->getMessage()));
        }

        \Sam\Domain\BattlePass::addXp(Auth::user(), 'case'); // battle pass XP (never breaks the case)
        $prize = $this->describe($result);
        if ($request->wantsJson()) {
            // opened by fetch: no flash, so the notification center keeps it as read history here
            \Sam\Domain\Notifications::storeFlashes((int) Auth::id(), [['type' => 'success', 'message' => t('cases.won', ['prize' => $prize['title']])]]);
            json_response(['ok' => true, 'type' => $type, 'prize' => $prize, 'remaining' => $result['remaining'], 'balance' => $result['balance'] ?? null, 'currency' => $result['currency'] ?? null]);
            return;
        }
        Session::flash('success', t('cases.won', ['prize' => $prize['title']]));
        redirect('/bonuses#cases');
    }

    /** Mystery case ×10: one request, all ten or none; the window shows every prize. */
    private function openMany(Request $request): void
    {
        try {
            $results = CaseOpener::openMysteryMany(Auth::user(), CaseOpener::MANY);
        } catch (CaseException $e) {
            $this->fail($request, t('cases.err_' . $e->getMessage(), ['n' => CaseOpener::MANY]));
        } catch (BalanceException $e) {
            $this->fail($request, t('balance.' . $e->getMessage()));
        }
        foreach ($results as $ignored) {
            \Sam\Domain\BattlePass::addXp(Auth::user(), 'case'); // the same XP as ten single opens
        }
        $prizes = array_map(fn ($r) => $this->describe($r), $results);
        $remaining = $results[count($results) - 1]['remaining'];
        if ($request->wantsJson()) {
            \Sam\Domain\Notifications::storeFlashes((int) Auth::id(), [['type' => 'success', 'message' => t('cases.won', ['prize' => implode(', ', array_column($prizes, 'title'))])]]);
            json_response(['ok' => true, 'type' => 'mystery', 'prizes' => $prizes, 'remaining' => $remaining, 'balance' => null, 'currency' => null]);
            return;
        }
        Session::flash('success', t('cases.won', ['prize' => implode(', ', array_column($prizes, 'title'))]));
        redirect('/bonuses#cases');
    }

    /** POST /cabinet/bonus-server: which server's B-Coins the cases pay into. */
    public function selectServer(Request $request): void
    {
        $svr = (int) $request->input('bonus_svr');
        if (!\Sam\Domain\Servers::exists($svr)) {
            Session::flash('error', t('cases.err_no_server'));
            redirect('/bonuses#cases');
        }
        Db::get()->exec('UPDATE user SET bonus_svr = ? WHERE id = ?', [$svr, (int) Auth::id()]);
        Session::flash('success', t('cases.server_saved'));
        redirect('/bonuses#cases');
    }

    /** POST /cabinet/main-character: character = CharacterRepo::ref (also sets the bonus server to its server). */
    public function selectMain(Request $request): void
    {
        $c = \Sam\Repo\MainCharacter::set(Auth::user(), $request->input('character'));
        $c === null
            ? Session::flash('error', t('mainchar.err'))
            : Session::flash('success', t('mainchar.saved', ['name' => char_name($c), 'server' => (string) ($c['ServerName'] ?: '#' . $c['ServerClusterId'])]));
        redirect($request->input('back') === '/cabinet' ? '/cabinet' : '/cabinet/characters');
    }

    /** @return array{title: string, subtitle: string, icon: string, rarity: string} */
    private function describe(array $result): array
    {
        if ($result['kind'] === 'reward') { // event case: G-Coins, B-Coins, premium days or an item
            $p = $result['prize'];
            $icon = $p['type'] === 'item' ? \Sam\Repo\ShopRepo::iconPath((string) ($result['item']['icon'] ?? '')) : null;
            $currency = \Sam\Domain\BattlePass::rewardCurrency((string) $p['type']);
            return [
                'title' => BattlePassController::rewardLabel($p),
                'subtitle' => $p['type'] === 'item' ? \Sam\Domain\SendQueue::rewardNote((int) Auth::id()) : t($currency !== null ? 'cases.coins_credited' : 'event.premium_added'),
                'icon' => $currency !== null ? currency_icon($currency) : ($icon !== null ? '/assets/' . $icon : ($p['type'] === 'premium' ? asset('img/ui/premium.webp') : 'item')),
                'rarity' => $p['type'] === 'item' ? (string) (($result['item']['rarity'] ?? '') ?: 'common') : 'legendary',
            ];
        }
        if ($result['kind'] === 'coins') {
            $label = currency_short((string) $result['currency']);
            return [
                'title' => number($result['amount']) . ' ' . $label,
                'subtitle' => t('cases.coins_credited'),
                'icon' => currency_icon((string) $result['currency']),
                'rarity' => $result['currency'] === 'goldcoins' ? 'legendary' : 'rare',
            ];
        }
        $item = $result['item'];
        $icon = \Sam\Repo\ShopRepo::iconPath((string) $item['icon']);
        return [
            'title' => Lang::item((string) $item['name_key']),
            'subtitle' => \Sam\Domain\SendQueue::rewardNote((int) Auth::id()),
            'icon' => $icon !== null ? '/assets/' . $icon : 'item',
            'rarity' => (string) ($item['rarity'] ?: 'common'),
        ];
    }

    private function fail(Request $request, string $message): never
    {
        if ($request->wantsJson()) {
            json_response(['ok' => false, 'error' => $message], 422);
            exit;
        }
        Session::flash('error', $message);
        redirect('/bonuses#cases');
    }
}
