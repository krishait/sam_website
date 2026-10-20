<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Db;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\ChatException;
use Sam\Domain\Comments;
use Sam\Repo\GalleryRepo;
use Sam\Repo\GuideRepo;

/** Comments and likes of guides (post_type 'guid') and gallery items ('gallery'). */
final class CommentController
{
    public function add(Request $request): void
    {
        [$type, $id] = $this->post($request->input('type'), (int) $request->input('post'));
        try {
            $cid = Comments::add(Auth::user(), $type, $id, $request->raw('text'), (int) $request->input('parent'));
            redirect($this->url($type, $id) . '#c' . $cid);
        } catch (ChatException $e) {
            Session::flash('error', t('chat.err_' . $e->getMessage()));
            redirect($this->url($type, $id) . '#comments');
        }
    }

    public function delete(Request $request): void
    {
        $c = Db::get()->one('SELECT post_type, post_id FROM comments WHERE id = ?', [(int) $request->input('id')]);
        if ($c === null) {
            throw new HttpException(404);
        }
        try {
            Comments::delete(Auth::user(), (int) $request->input('id'));
        } catch (ChatException $e) {
            Session::flash('error', t('chat.err_' . $e->getMessage()));
        }
        redirect($this->url((string) $c['post_type'], (int) $c['post_id']) . '#comments');
    }

    public function react(Request $request): void
    {
        $c = Db::get()->one('SELECT post_type, post_id FROM comments WHERE id = ?', [(int) $request->input('id')]);
        if ($c === null) {
            throw new HttpException(404);
        }
        Comments::react(Auth::user(), (int) $request->input('id'), $request->input('reaction'));
        redirect($this->url((string) $c['post_type'], (int) $c['post_id']) . '#c' . (int) $request->input('id'));
    }

    public function like(Request $request): void
    {
        [$type, $id] = $this->post($request->input('type'), (int) $request->input('post'));
        Comments::toggleLike(Auth::user(), $type, $id);
        redirect($this->url($type, $id) . '#like');
    }

    /** @return array{0: string, 1: int} an existing post */
    private function post(string $type, int $id): array
    {
        $exists = match ($type) {
            'guid' => GuideRepo::exists($id),
            'gallery' => GalleryRepo::exists($id),
            default => false,
        };
        if (!$exists) {
            throw new HttpException(404);
        }
        return [$type, $id];
    }

    private function url(string $type, int $id): string
    {
        return ($type === 'gallery' ? '/gallery/' : '/guides/') . $id;
    }
}
