<?php
declare(strict_types=1);

namespace Sam\Domain;

use Sam\Core\Config;
use Sam\Security\HtmlSanitizer;

/**
 * News and guides in the page language: the same Google Translate as the chat (config chat.translate_key), done once per
 * text and language and kept in storage/cache/translate/content/<kind>_<id>_<lang>.json together with a hash of the
 * original, so an edited text is translated again and an unchanged one never is. A text already in that language (Google
 * detects the source) is shown as it is. Content is HTML: Google keeps the tags, the result goes through HtmlSanitizer.
 * Admin saves translate into every site language at once; readers then never wait. Old texts get translated the first
 * time someone opens them in another language (or in the background from the lists, see app.js).
 */
final class ContentTranslate
{
    public const KINDS = ['news', 'guide'];
    private const LANGS = ['uk', 'en', 'ru'];
    private const CHUNK = 4000; // characters of HTML per piece sent to Google

    public static function enabled(): bool
    {
        return Chat::canTranslate() || self::devUrl() !== null;
    }

    /** Local development only (app.debug): a stand-in translator at SAM_DEV_TRANSLATE_URL instead of Google. */
    private static function devUrl(): ?string
    {
        $u = (string) getenv('SAM_DEV_TRANSLATE_URL');
        return Config::get('app.debug') && $u !== '' ? $u : null;
    }

    /**
     * The row (id, title, content) in $lang: from the cache, or (when $fetch) translated now. Adds 'tr' = 'auto' when the
     * text shown is a translation. Any failure leaves the original.
     */
    public static function apply(string $kind, array $row, string $lang, bool $fetch): array
    {
        if (!self::enabled() || !in_array($kind, self::KINDS, true) || !in_array($lang, self::LANGS, true)) {
            return $row;
        }
        $t = self::cached($kind, $row, $lang);
        if ($t === null && $fetch) {
            try {
                $t = self::fetch($kind, $row, $lang);
            } catch (\Throwable $e) {
                \Sam\Core\ErrorHandler::log($e);
                return $row;
            }
        }
        if ($t === null || $t['same']) {
            return $row;
        }
        return ['title' => $t['title'], 'content' => $t['content'], 'tr' => 'auto'] + $row;
    }

    /**
     * A list (news / guides): the rows translated from the cache only (a list must not wait), prepared again for display.
     * @return array{0: list<array>, 1: list<int>} the rows and the ids still without a translation (app.js asks for them)
     */
    public static function forList(string $kind, array $rows, string $lang): array
    {
        if (!self::enabled()) {
            return [$rows, []];
        }
        $missing = [];
        foreach ($rows as &$row) {
            if (self::missing($kind, $row, $lang)) {
                $missing[] = (int) $row['id'];
            } else {
                $row = self::prepare($kind, self::apply($kind, $row, $lang, false));
            }
        }
        unset($row);
        return [$rows, $missing];
    }

    /** The display fields (html, excerpt, cover) of a row, as the repository makes them. */
    public static function prepare(string $kind, array $row): array
    {
        return $kind === 'guide' ? \Sam\Repo\GuideRepo::prepare($row) : \Sam\Repo\NewsRepo::prepare($row);
    }

    /** Is there no translation into $lang yet (a list asks the browser to fetch these)? */
    public static function missing(string $kind, array $row, string $lang): bool
    {
        return self::enabled() && in_array($lang, self::LANGS, true) && self::cached($kind, $row, $lang) === null;
    }

    /** After an admin save: translate into every site language now (failures are logged, the save stands). */
    public static function warm(string $kind, array $row): void
    {
        if (!self::enabled()) {
            return;
        }
        foreach (self::LANGS as $lang) {
            if (self::cached($kind, $row, $lang) === null) {
                try {
                    self::fetch($kind, $row, $lang);
                } catch (\Throwable $e) {
                    \Sam\Core\ErrorHandler::log($e);
                }
            }
        }
    }

    public static function forget(string $kind, int $id): void
    {
        foreach (self::LANGS as $lang) {
            @unlink(self::file($kind, $id, $lang));
        }
    }

