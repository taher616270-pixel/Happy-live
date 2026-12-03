<?php

namespace Modules\Wallet\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Layout\Content;
use Modules\Wallet\Support\AppProfit\AppProfitReport;

/**
 * App Earnings: the one page the app owner reads to know what came in, what went out, what is left over and what is still owed to people,
 * and which feature made or lost coins. Read-only: it reports figures that already exist and moves no money (AppProfitReport reads them).
 */
class AppEarnedController extends MainController
{
    public $permission_name = 'app-earned';

    public function index(Content $content)
    {
        return $content
            ->title(__('wallet::admin.app_profit'))
            ->description(__('wallet::admin.app_profit_desc'))
            ->body(view('wallet::reports.app_profit', ['report' => AppProfitReport::build(now())]));
    }
}
