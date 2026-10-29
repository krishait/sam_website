<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\InventoryAdmin;
use Sam\Core\ErrorHandler;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\AccountException;
use Sam\Repo\UserRepo;

/** Admin → player → inventory: change a stack's count / destroy it, or destroy the ticked stacks (Admin\InventoryAdmin). */
final class InventoryAdminController
{
    public function act(Request $request, string $id): void
    {
        $u = ctype_digit($id) ? UserRepo::find((int) $id) : null;
        if ($u === null) {
            throw new HttpException(404);
        }
        $reason = $request->input('reason');
        $notify = $request->input('notify') === '1';
        // Bulk: every ticked stack to 0, each with the count the admin saw; one refused stack does not stop the rest.
        $changes = $request->input('do') === 'bulk'
            ? array_map(static fn ($slot) => [(int) $slot, (int) (($_POST['expected'] ?? [])[$slot] ?? -1), 0], array_keys(array_filter((array) ($_POST['pick'] ?? []))))
            : [[(int) $request->input('slot'), (int) $request->input('expected'), $request->input('do') === 'destroy' ? 0 : (int) $request->input('quantity')]];
        $done = 0;
        $errors = [];
        foreach ($changes as [$slot, $expected, $new]) {
            try {
                InventoryAdmin::setQuantity($u, $slot, $expected, $new, $reason, $notify);
                $done++;
            } catch (AccountException $e) {
                $errors[] = t('account.err_' . $e->getMessage());
            } catch (\Throwable $e) {
                ErrorHandler::log($e);
                $errors[] = t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 200)]);
            }
        }
        if ($done > 0) {
            Session::flash('success', t('admin.inv_done', ['n' => $done]));
        }
        if ($errors !== []) {
            Session::flash('error', implode(' ', array_unique($errors)));
        }
        if ($changes === []) {
            Session::flash('error', t('admin.inv_none_picked'));
        }
        redirect('/admin/users/' . (int) $u['id'] . '#inventory');
    }
}
