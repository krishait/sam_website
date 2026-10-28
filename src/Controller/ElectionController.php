<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\AccountException;
use Sam\Domain\ElectionException;
use Sam\Domain\Elections;

/** Moderator elections: /elections (applications, ballot, results) and Admin → Вибори модераторів. */
final class ElectionController
{
    public function index(Request $request): void
    {
        render('elections/index', ['title' => t('elect.title'), 'elections' => Elections::list()]);
    }

    public function show(Request $request, string $id): void
    {
        $election = $this->election($id);
        Elections::notifyResults($election);
        $me = Auth::user();
        render('elections/show', [
            'title' => Elections::title($election),
            'election' => $election,
            'ballot' => Elections::ballot($election),
            'mine' => $me === null ? ['candidate' => null, 'vote' => null] : Elections::mine($election, (int) $me['id']),
            'applyBlocker' => $me === null ? 'login' : Elections::blocker($me, $election, 'apply'),
            'voteBlocker' => $me === null ? 'login' : Elections::blocker($me, $election, 'vote'),
            'characters' => $me === null ? [] : Elections::characters($me, (int) $election['apply_level']),
            'form' => Session::pull('elect_form'),
        ]);
    }

    public function apply(Request $request, string $id): void
    {
        $election = $this->election($id);
        try {
            Elections::apply(Auth::user(), $election, [
                'character' => $request->input('character'), 'motivation' => $request->raw('motivation'),
                'online_hours' => $request->input('online_hours'), 'languages' => $request->input('languages'),
            ]);
            Session::flash('success', t('elect.applied'));
        } catch (ElectionException $e) {
            Session::put('elect_form', ['character' => $request->input('character'), 'motivation' => $request->raw('motivation'),
                'online_hours' => $request->input('online_hours'), 'languages' => $request->input('languages')]);
            Session::flash('error', t('elect.err_' . $e->getMessage(), $this->limits($election)));
        }
        redirect('/elections/' . (int) $election['id'] . '#apply');
    }

    public function withdraw(Request $request, string $id): void
    {
        $election = $this->election($id);
        try {
            Elections::withdraw(Auth::user(), $election);
            Session::flash('success', t('elect.withdrawn'));
        } catch (ElectionException $e) {
            Session::flash('error', t('elect.err_' . $e->getMessage()));
        }
        redirect('/elections/' . (int) $election['id']);
    }

    public function vote(Request $request, string $id): void
    {
        $election = $this->election($id);
        $candidate = (int) $request->input('candidate');
        try {
            Elections::vote(Auth::user(), $election, $candidate, $request->ip());
            Session::flash('success', t('elect.voted'));
        } catch (ElectionException $e) {
            Session::flash('error', t('elect.err_' . $e->getMessage(), $this->limits($election, 'vote')));
        }
        redirect('/elections/' . (int) $election['id'] . '#cand-' . $candidate);
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        $id = (int) $request->query('edit');
        render('admin/elections', [
            'title' => t('elect.admin_title'),
            'ready' => Elections::ready(),
            'elections' => Elections::all(),
            'edit' => $id > 0 ? Elections::find($id, true) : null,
            'form' => Session::pull('elect_admin_form'),
        ]);
    }

    public function adminSave(Request $request): void
    {
        $id = (int) $request->input('id');
        try {
            [$id, $bad] = Elections::save($_POST, $id);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
                Session::put('elect_admin_form', $_POST);
                redirect('/admin/elections' . ($id > 0 ? '?edit=' . $id : '?new=1') . '#form');
            }
            $e = Elections::find($id, true);
            Audit::log('election_save', null, ['id' => $id, 'title' => $e['title_uk'], 'apply' => $e['apply_from'] . ' - ' . $e['apply_until'],
                'vote' => $e['vote_from'] . ' - ' . $e['vote_until'], 'seats' => (int) $e['seats'], 'on' => (int) $e['enabled']]);
            Session::flash('success', t('elect.saved'));
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/elections');
    }

    public function adminDelete(Request $request): void
    {
        $id = (int) $request->input('id');
        $deleted = Elections::delete($id);
        Audit::log('election_delete', null, ['id' => $id, 'deleted' => $deleted]);
        Session::flash('success', t($deleted ? 'elect.deleted' : 'elect.switched_off'));
        redirect('/admin/elections');
    }

    /** One election: applications (approve / reject), the ranking with «Призначити модератором», every vote with its flags. */
    public function adminShow(Request $request, string $id): void
    {
        $election = $this->adminElection($id);
        Elections::notifyResults($election);
        render('admin/election', [
            'title' => Elections::title($election),
            'election' => $election,
            'candidates' => Elections::ballot($election, true),
            'votes' => Elections::votes($election),
        ]);
    }

    public function review(Request $request, string $id): void
    {
        $election = $this->adminElection($id);
        $status = $request->input('status');
        try {
            $c = Elections::review($election, (int) $request->input('candidate'), $status, $request->input('reason'), (string) Auth::user()['username']);
            Audit::log('election_review', ['id' => (int) $c['user_id'], 'username' => (string) (\Sam\Repo\UserRepo::find((int) $c['user_id'])['username'] ?? '?')],
                ['election' => (int) $election['id'], 'candidate' => (int) $c['id'], 'status' => $status, 'reason' => $request->input('reason')]);
            Session::flash('success', t('elect.reviewed'));
        } catch (ElectionException $e) {
            Session::flash('error', t('elect.err_' . $e->getMessage()));
        }
        redirect('/admin/elections/' . (int) $election['id']);
    }

    public function appoint(Request $request, string $id): void
    {
        $election = $this->adminElection($id);
        try {
            $u = Elections::appoint($election, (int) $request->input('candidate'), (string) Auth::user()['username']);
            Audit::log('election_appoint', $u, ['election' => (int) $election['id'], 'candidate' => (int) $u['candidate']['id']]);
            Session::flash('success', t('elect.appointed', ['user' => (string) ($u['realName'] ?: $u['username'])]));
        } catch (ElectionException $e) {
            Session::flash('error', t('elect.err_' . $e->getMessage()));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        }
        redirect('/admin/elections/' . (int) $election['id']);
    }

    public function voidVote(Request $request, string $id): void
    {
        $election = $this->adminElection($id);
        $voter = (int) $request->input('voter');
        $voided = $request->input('voided') === '1';
        if (Elections::void($election, $voter, $voided, (string) Auth::user()['username'])) {
            Audit::log($voided ? 'election_vote_void' : 'election_vote_restore', null, ['election' => (int) $election['id'], 'voter' => $voter]);
            Session::flash('success', t($voided ? 'elect.vote_voided' : 'elect.vote_restored'));
        }
        redirect('/admin/elections/' . (int) $election['id'] . '#votes');
    }

    /** :days / :level of the election's requirements for the error texts. */
    private function limits(array $election, string $kind = 'apply'): array
    {
        return ['days' => (int) $election[$kind . '_days'], 'level' => (int) $election[$kind . '_level']];
    }

    private function election(string $id): array
    {
        $e = ctype_digit($id) ? Elections::find((int) $id) : null;
        if ($e === null) {
            throw new HttpException(404);
        }
        return $e;
    }

    private function adminElection(string $id): array
    {
        $e = ctype_digit($id) ? Elections::find((int) $id, true) : null;
        if ($e === null) {
            throw new HttpException(404);
        }
        return $e;
    }
}
