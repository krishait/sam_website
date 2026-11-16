<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\Comments;
use Sam\Repo\GuideRepo;

final class GuideController
{
    public function index(Request $request): void
    {
        // 12 per page (the list itself is at most 500 guides).
        $all = GuideRepo::all();
        $pages = max(1, (int) ceil(count($all) / 12));
        $page = min($pages, max(1, (int) $request->query('page', '1')));
        [$guides, $trMissing] = \Sam\Domain\ContentTranslate::forList('guide', array_slice($all, ($page - 1) * 12, 12), \Sam\Core\Lang::locale());
        $ids = array_column($guides, 'id');
        csp_header(['img-src' => "'self' data: https:"]);
        render('guides/index', [
            'title' => t('guides.title'),
            'guides' => $guides,
            'trMissing' => $trMissing,
            'page' => $page,
            'pages' => $pages,
            'comments' => Comments::counts('guid', $ids),
            'likes' => Comments::likes('guid', $ids),
        ]);
    }

    public function show(Request $request, string $id): void
    {
        $guide = ctype_digit($id) ? GuideRepo::find((int) $id) : null;
        if ($guide === null) {
            throw new HttpException(404);
        }
        $me = Auth::user();
        $orig = $request->query('orig') === '1'; // ?orig=1: as written, else in the page language (cached translation)
        if (!$orig) {
            $guide = GuideRepo::prepare(\Sam\Domain\ContentTranslate::apply('guide', $guide, \Sam\Core\Lang::locale(), true));
        }
        // Admin-written guides may show pictures from other sites (they were allowed on the old site).
        csp_header(['img-src' => "'self' data: https:"]);
        render('guides/show', [
            'title' => $guide['title'],
            'guide' => $guide,
            'orig' => $orig,
            'comments' => Comments::forPost('guid', (int) $guide['id'], $me),
            'likes' => Comments::likes('guid', [(int) $guide['id']])[(int) $guide['id']] ?? 0,
            'liked' => Comments::likedBy('guid', (int) $guide['id'], $me),
        ]);
    }

    // ---------- staff: create / edit / delete ----------

    public function admin(Request $request): void
    {
        render('admin/guides', ['title' => t('guides.title'), 'guides' => GuideRepo::all()]);
    }

    public function edit(Request $request, string $id): void
    {
        $guide = $id === 'new' ? ['id' => null, 'title' => '', 'content' => ''] : (ctype_digit($id) ? GuideRepo::find((int) $id) : null);
        if ($guide === null) {
            throw new HttpException(404);
        }
        csp_header(['img-src' => "'self' data: https:"]);
        render('admin/guide_edit', ['title' => t('guides.title'), 'guide' => $guide]);
    }

    public function save(Request $request): void
    {
        $id = (int) $request->input('id');
        $title = mb_substr(trim($request->input('title')), 0, 255);
        $html = $request->raw('content');
        if ($title === '' || trim(strip_tags($html, '<img>')) === '') {
            Session::flash('error', t('admin.news_empty'));
            redirect('/admin/guides/' . ($id ?: 'new'));
        }
        if ($id > 0) {
            if (!GuideRepo::exists($id)) {
                throw new HttpException(404);
            }
            GuideRepo::update($id, $title, $html);
            Audit::log('guide_update', null, ['guide' => $id, 'title' => $title]);
            \Sam\Domain\ContentTranslate::forget('guide', $id);
        } else {
            $id = GuideRepo::create($title, $html, (string) Auth::user()['username']);
            Audit::log('guide_create', null, ['guide' => $id, 'title' => $title]);
        }
        // Translations into every site language now, so readers never wait for them.
        \Sam\Domain\ContentTranslate::warm('guide', ['id' => $id] + (GuideRepo::find($id) ?? ['title' => $title, 'content' => $html]));
        Session::flash('success', t('admin.done'));
        redirect('/admin/guides/' . $id);
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->input('id');
        if (GuideRepo::exists($id)) {
            GuideRepo::delete($id);
            \Sam\Domain\ContentTranslate::forget('guide', $id);
            Comments::purgePost('guid', $id);
            Audit::log('guide_delete', null, ['guide' => $id]);
        }
        Session::flash('success', t('admin.done'));
        redirect('/admin/guides');
    }
}
