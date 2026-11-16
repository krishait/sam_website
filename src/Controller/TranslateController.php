<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\Request;
use Sam\Domain\ContentTranslate;
use Sam\Repo\GuideRepo;
use Sam\Repo\NewsRepo;
use Sam\Security\RateLimiter;

/** POST /content/translate: titles and excerpts of list items not translated yet (app.js puts them in place). */
final class TranslateController
{
    public function items(Request $request): void
    {
        $kind = $request->input('kind');
        $ids = array_slice(array_values(array_unique(array_filter(array_map('intval', explode(',', $request->input('ids'))), static fn ($i) => $i > 0))), 0, 6);
        if (!in_array($kind, ContentTranslate::KINDS, true) || $ids === [] || !ContentTranslate::enabled()) {
            json_response(['ok' => false], 400);
            return;
        }
        $limiter = new RateLimiter(20, 1);
        $key = 'ctr:' . $request->ip();
        if ($limiter->tooMany($key)) {
            json_response(['ok' => false], 429);
            return;
        }
        $limiter->hit($key);
        $lang = \Sam\Core\Lang::locale();
        $out = [];
        foreach ($ids as $id) {
            $row = $kind === 'guide' ? GuideRepo::find($id) : NewsRepo::find($id);
            if ($row === null) {
                continue;
            }
            $t = ContentTranslate::apply($kind, $row, $lang, true);
            if (($t['tr'] ?? '') === 'auto') {
                $t = ContentTranslate::prepare($kind, $t);
                $out[$id] = ['title' => (string) $t['title'], 'excerpt' => (string) $t['excerpt']];
            }
        }
        json_response(['ok' => true, 'items' => $out]);
    }
}