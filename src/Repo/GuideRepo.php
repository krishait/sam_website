<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Db;
use Sam\Domain\LegacyMedia;
use Sam\Security\HtmlSanitizer;

/** Guides = the old site's `guids` table. HTML is cleaned on the way in and again before display. */
final class GuideRepo
{
    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        $rows = Db::get()->all('SELECT id, title, content, created_at, username FROM guids ORDER BY created_at DESC, id DESC LIMIT 500');
        return array_map([self::class, 'prepare'], $rows);
    }

    public static function find(int $id): ?array
    {
        $row = Db::get()->one('SELECT id, title, content, created_at, username FROM guids WHERE id = ?', [$id]);
        return $row ? self::prepare($row) : null;
    }

    public static function exists(int $id): bool
    {
        return Db::get()->value('SELECT 1 FROM guids WHERE id = ?', [$id]) !== null;
    }

    public static function create(string $title, string $html, string $author): int
    {
        $db = Db::get();
        $db->exec('INSERT INTO guids (title, content, username) VALUES (?, ?, ?)', [$title, HtmlSanitizer::clean($html), $author]);
        return $db->lastId();
    }

    public static function update(int $id, string $title, string $html): void
    {
        Db::get()->exec('UPDATE guids SET title = ?, content = ? WHERE id = ?', [$title, HtmlSanitizer::clean($html), $id]);
    }

    public static function delete(int $id): void
    {
        Db::get()->exec('DELETE FROM guids WHERE id = ?', [$id]);
    }

    private static function prepare(array $row): array
    {
        $row['html'] = LegacyMedia::rewriteHtml(HtmlSanitizer::clean((string) $row['content']));
        $plain = preg_replace('#<(/?(p|h[1-6]|li|ul|ol|blockquote|tr|td|th|pre|div)|br)\b[^>]*>#i', ' ', $row['html']) ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($plain), ENT_QUOTES, 'UTF-8')) ?? '');
        $row['excerpt'] = mb_strlen($text) > 200 ? mb_substr($text, 0, 200) . '…' : $text;
        preg_match('#<img[^>]+src="([^"]+)"#i', $row['html'], $img);
        $cover = isset($img[1]) ? html_entity_decode($img[1], ENT_QUOTES) : null;
        $row['cover'] = $cover !== null && str_starts_with($cover, '/legacy-file?') ? $cover . '&w=480' : $cover;
        return $row;
    }
}
