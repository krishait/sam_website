<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\DeliveryActions;
use Sam\Auth\Auth;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\AccountException;
use Sam\Game\Iweb;

/** Admin → player → item operations: «Відправити повторно» / «Повернути в «Не доставлені»» on a send to a character. */
final class DeliveryActionController
{
    public function act(Request $request, string $id): void
    {
        $userId = (int) $id;
        $key = $request->input('key');
        $admin = (string) Auth::user()['username'];
        try {
            if ($request->input('do') === 'return') {
                $r = DeliveryActions::returnItems($userId, $key, $admin);
                Session::flash('success', t('admin.delivery_returned', ['n' => $r['qty']]));
            } else {
                $r = DeliveryActions::resend($userId, $key, $admin);
                [$type, $msg] = match ($r['status']) {
                    'ok' => ['success', t('admin.delivery_resent', ['n' => $r['sent']])],
                    'uncertain' => ['warn', t('admin.delivery_resend_uncertain', ['n' => $r['sent'], 'total' => $r['qty']])],
                    default => ['error', t($r['reason'] === Iweb::MAILBOX_FULL ? 'admin.delivery_resend_full' : 'admin.delivery_resend_failed', ['n' => $r['sent'], 'total' => $r['qty']])],
                };
                Session::flash($type, $msg);
            }
        } catch (AccountException $e) {
            Session::flash('error', t('account.err_' . $e->getMessage()));
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/users/' . $userId . '?' . http_build_query(array_filter(['tx_action' => $request->input('tx_action'), 'tx_page' => $request->input('tx_page')])) . '#tx');
    }
}
