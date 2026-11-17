<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\Request;

/** Small display preferences kept in cookies (no account needed). */
final class PrefsController
{
    /** GET /prefs/groups?scope=shop|inventory&on=0|1&back=…: groups (sub-categories) on or off. */
    public function groups(Request $request): void
    {
        $scope = in_array($request->query('scope'), ['shop', 'inventory'], true) ? $request->query('scope') : 'shop';
        setcookie('sam_nogrp_' . $scope, $request->query('on') === '0' ? '1' : '', [
            'expires' => $request->query('on') === '0' ? time() + 365 * 86400 : time() - 3600,
            'path' => '/', 'secure' => $request->isSecure(), 'httponly' => true, 'samesite' => 'Lax',
        ]);
        $back = $request->query('back');
        redirect(preg_match('#^/(shop|inventory)(\?[\w=&%.\-+]*)?$#', $back) ? $back : '/' . $scope);
    }
}