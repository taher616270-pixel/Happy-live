<?php

namespace Modules\PaymentGateways\Admin\Controllers\ChargerControllers;

use App\Http\Controllers\Controller;
use Modules\Wallet\Entities\Charge;
use Encore\Admin\Layout\Content;
use App\Admin\Widgets\InfoBox;
use Illuminate\Support\Facades\Auth;

class HomeController extends Controller
{
    public function infoBox(Content $content)
    {
        $content->title(__('Info box'));
        $content->row(function ($row) {
            $balance = @Auth::user ()->di;
            $charges = Charge::query ()->where ('charger_type','dash')->where ('charger_id',@Auth::user ()->id)->count ();

            $row->column(3, new InfoBox(__('balance'), 'dollar', 'aqua', route (config('admin.route.prefix').'.charger.home'), $balance));
            $row->column(3, new InfoBox(__('Charges'), 'wechat', 'green', route (config('admin.route.prefix').'.charger.charges'), $charges));
        });
        return $content;
    }

}
