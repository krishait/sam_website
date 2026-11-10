<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\ArtContestException;
use Sam\Domain\ArtContests;
use Sam\Domain\Chat;
use Sam\Security\RateLimiter;

/** Screenshot / art contests: /art-contests (list, entries, upload, votes, results) and Admin → Конкурси робіт. */
final class ArtContestController
{
    public function index(Request $request): void
    {
        render('art_contests/index', ['title' => t('art.title'), 'ready' => ArtContests::ready(), 'contests' => ArtContests::list()]);
    }

    public function show(Request $request, string $id): void
    {
        $contest = $this->contest($id);
        $me = Auth::user();
        render('art_contests/show', [
            'title' => ArtContests::title($contest),
            'contest' => $contest,
            'entries' => ArtContests::entries($contest),
            'mine' => $me === null ? ['entry' => null, 'vote' => null] : ArtContests::mine($contest, (int) $me['id']),
            'given' => ArtContests::given((int) $contest['id']),
            'isStaff' => $me !== null && Chat::isStaff($me),
            'hidden' => $me !== null && Chat::isStaff($me) ? array_values(array_filter(ArtContests::entries($contest, true), static fn ($e) => (int) $e['hidden'] === 1)) : [],
        ]);
    }

    public function submit(Request $request, string $id): void
    {
        $contest = $this->contest($id);
        $me = Auth::user();
        try {
            $limiter = new RateLimiter(5, 60);
            $key = 'art:' . (int) $me['id'];
            if ($limiter->tooMany($key)) {
                throw new ArtContestException('too_fast');
            }
            $limiter->hit($key);
            ArtContests::submit($me, $contest, $request->input('title'), $_FILES['image'] ?? []);
            Session::flash('success', t('art.submitted'));
        } catch (ArtContestException $e) {
            Session::flash('error', t('art.err_' . $e->getMessage(), ['mb' => intdiv(ArtContests::MAX_BYTES, 1024 * 1024)]));
        }
        redirect('/art-contests/' . (int) $contest['id']);
    }

    public function withdraw(Request $request, string $id): void
    {
        $contest = $this->contest($id);
        try {
            ArtContests::withdraw(Auth::user(), $contest);
            Session::flash('success', t('art.withdrawn'));
        } catch (ArtContestException $e) {
            Session::flash('error', t('art.err_' . $e->getMessage()));
        }
        redirect('/art-contests/' . (int) $contest['id']);
    }

    public function vote(Request $request, string $id): void
    {
        $contest = $this->contest($id);
        $entry = (int) $request->input('entry');
        try {
            ArtContests::vote(Auth::user(), $contest, $entry);
            Session::flash('success', t('art.voted'));
        } catch (ArtContestException $e) {
            Session::flash('error', t('art.err_' . $e->getMessage()));
        }
        redirect('/art-contests/' . (int) $contest['id'] . '#entry-' . $entry);
    }

    /** Moderators and admins: hide an entry or show it again. */
    public function hide(Request $request, string $id): void
    {
        $hidden = $request->input('hidden') === '1';
        $entry = ctype_digit($id) ? ArtContests::hide((int) $id, $hidden) : null;
        if ($entry === null) {
            throw new HttpException(404);
        }
        Audit::log($hidden ? 'art_entry_hide' : 'art_entry_show', null, ['user_id' => (int) $entry['user_id'], 'contest' => (int) $entry['contest_id'], 'entry' => (int) $entry['id']]);
        Session::flash('success', t($hidden ? 'art.entry_hidden' : 'art.entry_shown'));
        redirect(str_starts_with($request->input('back'), '/admin/') ? '/admin/art-contests/' . (int) $entry['contest_id'] : '/art-contests/' . (int) $entry['contest_id']);
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        $id = (int) $request->query('edit');
        render('admin/art_contests', [
            'title' => t('art.admin_title'),
            'ready' => ArtContests::ready(),
            'contests' => ArtContests::all(),
            'edit' => $id > 0 ? ArtContests::find($id, true) : null,
            'form' => Session::pull('art_form'),
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        $id = (int) $request->input('id');
        try {
            [$id, $bad] = ArtContests::save($_POST, $id);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
                Session::put('art_form', $_POST); // the form comes back as it was sent (prizes are arrays)
                redirect('/admin/art-contests' . ($id > 0 ? '?edit=' . $id : '?new=1') . '#form');
            }
            $c = ArtContests::find($id, true);
            Audit::log('art_contest_save', null, ['id' => $id, 'title' => $c['title_uk'], 'submit' => $c['submit_from'] . ' - ' . $c['submit_until'],
                'vote' => $c['vote_from'] . ' - ' . $c['vote_until'], 'on' => (int) $c['enabled'], 'prizes' => $c['prizes']]);
            Session::flash('success', t('art.saved'));
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/art-contests');
    }

    public function adminDelete(Request $request): void
    {
        $id = (int) $request->input('id');
        $deleted = ArtContests::delete($id);
        Audit::log('art_contest_delete', null, ['id' => $id, 'deleted' => $deleted]);
        Session::flash('success', t($deleted ? 'art.deleted' : 'art.switched_off'));
        redirect('/admin/art-contests');
    }

    /** One contest: every entry (hidden too), the ranking and «Підтвердити видачу» per place. */
    public function adminShow(Request $request, string $id): void
    {
        $contest = ctype_digit($id) ? ArtContests::find((int) $id, true) : null;
        if ($contest === null) {
            throw new HttpException(404);
        }
        render('admin/art_contest', [
            'title' => ArtContests::title($contest),
            'contest' => $contest,
            'entries' => ArtContests::entries($contest, true),
            'standings' => ArtContests::standings($contest),
            'given' => ArtContests::given((int) $contest['id']),
        ]);
    }

    public function confirm(Request $request, string $id): void
    {
        $contest = ctype_digit($id) ? ArtContests::find((int) $id, true) : null;
        if ($contest === null) {
            throw new HttpException(404);
        }
        $place = (int) $request->input('place');
        try {
            $entry = ArtContests::confirm($contest, $place, (string) Auth::user()['username']);
            Audit::log('art_prize', ['id' => (int) $entry['user_id'], 'username' => (string) $entry['username']], ['contest' => (int) $contest['id'], 'place' => $place, 'entry' => (int) $entry['id'], 'votes' => (int) $entry['votes'], 'rewards' => $contest['prizes'][$place]]);
            Session::flash('success', t('art.prize_given', ['n' => $place, 'user' => (string) $entry['username']]));
        } catch (ArtContestException $e) {
            Session::flash('error', t('art.err_' . $e->getMessage()));
        } catch (\Sam\Admin\ModPermException $e) {
            Session::flash('error', $e->getMessage());
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/art-contests/' . (int) $contest['id']);
    }

    private function contest(string $id): array
    {
        $contest = ctype_digit($id) ? ArtContests::find((int) $id) : null;
        if ($contest === null) {
            throw new HttpException(404);
        }
        return $contest;
    }
}
