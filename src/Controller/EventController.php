<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\Events;

/** Admin → Події: scheduled events (XP multiplier, shop discount, limited case) with start / end in the site time zone time. */
final class EventController
{
    public function admin(Request $request): void
    {
        $id = (int) $request->query('edit');
        render('admin/events', [
            'title' => t('event.admin_title'),
            'ready' => Events::ready(),
            'events' => Events::all(),
            'edit' => $id > 0 ? Events::find($id) : null,
            'form' => Session::pull('event_form'),
            'items' => \Sam\Core\Db::get()->all("SELECT id, name_key, rarity, is_visible_in_inventory FROM shop_items WHERE category <> 'test' ORDER BY id"),
        ]);
    }

    public function save(Request $request): void
    {
        $id = (int) $request->input('id');
        try {
            [$id, $bad] = Events::save($_POST, $id);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
                Session::put('event_form', $_POST); // the form comes back as it was sent (prizes are arrays)
                redirect('/admin/events' . ($id > 0 ? '?edit=' . $id : '?new=1'));
            }
            $e = Events::find($id);
            Audit::log('event_save', null, ['id' => $id, 'type' => $e['type'], 'title' => $e['title_uk'], 'from' => $e['starts_at'], 'to' => $e['ends_at'], 'on' => (int) $e['enabled'], 'params' => $e['params']]);
            Session::flash('success', t('event.saved'));
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/events');
    }

    public function delete(Request $request): void
    {
        $id = (int) $request->input('id');
        $deleted = Events::delete($id);
        Audit::log('event_delete', null, ['id' => $id, 'deleted' => $deleted]);
        Session::flash('success', t($deleted ? 'event.deleted' : 'event.switched_off'));
        redirect('/admin/events');
    }
}
