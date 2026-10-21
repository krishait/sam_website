<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Db;

/**
 * The avatar picker in the settings: stock pictures (public/assets/img/avatars, the old site's set plus class portraits)
 * and photos other players uploaded. A pick reuses the same path; nothing is copied.
 * Players' photos are listed once per file content (sha1), never those of banned accounts; staff can hide one
 * (storage/data/hidden_avatars.json, by hash). A hidden photo stays on the accounts that already use it.
 */
final class AvatarGallery
{
    private const STOCK_DIR = '/public/assets/img/avatars';
    private const NAME = '/^[\w.-]+\.(gif|jpe?g|png|webp)$/i';
    private const DEFAULT_PHOTO = 'uploads/player_m.gif';
    private const PER_PAGE = 40;

    /** @return list<string> file names */
    public static function stock(): array
    {
        static $list = null;
        if ($list === null) {
            $list = array_values(array_filter(
                (array) @scandir(BASE_PATH . self::STOCK_DIR),
                static fn ($f) => is_string($f) && preg_match(self::NAME, $f) === 1
            ));
            // Class portraits first, then the old site's set.
            usort($list, static fn ($a, $b) => [!str_starts_with($a, 'class-'), strtolower($a)] <=> [!str_starts_with($b, 'class-'), strtolower($b)]);
        }
        return $list;
    }

    public static function isStock(string $name): bool
    {
        return preg_match(self::NAME, $name) === 1 && in_array($name, self::stock(), true);
    }

    public static function stockUrl(string $name): string
    {
        return asset('img/avatars/' . $name);
    }

    /**
     * Players' photos, one per file content.
     * @return list<array{hash: string, photo: string, url: string, users: int, owner: int, hidden: bool}>
     */
    public static function players(bool $withHidden = false): array
    {
        $rows = Db::get()->all(
            "SELECT photo, MIN(id) AS owner, COUNT(*) AS users FROM user
              WHERE photo LIKE 'uploads/%' AND photo <> ?
              GROUP BY photo
             HAVING MAX(COALESCE(ban, 0)) = 0
              ORDER BY users DESC, MAX(id) DESC",
            [self::DEFAULT_PHOTO]
        );
        $hidden = self::hiddenSet();
        $hashes = self::hashCache();
        $dirty = false;
        $seen = [];
        $out = [];
        foreach ($rows as $r) {
            $photo = (string) $r['photo'];
            if (preg_match('#^uploads/avatars/([\w.-]+)$#', $photo, $m) && self::isStock($m[1])) {
                continue; // stock pictures have their own tab
            }
            $owner = (int) $r['owner'];
            $url = Account::avatarUrl($photo, $owner);
            $file = str_starts_with((string) $url, '/uploads/') ? BASE_PATH . '/public/' . $photo : Account::legacyAvatarFile($photo);
            if ($url === null || $file === null || !is_file($file)) {
                continue;
            }
            $key = $file . '|' . filesize($file) . '|' . filemtime($file);
            if (!isset($hashes[$key])) {
                $hashes[$key] = (string) sha1_file($file);
                $dirty = true;
            }
            $hash = $hashes[$key];
            if (isset($seen[$hash])) {
                $out[$seen[$hash]]['users'] += (int) $r['users'];
                continue;
            }
            $isHidden = isset($hidden[$hash]);
            if ($isHidden && !$withHidden) {
                continue;
            }
            $seen[$hash] = count($out);
            $out[] = ['hash' => $hash, 'photo' => $photo, 'url' => $url, 'users' => (int) $r['users'], 'owner' => $owner, 'hidden' => $isHidden];
        }
        if ($dirty) {
            self::saveJson(BASE_PATH . '/storage/cache/avatar_hashes.json', $hashes);
        }
        return $out;
    }

    /**
     * What the avatar dialog shows: tab "stock", "players" (paginated) or "upload".
     * @return array{avTab: string, avPage: int, avPages: int, stockAvatars: list<string>, playerAvatars: list<array>, currentPhoto: string}
     */
    public static function pickerData(string $tab, int $page, string $currentPhoto): array
    {
        $tab = in_array($tab, ['stock', 'players', 'upload'], true) ? $tab : 'stock';
        $players = $tab === 'players' ? self::players() : [];
        $pages = max(1, (int) ceil(count($players) / self::PER_PAGE));
        $page = min($pages, max(1, $page));
        return [
            'avTab' => $tab,
            'avPage' => $page,
            'avPages' => $pages,
            'stockAvatars' => $tab === 'stock' ? self::stock() : [],
            'playerAvatars' => array_slice($players, ($page - 1) * self::PER_PAGE, self::PER_PAGE),
            'currentPhoto' => $currentPhoto,
        ];
    }

    /** Photo path for a picker choice ("stock:<file>" or "h:<sha1>"), or null if it is not offered. */
    public static function resolveChoice(string $choice): ?string
    {
        if (str_starts_with($choice, 'stock:')) {
            $name = substr($choice, 6);
            return self::isStock($name) ? 'uploads/avatars/' . $name : null;
        }
        if (preg_match('/^h:([a-f0-9]{40})$/', $choice, $m)) {
            foreach (self::players() as $p) {
                if ($p['hash'] === $m[1]) {
                    return $p['photo'];
                }
            }
        }
        return null;
    }

    public static function setHidden(string $hash, bool $hide): void
    {
        if (!preg_match('/^[a-f0-9]{40}$/', $hash)) {
            return;
        }
        $set = self::hiddenSet();
        if ($hide) {
            $set[$hash] = date('c');
        } else {
            unset($set[$hash]);
        }
        self::saveJson(self::hiddenFile(), $set);
    }

    /** @return array<string, string> hash => when hidden */
    private static function hiddenSet(): array
    {
        $data = @json_decode((string) @file_get_contents(self::hiddenFile()), true);
        return is_array($data) ? $data : [];
    }

    private static function hiddenFile(): string
    {
        return BASE_PATH . '/storage/data/hidden_avatars.json';
    }

    /** @return array<string, string> "file|size|mtime" => sha1 */
    private static function hashCache(): array
    {
        $data = @json_decode((string) @file_get_contents(BASE_PATH . '/storage/cache/avatar_hashes.json'), true);
        return is_array($data) ? $data : [];
    }

    private static function saveJson(string $file, array $data): void
    {
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        @file_put_contents($file, json_encode($data, JSON_UNESCAPED_SLASHES), LOCK_EX);
    }
}
