<?php
declare(strict_types=1);

namespace Sam\Controller;

use Sam\Core\Request;

/** Admin → Усі нагороди (Admin\AllRewards): every bonus mechanic, on / off, given in the last 7 days, link to its settings. */
final class AllRewardsController
{
    public function admin(Request $request): void
    {
        render('admin/all_rewards', ['title' => t('allrew.title')] + \Sam\Admin\AllRewards::overview(7));
    }
}
