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
            'posts' => NewsRepo::page($page, self::PER_PAGE),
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
        render('news/show', ['title' => $post['title'] ?: t('news.title'), 'post' => $post]);
    }
}
