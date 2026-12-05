<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Admin\Audit;
use Sam\Core\ErrorHandler;
use Sam\Core\Request;
use Sam\Core\Session;
use Sam\Domain\HeroPath;

/** Admin → Шлях героя (Domain\HeroPath): level steps and their rewards, on / off. */
final class HeroPathController
{
    public function admin(Request $request): void
    {
        $s = HeroPath::settings();
        if ($s['steps'] === [] && !$s['on']) { // first visit: the default levels, rewards still to fill in
            $s['steps'] = array_map(static fn ($l) => ['level' => $l, 'rewards' => []], HeroPath::DEFAULT_LEVELS);
        }
        render('admin/hero_path', ['title' => t('hero.admin_title'), 's' => $s, 'given' => HeroPath::given(), 'ready' => HeroPath::ready()]);
    }

    public function adminSave(Request $request): void
    {
        try {
            $bad = HeroPath::save($_POST);
            if ($bad) {
                Session::flash('error', t('admin.fields_bad', ['fields' => implode(', ', array_slice($bad, 0, 10))]));
            } else {
                Audit::log('hero_path', null, HeroPath::settings());
                Session::flash('success', t('admin.done'));
            }
        } catch (\Throwable $e) {
            ErrorHandler::log($e);
            Session::flash('error', t('admin.action_failed', ['error' => mb_substr($e->getMessage(), 0, 300)]));
        }
        redirect('/admin/hero-path');
    }
}
