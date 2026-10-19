<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\PaymentException;
use Sam\Domain\Promo;
use Sam\Game\Iweb;
use Sam\Repo\CharacterRepo;

/** Players redeem promo codes on the site; the reward arrives by in-game mail. */
final class PromoController
{
    public function show(Request $request): void
    {
        $user = Auth::user();
        render('promo/index', [
            'title' => t('promo.title'),
            'characters' => array_values(array_filter(
                CharacterRepo::forAccount((string) $user['userId']),
                static fn ($c) => Iweb::server((int) $c['ServerClusterId']) !== null
            )),
        ]);
    }

    public function redeem(Request $request): void
    {
        try {
            $r = Promo::redeem(Auth::user(), $request->input('code'), $request->input('character'), $request);
            Session::flash('success', t('promo.ok', ['title' => $r['title'], 'name' => $r['character']]));
        } catch (PaymentException $e) {
            Session::withOld(['code' => $request->input('code')]);
            Session::flash('error', t('promo.err_' . $e->getMessage()));
        }
        redirect('/promo');
    }
}
