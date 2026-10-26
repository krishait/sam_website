<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\Request;
use Sam\Core\View;
use Sam\Domain\Notifications;

/** The bell: list (opening it marks everything read), delete one, clear all, and the light poll for new toasts. */
final class NotificationController
{
    /** GET /notifications: the list as an HTML fragment for the dialog; ?before=<id> = the next page. */
    public function index(Request $request): void
    {
        $uid = (int) Auth::id();
        $before = (int) $request->query('before');
        $rows = Notifications::page($uid, $before);
        echo View::partial('notifications', ['rows' => $rows, 'ready' => Notifications::ready(), 'more' => count($rows) === 30, 'first' => $before === 0]);
    }

    /** GET /notifications/poll (JSON): unread count and background events not shown yet. Two indexed queries. */
    public function poll(Request $request): void
    {
        $uid = (int) Auth::id();
        session_write_close(); // never hold the session lock for a poll
        json_response(['unread' => Notifications::unreadCount($uid), 'toasts' => Notifications::takeToasts($uid)]);
    }

    public function read(Request $request): void
    {
        Notifications::markAllRead((int) Auth::id());
        json_response(['ok' => true]);
    }

    public function delete(Request $request): void
    {
        Notifications::delete((int) Auth::id(), (int) $request->input('id'));
        json_response(['ok' => true]);
    }

    public function clear(Request $request): void
    {
        Notifications::clear((int) Auth::id());
        if ($request->wantsJson()) {
            json_response(['ok' => true]);
            return;
        }
        redirect('/');
    }
}
