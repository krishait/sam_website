<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Repo\NewsRepo;

final class NewsController
{
    private const PER_PAGE = 8;

    public function index(Request $request): void
    {
        $pages = max(1, (int) ceil(NewsRepo::count() / self::PER_PAGE));
        $page = min($pages, max(1, (int) $request->query('page', '1')));
        render('news/index', [
            'title' => t('news.title'),
            'posts' => ($tr = \Sam\Domain\ContentTranslate::forList('news', NewsRepo::page($page, self::PER_PAGE), \Sam\Core\Lang::locale()))[0],
            'trMissing' => $tr[1],
            'page' => $page,
            'pages' => $pages,
        ]);
    }

    public function show(Request $request, string $id): void
    {
        $post = ctype_digit($id) ? NewsRepo::find((int) $id) : null;
        if ($post === null) {
            throw new HttpException(404);
        }
        // In the page language (translated once, cached); ?orig=1 shows the text as written.
        $orig = $request->query('orig') === '1';
        if (!$orig) {
            $post = NewsRepo::prepare(\Sam\Domain\ContentTranslate::apply('news', $post, \Sam\Core\Lang::locale(), true));
        }
        render('news/show', ['title' => $post['title'] ?: t('news.title'), 'post' => $post, 'orig' => $orig]);
    }
}
