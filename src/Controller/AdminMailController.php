<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\MassMail;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\AccountException;
use Sam\Domain\Promo;

/** Admin: promo codes and in-game mass mail (admins only, see routes.php). */
final class AdminMailController
{
    // ---------- promo codes ----------

    public function promos(Request $request): void
    {
        $q = mb_substr($request->query('q'), 0, 30);
        $kind = $request->query('kind') === 'bns' ? 'bns' : 'general';
        render('admin/promos', ['title' => t('promo.admin_title'), 'codes' => Promo::all($q, $kind, $kind === 'bns' ? 500 : 1000), 'q' => $q, 'kind' => $kind, 'counts' => Promo::counts()]);
    }

    /** Removes used-up BNS- codes (their history stays in gift_logs). */
    public function promoPurge(Request $request): void
    {
        $n = Promo::purgeUsedPersonal();
        \Sam\Admin\Audit::log('promo_purge_bns', null, ['deleted' => $n]);
        Session::flash('success', t('promo.purged', ['n' => $n]));
        redirect('/admin/promos?kind=bns');
    }

    public function promoEdit(Request $request, string $code): void
    {
        $item = $code === 'new' ? null : Promo::find($code);
        if ($code !== 'new' && $item === null) {
            throw new HttpException(404);
        }
        render('admin/promo_edit', [
            'title' => t('promo.admin_title'),
            'item' => $item,
            'suggested' => Promo::generateCode(),
            'log' => $item ? Promo::log($code) : [],
        ]);
    }

    public function promoSave(Request $request): void
    {
        $original = $request->input('original');
        try {
            $code = Promo::save($original !== '' ? $original : null, $_POST);
            Session::flash('success', t('admin.done'));
            redirect('/admin/promos/' . rawurlencode($code));
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
            redirect('/admin/promos/' . ($original !== '' ? rawurlencode($original) : 'new'));
        }
    }

    public function promoDelete(Request $request): void
    {
        Promo::delete($request->input('code'));
        Session::flash('success', t('admin.done'));
        redirect('/admin/promos');
    }

    // ---------- mass mail ----------

    public function massMail(Request $request): void
    {
        render('admin/mass_mail', ['title' => t('mass.title'), 'jobs' => MassMail::jobs(), 'uncertain' => MassMail::uncertain()]);
    }

    /** Step 1: validate and show how many characters will get it; step 2 (confirm field) creates the job. */
    public function massMailCreate(Request $request): void
    {
        $server = (int) $request->input('server');
        try {
            $payload = MassMail::payload($_POST);
            if ($request->input('step') !== 'confirm') {
                Session::withOld($_POST);
                Session::put('mass_preview', ['server' => $server, 'count' => MassMail::recipients($server, (int) $payload['min_level'])]);
                redirect('/admin/mass-mail#new');
            }
            $id = MassMail::create($server, $payload, $request->input('confirm'));
            Session::forget('mass_preview');
            Session::flash('success', t('mass.created', ['id' => $id]));
        } catch (AccountException $e) {
            Session::withOld($_POST);
            Session::flash('error', t('account.err_' . $e->getMessage()));
        }
        redirect('/admin/mass-mail');
    }

    public function massMailControl(Request $request): void
    {
        try {
            $op = $request->input('op');
            if ($op === 'delivered' || $op === 'resend') {
                MassMail::resolveUncertain((int) $request->input('log'), $op);
                Session::flash('success', t('admin.done'));
            } elseif ($op === 'retry') {
                $id = MassMail::retryFailed((int) $request->input('job'));
                Session::flash('success', t('mass.created', ['id' => $id]));
            } else {
                MassMail::control((int) $request->input('job'), $op);
                Session::flash('success', t('admin.done'));
            }
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        }
        redirect('/admin/mass-mail');
    }
}
