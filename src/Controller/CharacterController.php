<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Domain\CharacterProfile;

/** Character page: public stats; gold and diamonds for the owner and staff only (see CharacterProfile). */
final class CharacterController
{
    public function show(Request $request, string $server, string $id): void
    {
        $c = ctype_digit($server) ? CharacterProfile::find((int) $server, $id) : null;
        if ($c === null) {
            throw new HttpException(404);
        }
        render('character/show', ['title' => (string) ($c['HostPlayerName'] ?: $c['CharacterName'] ?: $id), 'c' => $c, 'wallet' => CharacterProfile::canSeeWallet($c)]);
    }

    /** GET (JSON), loaded by the page after it opens, so a slow game server never holds it up. */
    public function wallet(Request $request, string $server, string $id): void
    {
        $c = ctype_digit($server) ? CharacterProfile::find((int) $server, $id) : null;
        if ($c === null || !CharacterProfile::canSeeWallet($c)) {
            json_response(['ok' => false], 404);
            return;
        }
        $w = CharacterProfile::wallet($c);
        json_response(['ok' => $w !== null, 'wallet' => $w]);
    }
}
