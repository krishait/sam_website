<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\View;
use Sam\Domain\Vip;
use Sam\Repo\CharacterRepo;
use Sam\Repo\UserRepo;

/**
 * A player's public mini profile (rating, comments, chat, authors): avatar, display name, role, VIP, characters.
 * Never the login, e-mail or balances. ?partial=1 returns only the card for the modal.
 */
final class ProfileController
{
    public function show(Request $request, string $id): void
    {
        $user = ctype_digit($id) ? UserRepo::find((int) $id) : null;
        if ($user === null) {
            throw new HttpException(404);
        }
        $vip = Vip::info(Vip::totalDonated((string) $user['username']))['level'];
        $characters = CharacterRepo::forAccount((string) $user['userId']);
        // Latest game login over all the account's characters (LastLoginTime from the role export / IWEB sync).
        $game = max([0, ...array_map(static fn ($c) => (int) CharacterRepo::lastLogin($c['LastLoginTime'] ?? null), $characters)]);
        $data = [
            'person' => $user,
            'vipLevel' => $vip,
            'characters' => $characters,
            'seenAgo' => UserRepo::secondsSinceSeen((int) $user['id']),
            'gameAgo' => $game > 0 ? max(0, time() - $game) : null,
            'me' => Auth::user(),
            'badges' => \Sam\Domain\Badges::enabled() ? \Sam\Domain\Badges::earned((int) $user['id']) : [],
        ];
        if ($request->query('partial') === '1') {
            echo View::partial('profile_card', $data);
            return;
        }
        render('profile/show', $data + ['title' => (string) ($user['realName'] ?: $user['username'])]);
    }
}
