<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Auth\Auth;
use Sam\Core\HttpException;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Core\View;
use Sam\Domain\Chat;
use Sam\Domain\ChatException;

final class ChatController
{
    public function index(Request $request, string $c = 'general'): void
    {
        $me = Auth::user();
        [$ch, $access] = $this->open($me, $c);
        $messages = Chat::messages($me, $ch);
        $this->seen($me, $ch, $messages);
        render('chat/index', [
            'title' => t('chat.title'),
            'channel' => $c,
            'opened' => str_starts_with($request->path, '/chat/'), // a chat was picked (phones then show only it)
            'ch' => $ch,
            'access' => $access,
            'messages' => $messages,
            'conversations' => Chat::conversations($me),
            'groups' => Chat::groups($me),
            'members' => $ch['type'] === 'group' ? Chat::groupMembers($ch['id']) : [],
            'supportId' => Chat::supportUserId(),
            'groupUnread' => Chat::groupUnread((int) $me['id']),
            'supportInbox' => \Sam\Domain\ChatSupport::isMember($me) && (int) $me['id'] !== Chat::supportUserId() ? \Sam\Domain\ChatSupport::inbox() : null,
        ]);
    }

    /** New messages after ?after=id, or older before ?before=id, as rendered HTML. */
    public function feed(Request $request, string $c): void
    {
        $me = Auth::user();
        [$ch] = $this->open($me, $c);
        $after = (int) $request->query('after');
        $before = (int) $request->query('before');
        $messages = Chat::messages($me, $ch, $after, $before, $before > 0 ? 40 : 100);
        if ($messages !== []) {
            $this->seen($me, $ch, $messages);
        }
        json_response([
            'html' => View::partial('chat_messages', ['messages' => $messages, 'me' => $me, 'channel' => $c]),
            'last' => $messages ? (int) end($messages)['message_id'] : $after,
            'first' => $messages ? (int) $messages[0]['message_id'] : $before,
            'count' => count($messages),
        ]);
    }

    public function send(Request $request, string $c): void
    {
        try {
            $id = Chat::send(Auth::user(), $c, $request->raw('text'), $_FILES['image'] ?? null);
            if ($request->wantsJson()) {
                json_response(['ok' => true, 'id' => $id]);
                return;
            }
        } catch (ChatException $e) {
            if ($request->wantsJson()) {
                json_response(['ok' => false, 'error' => t('chat.err_' . $e->getMessage())], 422);
                return;
            }
            Session::flash('error', t('chat.err_' . $e->getMessage()));
        }
        redirect('/chat/' . $c . '#composer');
    }

    public function delete(Request $request): void
    {
        $back = Chat::channel($request->input('c')) !== null ? $request->input('c') : 'general';
        try {
            Chat::delete(Auth::user(), (int) $request->input('id'));
            if ($request->wantsJson()) {
                json_response(['ok' => true]);
                return;
            }
        } catch (ChatException $e) {
            if ($request->wantsJson()) {
                json_response(['ok' => false, 'error' => t('chat.err_' . $e->getMessage())], 422);
                return;
            }
            Session::flash('error', t('chat.err_' . $e->getMessage()));
        }
        redirect('/chat/' . $back);
    }

    /** POST id: the message translated into the reader's language. */
    public function translate(Request $request): void
    {
        try {
            json_response(['ok' => true, 'text' => Chat::translate(Auth::user(), (int) $request->input('id'), \Sam\Core\Lang::locale())]);
        } catch (ChatException $e) {
            json_response(['ok' => false, 'error' => t('chat.err_' . $e->getMessage())], 422);
        }
    }

    public function users(Request $request): void
    {
        json_response(['users' => array_map(static fn ($u) => [
            'id' => (int) $u['id'], 'name' => (string) ($u['realName'] ?: $u['username']), 'username' => (string) $u['username'],
        ], Chat::searchUsers(Auth::user(), $request->query('q')))]);
    }

    /** Start a private chat by user name (works without JS). */
    public function start(Request $request): void
    {
        $user = Chat::findByName(Auth::user(), $request->input('username'));
        if ($user === null) {
            $found = Chat::searchUsers(Auth::user(), $request->input('username'));
            $user = count($found) === 1 ? $found[0] : null;
        }
        if ($user === null) {
            Session::flash('error', t('chat.err_user_not_found'));
            redirect('/chat');
        }
        redirect('/chat/u' . (int) $user['id']);
    }