    /** @return array{title: string, content: string, same: bool}|null */
    private static function cached(string $kind, array $row, string $lang): ?array
    {
        $d = json_decode((string) @file_get_contents(self::file($kind, (int) $row['id'], $lang)), true);
        return is_array($d) && ($d['hash'] ?? '') === self::hash($row)
            ? ['title' => (string) ($d['title'] ?? ''), 'content' => (string) ($d['content'] ?? ''), 'same' => !empty($d['same'])] : null;
    }

    /** @return array{title: string, content: string, same: bool} */
    private static function fetch(string $kind, array $row, string $lang): array
    {
        $title = trim((string) $row['title']);
        $content = HtmlSanitizer::clean((string) $row['content']);
        $chunks = self::chunks($content);
        [$titles, $src] = $title !== '' ? self::google([$title], $lang, 'text') : [[''], null];
        $same = $src !== null && strtolower(substr($src, 0, 2)) === $lang;
        $out = $content;
        if (!$same && $chunks !== []) {
            $parts = [];
            foreach (array_chunk($chunks, 50) as $batch) { // Google takes up to 128 pieces per request
                [$texts, $csrc] = self::google($batch, $lang, 'html');
                $src ??= $csrc;
                $parts = [...$parts, ...$texts];
            }
            $same = $src !== null && strtolower(substr($src, 0, 2)) === $lang;
            $out = HtmlSanitizer::clean(implode('', $parts));
        }
        $t = ['title' => $same ? $title : trim(strip_tags($titles[0] ?? $title)), 'content' => $same ? $content : $out, 'same' => $same];
        $dir = dirname(self::file($kind, 0, $lang));
        if (is_dir($dir) || @mkdir($dir, 0775, true)) {
            @file_put_contents(self::file($kind, (int) $row['id'], $lang), json_encode($t + ['hash' => self::hash($row), 'src' => $src], JSON_UNESCAPED_UNICODE), LOCK_EX);
        }
        return $t;
    }

    /** HTML cut into pieces of up to CHUNK characters after closing block tags (so no tag is split). @return list<string> */
    private static function chunks(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }
        $pieces = preg_split('#(?<=</p>|</h1>|</h2>|</h3>|</h4>|</ul>|</ol>|</blockquote>|</table>|</div>|<br>|<br/>|<br />)#i', $html) ?: [$html];
        $out = [];
        $cur = '';
        foreach ($pieces as $p) {
            if ($cur !== '' && mb_strlen($cur) + mb_strlen($p) > self::CHUNK) {
                $out[] = $cur;
                $cur = '';
            }
            $cur .= $p;
        }
        if ($cur !== '') {
            $out[] = $cur;
        }
        return $out;
    }

    /** @return array{0: list<string>, 1: ?string} translations and the detected source language */
    private static function google(array $q, string $target, string $format): array
    {
        $ch = curl_init(self::devUrl() ?? 'https://translation.googleapis.com/language/translate/v2?key=' . rawurlencode((string) Config::get('chat.translate_key')));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['q' => array_values($q), 'target' => $target, 'format' => $format]),
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $data = is_string($body) ? json_decode($body, true) : null;
        $rows = $data['data']['translations'] ?? null;
        if ($status !== 200 || !is_array($rows) || count($rows) !== count($q)) {
            throw new \RuntimeException('Google Translate: HTTP ' . $status);
        }
        $texts = array_map(static fn ($r) => $format === 'text'
            ? html_entity_decode((string) ($r['translatedText'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8') : (string) ($r['translatedText'] ?? ''), $rows);
        return [$texts, isset($rows[0]['detectedSourceLanguage']) ? (string) $rows[0]['detectedSourceLanguage'] : null];
    }

    private static function hash(array $row): string
    {
        return sha1((string) $row['title'] . "\0" . (string) $row['content']);
    }

    private static function file(string $kind, int $id, string $lang): string
    {
        return BASE_PATH . '/storage/cache/translate/content/' . $kind . '_' . $id . '_' . $lang . '.json';
    }
}
