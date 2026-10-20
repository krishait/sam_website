<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Admin\Audit;
use Sam\Core\Db;
use Sam\Security\RateLimiter;

/**
 * Comments, comment likes/dislikes and post likes of guides and the gallery,
 * on the old site's tables comments / comment_reactions / post_reactions (post_type 'guid' or 'gallery').
 */
final class Comments
{
    public const TYPES = ['guid', 'gallery'];
    public const MAX_TEXT = 1500;

    /** Comments of a post with like/dislike counts and the viewer's own reaction; replies after their parent. @return list<array<string, mixed>> */
    public static function forPost(string $type, int $postId, ?array $viewer): array
    {
        $rows = Db::get()->all(
            "SELECT c.id, c.parent_id, c.user_id, c.comment, c.created_at, u.username, u.realName, u.photo, u.usertype,
                    SUM(r.reaction_type = 'like') AS likes, SUM(r.reaction_type = 'dislike') AS dislikes,
                    MAX(CASE WHEN r.user_id = ? THEN r.reaction_type END) AS mine
               FROM comments c
               LEFT JOIN user u ON u.id = c.user_id
               LEFT JOIN comment_reactions r ON r.comment_id = c.id
              WHERE c.post_type = ? AND c.post_id = ?
              GROUP BY c.id, c.parent_id, c.user_id, c.comment, c.created_at, u.username, u.realName, u.photo, u.usertype
              ORDER BY c.id",
            [(int) ($viewer['id'] ?? 0), $type, $postId]
        );
        $byParent = [];
        foreach ($rows as $r) {
            $byParent[(int) ($r['parent_id'] ?? 0)][] = $r;
        }
        $out = [];
        $walk = static function (int $parent, int $depth) use (&$walk, &$out, $byParent): void {
            foreach ($byParent[$parent] ?? [] as $r) {
                $r['depth'] = min($depth, 3);
                $out[] = $r;
                $walk((int) $r['id'], $depth + 1);
            }
        };
        $walk(0, 0);
        return $out;
    }