    public function createGroup(Request $request): void
    {
        try {
            $ids = array_map('intval', (array) ($_POST['members'] ?? []));
            // Logins or display names, separated by commas (or spaces when a part is not a name as a whole).
            foreach (preg_split('/,/', $request->input('usernames'), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $part) {
                $u = Chat::findByName(Auth::user(), $part);
                if ($u !== null) {
                    $ids[] = (int) $u['id'];
                    continue;
                }
                foreach (preg_split('/\s+/', trim($part), -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                    if (($u = Chat::findByName(Auth::user(), $word)) !== null) {
                        $ids[] = (int) $u['id'];
                    }
                }
            }
            $gid = Chat::createGroup(Auth::user(), $request->input('name'), $ids);
            redirect('/chat/g' . $gid);
        } catch (ChatException $e) {
            Session::flash('error', t('chat.err_' . $e->getMessage()));
            redirect('/chat');
        }
    }

    public function members(Request $request, string $c): void
    {
        $ch = Chat::channel($c);
        if ($ch === null || $ch['type'] !== 'group') {
            throw new HttpException(404);
        }
        $me = Auth::user();
        try {
            $op = $request->input('op');
            if ($op === 'leave') {
                Chat::removeMember($me, $ch['id'], (int) $me['id']);
                redirect('/chat');
            }
            $target = (int) $request->input('user');
            if ($op === 'add' && $target === 0) {
                $target = (int) (Chat::findByName($me, $request->input('username'))['id'] ?? 0);
                if ($target === 0) {
                    throw new ChatException('user_not_found');
                }
            }
            match ($op) {
                'add' => Chat::addMember($me, $ch['id'], $target),
                'remove' => Chat::removeMember($me, $ch['id'], $target),
                default => throw new ChatException('forbidden'),
            };
            Session::flash('success', t('admin.done'));
        } catch (ChatException $e) {
            Session::flash('error', t('chat.err_' . $e->getMessage()));
        }
        redirect('/chat/' . $c);
    }

    /** Attachment, only for people who can read the message. */
    public function file(Request $request, string $id): void
    {
        $a = ctype_digit($id) ? Chat::attachment(Auth::user(), (int) $id) : null;
        if ($a === null) {
            throw new HttpException(404);
        }
        $info = $a['image'] ? @getimagesize($a['path']) : false;
        $types = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png', IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp'];
        if ($info && isset($types[$info[2]])) {
            header('Content-Type: ' . $types[$info[2]]);
        } else {
            // Not a real image (old site allowed any file): never shown inline, only downloaded.
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . preg_replace('/[^\w.\-]/', '_', basename($a['path'])) . '"');
        }
        header('Content-Length: ' . filesize($a['path']));
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        header("Content-Security-Policy: default-src 'none'; sandbox");
        readfile($a['path']);
    }

    /** The reader has seen these messages: private and support ones get read marks, a group its read position. */
    private function seen(array $me, array $ch, array $messages): void
    {
        match ($ch['type']) {
            'user' => Chat::markRead($me, $ch['id']),
            'support' => Chat::markSupportRead($ch['id']),
            'group' => Chat::markGroupRead((int) $me['id'], $ch['id'], $messages ? (int) end($messages)['message_id'] : 0),
            default => null,
        };
    }

    /** GET /chat/email-off/{token}: the unsubscribe page (a button, so mail scanners opening the link change nothing). */
    public function emailOff(Request $request, string $token): void
    {
        $p = \Sam\Domain\ChatMail::byToken($token);
        if ($p === null) {
            throw new HttpException(404);
        }
        if ($request->method === 'POST') {
            \Sam\Domain\ChatMail::set((int) $p['user_id'], false);
            $p['enabled'] = 0;
        }
        render('chat/email_off', ['title' => t('chatmail.off_title'), 'p' => $p, 'token' => $token]);
    }

    /** @return array{0: array, 1: array} */
    private function open(array $me, string $c): array
    {
        $ch = Chat::channel($c);
        $access = $ch ? Chat::access($me, $ch) : null;
        if ($ch === null || !$access['read']) {
            throw new HttpException(404);
        }
        return [$ch, $access];
    }
}
