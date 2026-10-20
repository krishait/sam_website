<?php
declare(strict_types=1);

namespace Sam\Security;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Whitelist HTML cleaner for news posts (CKEditor output from the old site).
 * Everything not explicitly allowed is removed: scripts, event handlers, styles,
 * iframes, javascript: links. Unknown tags are unwrapped (their text is kept).
 */
final class HtmlSanitizer
{
    private const TAGS = [
        'p' => [], 'br' => [], 'b' => [], 'strong' => [], 'i' => [], 'em' => [], 'u' => [], 's' => [],
        'h2' => [], 'h3' => [], 'h4' => [], 'blockquote' => [], 'ul' => [], 'ol' => [], 'li' => [],
        'hr' => [], 'code' => [], 'pre' => [], 'span' => [], 'div' => [], 'h5' => [], 'h6' => [], 'sup' => [], 'sub' => [], 'small' => [],
        'a' => ['href'], 'img' => ['src', 'alt', 'width', 'height'],
        'table' => [], 'thead' => [], 'tbody' => [], 'tr' => [], 'th' => [], 'td' => [],
    ];
    /** Tags whose content is dropped together with the tag. */
    private const DROP = ['script', 'style', 'iframe', 'object', 'embed', 'form', 'input', 'button', 'textarea', 'select', 'svg', 'math', 'template', 'noscript'];

    public static function clean(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }
        $doc = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('__root');
        if ($root === null) {
            return htmlspecialchars(strip_tags($html), ENT_QUOTES, 'UTF-8');
        }
        self::walk($root);

        $out = '';
        foreach (iterator_to_array($root->childNodes) as $child) {
            $out .= $doc->saveHTML($child);
        }
        return $out;
    }

    private static function walk(DOMNode $node): void
    {
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if (in_array($tag, self::DROP, true)) {
                $node->removeChild($child);
                continue;
            }
            self::walk($child);
            if (!array_key_exists($tag, self::TAGS)) {
                while ($child->firstChild) {
                    $node->insertBefore($child->firstChild, $child);
                }
                $node->removeChild($child);
                continue;
            }
            foreach (iterator_to_array($child->attributes) as $attr) {
                $name = strtolower($attr->name);
                if (!in_array($name, self::TAGS[$tag], true) || !self::safeValue($name, $attr->value)) {
                    $child->removeAttribute($attr->name);
                }
            }
            if ($tag === 'a') {
                $child->setAttribute('rel', 'nofollow noopener');
                $child->setAttribute('target', '_blank');
            }
            if ($tag === 'img' && !$child->hasAttribute('src')) {
                $node->removeChild($child);
            }
        }
    }

    private static function safeValue(string $attr, string $value): bool
    {
        if ($attr === 'href' || $attr === 'src') {
            $v = strtolower(trim(preg_replace('/[\x00-\x20]+/', '', $value) ?? ''));
            // http(s) or site-relative links only; no javascript:, data:, vbscript:, //evil
            return str_starts_with($v, 'https://') || str_starts_with($v, 'http://')
                || (str_starts_with($v, '/') && !str_starts_with($v, '//'));
        }
        if ($attr === 'width' || $attr === 'height') {
            return (bool) preg_match('/^\d{1,4}$/', $value);
        }
        return true;
    }
}