    /** @return array<int, int> postId => number of comments */
    public static function counts(string $type, array $postIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $postIds)));
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $out = [];
        foreach (Db::get()->all("SELECT post_id, COUNT(*) n FROM comments WHERE post_type = ? AND post_id IN ($in) GROUP BY post_id", [$type, ...$ids]) as $r) {
            $out[(int) $r['post_id']] = (int) $r['n'];
        }
        return $out;
    }

    /** @return array<int, int> postId => likes */
    public static function likes(string $type, array $postIds): array
    {
        $ids = array_values(array_filter(array_map('intval', $postIds)));
        if ($ids === []) {
            return [];
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        $out = [];
        foreach (Db::get()->all("SELECT post_id, COUNT(*) n FROM post_reactions WHERE post_type = ? AND post_id IN ($in) GROUP BY post_id", [$type, ...$ids]) as $r) {
            $out[(int) $r['post_id']] = (int) $r['n'];
        }
        return $out;
    }

    public static function likedBy(string $type, int $postId, ?array $viewer): bool
    {
        return $viewer !== null && Db::get()->value('SELECT 1 FROM post_reactions WHERE post_type = ? AND post_id = ? AND user_id = ?', [$type, $postId, (int) $viewer['id']]) !== null;
    }

    public static function add(array $user, string $type, int $postId, string $text, int $parentId): int
    {
        self::requireType($type);
        if ((int) ($user['verified'] ?? 0) !== 1) {
            throw new ChatException('need_verified_comment');
        }
        if (Chat::chatBanned($user)) {
            throw new ChatException('cannot_write');
        }
        $text = trim(preg_replace('/[^\P{C}\n]/u', '', str_replace("\r\n", "\n", $text)) ?? '');
        if ($text === '') {
            throw new ChatException('empty');
        }
        if (mb_strlen($text) > self::MAX_TEXT) {
            throw new ChatException('comment_too_long');
        }
        if ($parentId > 0 && Db::get()->value('SELECT 1 FROM comments WHERE id = ? AND post_type = ? AND post_id = ?', [$parentId, $type, $postId]) === null) {
            throw new ChatException('not_found');
        }
        $limiter = new RateLimiter(5, 1);
        $key = 'cmt:' . (int) $user['id'];
        if ($limiter->tooMany($key)) {
            throw new ChatException('too_fast');
        }
        $limiter->hit($key);
        $db = Db::get();
        $db->exec('INSERT INTO comments (post_id, post_type, user_id, parent_id, comment) VALUES (?, ?, ?, ?, ?)', [$postId, $type, (int) $user['id'], $parentId ?: null, $text]);
        return $db->lastId();
    }

    /** Own comment or staff; replies go with it. */
    public static function delete(array $user, int $commentId): void
    {
        $c = Db::get()->one('SELECT id, user_id, comment FROM comments WHERE id = ?', [$commentId]);
        if ($c === null) {
            throw new ChatException('not_found');
        }
        $own = (int) $c['user_id'] === (int) $user['id'];
        if (!$own && !Chat::isStaff($user)) {
            throw new ChatException('forbidden');
        }
        Db::get()->transaction(static function (Db $db) use ($commentId): void {
            $ids = [$commentId];
            for ($i = 0; $i < count($ids) && $i < 500; $i++) {
                foreach ($db->all('SELECT id FROM comments WHERE parent_id = ?', [$ids[$i]]) as $r) {
                    $ids[] = (int) $r['id'];
                }
            }
            $in = implode(',', array_fill(0, count($ids), '?'));
            $db->exec("DELETE FROM comment_reactions WHERE comment_id IN ($in)", $ids);
            $db->exec("DELETE FROM comments WHERE id IN ($in)", $ids);
        });
        if (!$own) {
            Audit::log('comment_delete', Db::get()->one('SELECT id, username FROM user WHERE id = ?', [(int) $c['user_id']]), ['comment' => $commentId, 'text' => mb_substr((string) $c['comment'], 0, 200)]);
        }
    }

    /** like / dislike; the same again removes it. */
    public static function react(array $user, int $commentId, string $reaction): void
    {
        if (!in_array($reaction, ['like', 'dislike'], true) || Db::get()->value('SELECT 1 FROM comments WHERE id = ?', [$commentId]) === null) {
            throw new ChatException('not_found');
        }
        $db = Db::get();
        $current = $db->value('SELECT reaction_type FROM comment_reactions WHERE comment_id = ? AND user_id = ?', [$commentId, (int) $user['id']]);
        if ($current === $reaction) {
            $db->exec('DELETE FROM comment_reactions WHERE comment_id = ? AND user_id = ?', [$commentId, (int) $user['id']]);
        } else {
            $db->exec(
                'INSERT INTO comment_reactions (comment_id, user_id, reaction_type) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE reaction_type = VALUES(reaction_type)',
                [$commentId, (int) $user['id'], $reaction]
            );
        }
    }

    /** Like a post; again removes the like. */
    public static function toggleLike(array $user, string $type, int $postId): bool
    {
        self::requireType($type);
        $db = Db::get();
        if ($db->value('SELECT 1 FROM post_reactions WHERE post_type = ? AND post_id = ? AND user_id = ?', [$type, $postId, (int) $user['id']]) !== null) {
            $db->exec('DELETE FROM post_reactions WHERE post_type = ? AND post_id = ? AND user_id = ?', [$type, $postId, (int) $user['id']]);
            return false;
        }
        $db->exec('INSERT IGNORE INTO post_reactions (post_id, post_type, user_id) VALUES (?, ?, ?)', [$postId, $type, (int) $user['id']]);
        return true;
    }

    /** Removes everything attached to a deleted post. */
    public static function purgePost(string $type, int $postId): void
    {
        $db = Db::get();
        $db->exec('DELETE r FROM comment_reactions r JOIN comments c ON c.id = r.comment_id WHERE c.post_type = ? AND c.post_id = ?', [$type, $postId]);
        $db->exec('DELETE FROM comments WHERE post_type = ? AND post_id = ?', [$type, $postId]);
        $db->exec('DELETE FROM post_reactions WHERE post_type = ? AND post_id = ?', [$type, $postId]);
    }

    private static function requireType(string $type): void
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new ChatException('not_found');
        }
    }
}
