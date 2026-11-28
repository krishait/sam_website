<?php
declare(strict_types=1);

namespace Sam\Repo;

use Sam\Core\Db;
use Sam\Security\HtmlSanitizer;

/** News = the `posts` table of the old site. Content is cleaned on the way in AND out. */
final class NewsRepo
{
    /** @return list<array<string, mixed>> */
    public static function page(int $page, int $perPage): array
    {
        $rows = Db::get()->all(
            'SELECT id, title, content, created_at, username FROM posts ORDER BY created_at DESC, id DESC LIMIT ? OFFSET ?',
            [$perPage, ($page - 1) * $perPage]
        );
        return array_map([self::class, 'prepare'], $rows);
    }

    public static function count(): int
    {
        return (int) Db::get()->value('SELECT COUNT(*) FROM posts');
    }

    public static function find(int $id): ?array
    {
        $row = Db::get()->one('SELECT id, title, content, created_at, username FROM posts WHERE id = ?', [$id]);
        return $row ? self::prepare($row) : null;
    }

    public static function create(string $title, string $html, string $author): int
    {
        $db = Db::get();
        $db->exec('INSERT INTO posts (title, content, username) VALUES (?, ?, ?)', [$title, HtmlSanitizer::clean($html), $author]);
        return $db->lastId();
    }

    public static function update(int $id, string $title, string $html): void
    {
        Db::get()->exec('UPDATE posts SET title = ?, content = ? WHERE id = ?', [$title, HtmlSanitizer::clean($html), $id]);
    }

    public static function delete(int $id): void
    {
        Db::get()->exec('DELETE FROM posts WHERE id = ?', [$id]);
    }

    public static function prepare(array $row): array
    {
        // Old posts were stored unfiltered, so everything is cleaned again before display.
        $row['html'] = HtmlSanitizer::clean((string) $row['content']);
        // Block tags become spaces, otherwise "Title</h2><p>Text" turns into "TitleText".
        $plain = preg_replace('#<(/?(p|h[1-6]|li|ul|ol|blockquote|tr|td|th|pre)|br)\b[^>]*>#i', ' ', $row['html']) ?? '';
        $text = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($plain), ENT_QUOTES, 'UTF-8')) ?? '');
        $row['excerpt'] = mb_strlen($text) > 220 ? mb_substr($text, 0, 220) . '…' : $text;
        // The first picture of the post (already sanitized: only allowed src), for the cards on the home page.
        $row['image'] = preg_match('#<img\b[^>]*\ssrc="([^"]+)"#i', $row['html'], $m) ? html_entity_decode($m[1], ENT_QUOTES, 'UTF-8') : null;
        return $row;
    }
}
