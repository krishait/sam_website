<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Db;
use Sam\Domain\LegacyMedia;

/** Gallery = the old site's `gallery` table (images in uploads/, YouTube ids, a few old mp4 files). */
final class GalleryRepo
{
    public const TABS = ['screenshots', 'arts', 'creativity', 'Halloween2024', 'videos'];
    public const UPLOAD_DIR = '/public/uploads/gallery';

    /** A page of a catalog ('' = all shown catalogs), newest first. @return list<array<string, mixed>> */
    public static function list(string $tab, int $limit = 200, int $offset = 0): array
    {
        [$where, $params] = self::where($tab);
        $rows = Db::get()->all('SELECT * FROM gallery' . $where . ' ORDER BY created_at DESC, id DESC LIMIT ' . max(1, $limit) . ' OFFSET ' . max(0, $offset), $params);
        return array_map([self::class, 'prepare'], $rows);
    }

    public static function count(string $tab): int
    {
        [$where, $params] = self::where($tab);
        return (int) Db::get()->value('SELECT COUNT(*) FROM gallery' . $where, $params);
    }

    /** @return array{0: string, 1: list<string>} */
    private static function where(string $tab): array
    {
        if (in_array($tab, self::TABS, true)) {
            return [' WHERE tab = ?', [$tab]];
        }
        $shown = GalleryCatalogs::visible();
        return $shown === [] ? [' WHERE 0', []] : [' WHERE tab IN (' . implode(',', array_fill(0, count($shown), '?')) . ')', $shown];
    }

    /** @return array<string, int> shown tab => items, in the admin's order */
    public static function tabCounts(): array
    {
        $out = array_fill_keys(GalleryCatalogs::visible(), 0);
        foreach (Db::get()->all('SELECT tab, COUNT(*) n FROM gallery GROUP BY tab') as $r) {
            if (isset($out[(string) $r['tab']])) {
                $out[(string) $r['tab']] = (int) $r['n'];
            }
        }
        return $out;
    }

    public static function find(int $id): ?array
    {
        $row = Db::get()->one('SELECT * FROM gallery WHERE id = ?', [$id]);
        return $row ? self::prepare($row) : null;
    }

    public static function exists(int $id): bool
    {
        return Db::get()->value('SELECT 1 FROM gallery WHERE id = ?', [$id]) !== null;
    }

    public static function create(string $title, string $description, string $type, string $path, string $tab, string $author): int
    {
        $db = Db::get();
        $db->exec(
            'INSERT INTO gallery (title, description, media_type, media_path, tab, username) VALUES (?, ?, ?, ?, ?, ?)',
            [$title, $description, $type, $path, $tab, $author]
        );
        return $db->lastId();
    }

    public static function update(int $id, string $title, string $description, string $tab): void
    {
        Db::get()->exec('UPDATE gallery SET title = ?, description = ?, tab = ? WHERE id = ?', [$title, $description, $tab, $id]);
    }

    public static function delete(int $id): void
    {
        $row = Db::get()->one('SELECT media_path FROM gallery WHERE id = ?', [$id]);
        Db::get()->exec('DELETE FROM gallery WHERE id = ?', [$id]);
        // Only files this site uploaded are removed; the old site's files stay where they are.
        if ($row && preg_match('#^uploads/gallery/(g3_\d+_[a-f0-9]{16}\.(webp|png))$#', (string) $row['media_path'], $m)) {
            @unlink(BASE_PATH . self::UPLOAD_DIR . '/' . $m[1]);
        }
    }

    /** YouTube video id from an id or a youtube.com / youtu.be link, or null. */
    public static function youtubeId(string $input): ?string
    {
        $input = trim($input);
        if (preg_match('/^[\w-]{11}$/', $input)) {
            return $input;
        }
        if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:.*&)?v=|shorts/|embed/)|youtu\.be/)([\w-]{11})~i', $input, $m)) {
            return $m[1];
        }
        return null;
    }

    private static function prepare(array $row): array
    {
        $path = (string) $row['media_path'];
        $type = (string) $row['media_type'];
        $row['src'] = null;
        $row['thumb'] = null;
        $row['youtube'] = null;
        if ($type === 'youtube' && ($yt = self::youtubeId($path)) !== null) {
            $row['youtube'] = $yt;
            $row['thumb'] = 'https://i.ytimg.com/vi/' . $yt . '/hqdefault.jpg';
        } elseif ($path !== '') {
            $local = BASE_PATH . '/public/' . ltrim($path, '/');
            $row['src'] = preg_match('#^uploads/gallery/g3_#', $path) && is_file($local) ? '/' . ltrim($path, '/') : LegacyMedia::url($path);
            // Grid previews: a cached 480 px WebP made by /legacy-file (GD), for old and new uploads alike.
            $row['thumb'] = $type === 'image' ? LegacyMedia::url($path) . '&w=480' : null;
        }
        return $row;
    }
}
