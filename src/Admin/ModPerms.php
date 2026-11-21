<?php
declare(strict_types=1);

namespace Sam\Admin;

use RuntimeException;
use Sam\Auth\Auth;
use Sam\Repo\UserRepo;

/**
 * What moderators may manage in the admin panel (Admin → Права модераторів, admins only).
 *
 * Each section is a route guard 'perm:<section>' (routes.php, Router::guard): admins always pass, a moderator passes
 * when the section is on. Sections not listed here (balances, mass credit, payments, item sends, inventory,
 * re-sends, deliveries, bans, roles, moderator rewards, elections, site settings, promo codes ...) stay 'admin'.
 * Stored in storage/data/mod_perms.json (no SQL); a section missing from the file uses its default.
 *
 * A moderator never gives a reward to himself through these sections: denySelf() is called where an admin action
 * credits a chosen account (contest prizes, art contest prizes, mentorship reviews, mentorship ban / unban).
 */
final class ModPerms
{
    /** section => [label key, on by default, admin pages it opens (menu)] */
    public const SECTIONS = [
        'events' => ['event.admin_title', true, '/admin/events'],
        'quests' => ['quest.admin_title', true, '/admin/quests'],
        'guild' => ['gbonus.admin_title', true, '/admin/guild-rewards'],
        'rating' => ['rrew.admin_title', true, '/admin/rating-rewards'],
        'vip' => ['vip.admin_title', true, '/admin/vip'],
        'battlepass' => ['bp.admin_title', true, '/admin/battlepass'],
        'contests' => ['contest.admin_title', true, '/admin/contests'],
        'art' => ['art.admin_title', true, '/admin/art-contests'],
        'predictions' => ['pred.admin_title', true, '/admin/predictions'],
        'badges' => ['badge.admin_title', true, '/admin/badges'],
        'mentor' => ['mentor.admin_title', true, '/admin/mentor'],
        'referrals' => ['ref.admin_title', true, '/admin/referrals'],
        'social' => ['sbonus.admin_title', true, '/admin/social'], // reviewing posts; the settings stay admin-only
        // Admin → Огляд blocks: cases for everybody, mass coin credit, the most active accounts and suspicious activity
        'mass_cases' => ['admin.mass_title', true, '/admin#mass-cases'],
        'mass_credit' => ['admin.mc_title', true, '/admin#mass-credit'],
        'watch' => ['modperm.watch', true, '/admin#watch'],
    ];

    private static ?array $perms = null;

    /** @return array<string, bool> */
    public static function all(): array
    {
        if (self::$perms === null) {
            $s = json_decode((string) @file_get_contents(self::file()), true);
            self::$perms = [];
            foreach (self::SECTIONS as $key => [, $default]) {
                self::$perms[$key] = is_array($s) && array_key_exists($key, $s) ? (bool) $s[$key] : $default;
            }
        }
        return self::$perms;
    }

    /** May the signed-in account open this section? Admins: always; moderators: when it is on. */
    public static function allowed(string $section): bool
    {
        if (!isset(self::SECTIONS[$section])) {
            throw new \LogicException("Unknown moderator section: $section");
        }
        $type = (int) (Auth::user()['usertype'] ?? 0);
        return $type === UserRepo::ROLE_ADMIN || ($type === UserRepo::ROLE_MODERATOR && self::all()[$section]);
    }

    public static function isModerator(): bool
    {
        return (int) (Auth::user()['usertype'] ?? 0) === UserRepo::ROLE_MODERATOR;
    }

    /** Admin menu links the signed-in moderator may open: [href, label]. */
    public static function links(): array
    {
        $out = [];
        foreach (self::SECTIONS as $key => [$label, , $href]) {
            if (self::allowed($key)) {
                $out[] = [$href, t($label), true];
            }
        }
        return $out;
    }

    /**
     * Stops a moderator from crediting his own account (or, for a pair like a mentorship, an account of the pair he
     * belongs to). Admins are not limited. Throws before anything is written.
     * @param list<int> $userIds accounts the action would reward
     */
    public static function denySelf(array $userIds): void
    {
        if (!self::isModerator()) {
            return;
        }
        if (in_array((int) Auth::id(), array_map('intval', $userIds), true)) {
            throw new ModPermException(t('modperm.self'));
        }
    }

    /** Admin form: section => '1' for the ones on. */
    public static function save(array $in): array
    {
        $out = [];
        foreach (array_keys(self::SECTIONS) as $key) {
            $out[$key] = !empty($in[$key]);
        }
        $dir = dirname(self::file());
        if (!is_dir($dir) && !@mkdir($dir, 0775, true)) {
            throw new RuntimeException('Cannot create ' . $dir);
        }
        if (@file_put_contents(self::file(), json_encode($out, JSON_PRETTY_PRINT), LOCK_EX) === false) {
            throw new RuntimeException('Cannot write ' . self::file());
        }
        self::$perms = null;
        return $out;
    }

    private static function file(): string
    {
        return BASE_PATH . '/storage/data/mod_perms.json';
    }
}
