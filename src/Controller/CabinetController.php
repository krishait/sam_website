<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Request;
use Sam\Domain\Vip;
use Sam\Repo\BalanceRepo;
use Sam\Repo\CaseRepo;
use Sam\Repo\CharacterRepo;
use Sam\Repo\UserRepo;

final class CabinetController
{
    public function index(Request $request): void
    {
        $user = Auth::user();
        $id = (int) $user['id'];

        $donated = Vip::totalDonated((string) $user['username']);
        $vip = Vip::info($donated) + ['total' => $donated];
        $cases = CaseRepo::summary($id);

        $characters = CharacterRepo::forAccount((string) $user['userId']);
        try {
            $promos = \Sam\Domain\Promo::availableFor($user, $characters);
        } catch (\Throwable $e) {
            \Sam\Core\ErrorHandler::log($e); // promo DB down: the cabinet still opens
            $promos = [];
        }
        render('cabinet/index', [
            'title' => t('cabinet.title'),
            'user' => $user,
            'balances' => BalanceRepo::forUser($id),
            'bonusCoin' => BalanceRepo::coinColumnForServer((int) $user['bonus_svr']),
            'characters' => $characters,
            'promos' => $promos,
            'cases' => $cases,
            'vipCooldown' => CaseRepo::vipCooldownLeft($cases['vip_last_opened']),
            'vip' => $vip,
            'logins' => UserRepo::recentLogins($id, 5),
        ]);
    }
}
