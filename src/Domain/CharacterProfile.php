<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Auth\Auth;
use Sam\Core\Db;
use Sam\Game\Iweb;

/**
 * Character page (/character/{server}/{id}): public data from the `characters` table (name, class, level, power,
 * faction); the gold and diamonds only to the owner and staff, asked live from the game (IWEB GetChar, read-only:
 * money = gold, cash = diamonds, bindcash = bound diamonds; checked on Test) and cached for a minute.
 * Equipment is not shown: QueryRoleInfo (item_info) does not answer on the Test server.
 */
final class CharacterProfile
{
    private const WALLET_CACHE_SECONDS = 60;

    public static function find(int $cluster, string $charId): ?array
    {
        if (!preg_match('/^\d{1,20}$/', $charId)) {
            return null;
        }
        $prof = (bool) Db::get()->value(
            "SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'characters' AND COLUMN_NAME = 'Profession'"
        ) ? ', c.Profession' : ', NULL AS Profession';
        return Db::get()->one(
            "SELECT c.CharacterId, c.ServerClusterId, c.ServerName, c.HostPlayerName, c.CharacterName, c.HostPlayerLevel, c.Level,
                    c.HostPlayerFightPower, c.Gender, c.HostPlayerCampFaction, c.HostPlayerFlowers, c.AccountID,
                    u.id AS owner_id$prof
               FROM characters c LEFT JOIN user u ON u.userId = c.AccountID
              WHERE c.ServerClusterId = ? AND c.CharacterId = ? LIMIT 1",
            [(string) $cluster, $charId]
        );
    }

    /** The viewer may see this character's wallet: its owner or staff. */
    public static function canSeeWallet(array $char): bool
    {
        $me = Auth::user();
        if ($me === null) {
            return false;
        }
        return Auth::isStaff() || ((string) $me['userId'] !== '' && (string) $me['userId'] === (string) $char['AccountID']);
    }

    /** @return array{gold: int, diamonds: int, bound: int}|null null = server not reachable */
    public static function wallet(array $char): ?array
    {
        $cluster = (int) $char['ServerClusterId'];
        $id = (string) $char['CharacterId'];
        $file = BASE_PATH . '/storage/cache/wallet/' . sha1($cluster . ':' . $id . ':' . (string) $char['AccountID']) . '.json';
        $c = json_decode((string) @file_get_contents($file), true);
        if (is_array($c) && time() - (int) ($c['at'] ?? 0) < self::WALLET_CACHE_SECONDS && is_array($c['w'] ?? null)) {
            return $c['w'];
        }
        if (Iweb::server($cluster) === null) {
            return null;
        }
        $g = Iweb::character($cluster, $id);
        // Same account only: a character id reused by another account after a reset must not show its money.
        if ($g === null || (string) ($g['accountid'] ?? '') !== (string) $char['AccountID']) {
            return null;
        }
        $w = ['gold' => (int) ($g['money'] ?? 0), 'diamonds' => (int) ($g['cash'] ?? 0), 'bound' => (int) ($g['bindcash'] ?? 0)];
        if (!is_dir(dirname($file))) {
            @mkdir(dirname($file), 0775, true);
        }
        @file_put_contents($file, json_encode(['at' => time(), 'w' => $w]), LOCK_EX);
        return $w;
    }
}
