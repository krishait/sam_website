<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\Mentorship;
use Sam\Domain\MentorshipException;
use Sam\Repo\BalanceException;

/** Mentorship: cabinet → Наставництво (offer, ask, accept, milestones) and Admin → Наставництво. */
final class MentorController
{
    public function index(Request $request): void
    {
        $on = Mentorship::enabled();
        render('cabinet/mentor', [
            'title' => t('mentor.title'),
            'on' => $on,
            'm' => $on ? Mentorship::overview(Auth::user()) : null,
            'settings' => Mentorship::settings(),
        ]);
    }

    public function action(Request $request): void
    {
        $user = Auth::user();
        try {
            $do = $request->input('do');
            $id = (int) $request->input('id');
            switch ($do) {
                case 'offer':
                    Mentorship::offer($user, $request->input('character'));
                    break;
                case 'stop':
                    Mentorship::offer($user, null, (int) $request->input('server'));
                    break;
                case 'ask':
                    Mentorship::ask($user, $request->input('character'), (int) $request->input('mentor'));
                    break;
                case 'accept':
                case 'decline':
                    Mentorship::answer($user, $id, $do === 'accept');
                    break;
                case 'end':
                    Mentorship::end($user, $id);
                    break;
                case 'claim':
                    $rewards = Mentorship::claim($user, $id, (int) $request->input('milestone'));
                    break;
                default:
                    throw new MentorshipException('gone');
            }
            if ($do === 'claim' && ($rewards ?? []) === []) {
                Session::flash('warn', t('mentor.done_review')); // mentor and student shared an IP: an admin decides
            } else {
                Session::flash('success', t('mentor.done_' . $do, ['reward' => implode(', ', array_map([BattlePassController::class, 'rewardLabel'], $rewards ?? []))]));
            }
        } catch (MentorshipException $e) {
            Session::flash('error', t('mentor.err_' . $e->getMessage(), $e->params + ['n' => Mentorship::settings()['max_students']]));
        } catch (BalanceException) {
            Session::flash('error', t('balance.balance_integrity'));
        }
        redirect('/cabinet/mentor');
    }

    // ---- admin ----

    public function admin(Request $request): void
    {
        render('admin/mentor', [
            'title' => t('mentor.admin_title'),
            'settings' => Mentorship::settings(),
            'ready' => Mentorship::ready(),
            'list' => Mentorship::list(),
            'claims' => Mentorship::claims(),
            'hasReview' => Mentorship::hasReview(),
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = Mentorship::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                $s = Mentorship::settings();
                Audit::log('mentorship', null, ['on' => $s['on'], 'mentor_level' => $s['mentor_level'], 'student_max_level' => $s['student_max_level'], 'mentor_power' => $s['mentor_power'], 'student_max_power' => $s['student_max_power'],
                    'max_students' => $s['max_students'], 'days' => $s['days'], 'claim_days' => $s['claim_days'], 'milestones' => array_map([Mentorship::class, 'stageLabel'], $s['milestones'])]);
                Session::flash('success', t('mentor.saved'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/mentor');
    }

    /** Admin: approve / reject a claim waiting «на перевірці», or cancel a mentorship. */
    public function adminAction(Request $request): void
    {
        $admin = (string) Auth::user()['username'];
        $id = (int) $request->input('id');
        try {
            switch ($request->input('do')) {
                case 'approve':
                case 'reject':
                    $ok = $request->input('do') === 'approve';
                    $c = Mentorship::review($id, (int) $request->input('milestone'), $request->input('side'), $ok, $admin);
                    Audit::log($ok ? 'mentorship_claim_approve' : 'mentorship_claim_reject', null,
                        ['mentorship' => $id, 'milestone' => (int) $c['milestone'], 'side' => $c['side'], 'user_id' => (int) $c['user_id'], 'rewards' => json_decode((string) $c['rewards'], true)]);
                    Session::flash('success', t($ok ? 'mentor.approved' : 'mentor.rejected'));
                    break;
                case 'cancel':
                    $m = Mentorship::cancel($id, $admin);
                    if ($m !== null) {
                        Audit::log('mentorship_cancel', null, ['mentorship' => $id, 'mentor' => (int) $m['mentor_user_id'], 'student' => (int) $m['student_user_id']]);
                    }
                    Session::flash('success', t('mentor.cancelled'));
                    break;
            }
        } catch (MentorshipException $e) {
            Session::flash('error', t('mentor.err_' . $e->getMessage(), $e->params + ['n' => Mentorship::settings()['max_students']]));
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/mentor#claims');
    }
}
