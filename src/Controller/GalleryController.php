<?php
declare(strict_types=1);

namespace Sam\Controller;

use RuntimeException;
use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\Chat;
use Sam\Domain\Comments;
use Sam\Repo\GalleryRepo;
use Sam\Security\ImageUpload;
use Sam\Security\RateLimiter;

final class GalleryController
{
    private const CSP_LIST = ['img-src' => "'self' data: https://i.ytimg.com"];
    private const CSP_ITEM = ['img-src' => "'self' data: https://i.ytimg.com", 'frame-src' => 'https://www.youtube-nocookie.com'];

    public function index(Request $request): void
    {
        $tab = in_array($request->query('tab'), GalleryRepo::TABS, true) ? $request->query('tab') : '';
        $items = GalleryRepo::list($tab);
        $ids = array_column($items, 'id');
        csp_header(self::CSP_LIST);
        render('gallery/index', [
            'title' => t('gallery.title'),
            'tab' => $tab,
            'tabs' => GalleryRepo::tabCounts(),
            'items' => $items,
            'likes' => Comments::likes('gallery', $ids),
            'comments' => Comments::counts('gallery', $ids),
        ]);
    }

    public function show(Request $request, string $id): void
    {
        $item = ctype_digit($id) ? GalleryRepo::find((int) $id) : null;
        if ($item === null) {
            throw new HttpException(404);
        }
        $me = Auth::user();
        csp_header(self::CSP_ITEM);
        render('gallery/show', [
            'title' => $item['title'] ?: t('gallery.title'),
            'item' => $item,
            'canManage' => $me !== null && ($this->owns($me, $item) || Chat::isStaff($me)),
            'comments' => Comments::forPost('gallery', (int) $item['id'], $me),
            'likes' => Comments::likes('gallery', [(int) $item['id']])[(int) $item['id']] ?? 0,
            'liked' => Comments::likedBy('gallery', (int) $item['id'], $me),
        ]);
    }

    public function create(Request $request): void
    {
        render('gallery/new', ['title' => t('gallery.add'), 'tab' => $request->query('tab')]);
    }

    public function store(Request $request): void
    {
        $me = Auth::user();
        $tab = $request->input('tab');
        $title = mb_substr(trim(preg_replace('/\p{C}/u', '', $request->input('title')) ?? ''), 0, 100);
        $desc = mb_substr(trim(preg_replace('/[^\P{C}\n]/u', '', $request->raw('description')) ?? ''), 0, 1000);
        try {
            if ((int) $me['verified'] !== 1) {
                throw new RuntimeException('need_verified');
            }
            if (Chat::chatBanned($me)) {
                throw new RuntimeException('banned');
            }
            if (!in_array($tab, GalleryRepo::TABS, true) || $title === '') {
                throw new RuntimeException('fields');
            }
            $limiter = new RateLimiter(5, 60);
            $key = 'gal:' . (int) $me['id'];
            if ($limiter->tooMany($key)) {
                throw new RuntimeException('too_fast');
            }
            $youtube = trim($request->input('youtube'));
            if ($youtube !== '') {
                $yt = GalleryRepo::youtubeId($youtube) ?? throw new RuntimeException('youtube');
                $limiter->hit($key);
                $id = GalleryRepo::create($title, $desc, 'youtube', $yt, $tab, (string) $me['username']);
            } else {
                try {
                    $name = ImageUpload::save($_FILES['image'] ?? [], BASE_PATH . GalleryRepo::UPLOAD_DIR, 'g3_' . (int) $me['id'], 8 * 1024 * 1024, 2560);
                } catch (RuntimeException $e) {
                    throw new RuntimeException('image_' . $e->getMessage());
                }
                $limiter->hit($key);
                $id = GalleryRepo::create($title, $desc, 'image', 'uploads/gallery/' . $name, $tab, (string) $me['username']);
            }
            Session::flash('success', t('gallery.added'));
            redirect('/gallery/' . $id);
        } catch (RuntimeException $e) {
            Session::withOld(['title' => $title, 'description' => $desc, 'tab' => $tab]);
            Session::flash('error', t('gallery.err_' . $e->getMessage()));
            redirect('/gallery/new');
        }
    }

    /** Author or staff: change title / description / tab. */
    public function update(Request $request, string $id): void
    {
        $item = $this->managed($id);
        $tab = in_array($request->input('tab'), GalleryRepo::TABS, true) ? $request->input('tab') : (string) $item['tab'];
        $title = mb_substr(trim(preg_replace('/\p{C}/u', '', $request->input('title')) ?? ''), 0, 100);
        $desc = mb_substr(trim(preg_replace('/[^\P{C}\n]/u', '', $request->raw('description')) ?? ''), 0, 1000);
        if ($title === '') {
            Session::flash('error', t('gallery.err_fields'));
            redirect('/gallery/' . (int) $item['id']);
        }
        GalleryRepo::update((int) $item['id'], $title, $desc, $tab);
        $this->audit('gallery_update', $item);
        Session::flash('success', t('admin.done'));
        redirect('/gallery/' . (int) $item['id']);
    }

    public function delete(Request $request, string $id): void
    {
        $item = $this->managed($id);
        GalleryRepo::delete((int) $item['id']);
        Comments::purgePost('gallery', (int) $item['id']);
        $this->audit('gallery_delete', $item);
        Session::flash('success', t('admin.done'));
        redirect('/gallery?tab=' . rawurlencode((string) $item['tab']));
    }

    /** Staff list with quick delete. */
    public function admin(Request $request): void
    {
        csp_header(self::CSP_LIST);
        render('admin/gallery', ['title' => t('gallery.title'), 'items' => GalleryRepo::list('', 500)]);
    }

    private function managed(string $id): array
    {
        $item = ctype_digit($id) ? GalleryRepo::find((int) $id) : null;
        $me = Auth::user();
        if ($item === null) {
            throw new HttpException(404);
        }
        if (!$this->owns($me, $item) && !Chat::isStaff($me)) {
            throw new HttpException(403);
        }
        return $item;
    }

    private function owns(array $me, array $item): bool
    {
        return (string) $item['username'] !== '' && strcasecmp((string) $item['username'], (string) $me['username']) === 0;
    }

    private function audit(string $action, array $item): void
    {
        if (!$this->owns(Auth::user(), $item)) {
            Audit::log($action, null, ['item' => (int) $item['id'], 'title' => (string) $item['title'], 'author' => (string) $item['username']]);
        }
    }
}
