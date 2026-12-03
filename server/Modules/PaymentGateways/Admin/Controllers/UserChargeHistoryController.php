<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Grid\KitCell;
use Carbon\Carbon;
use Modules\PaymentGateways\Admin\Support\GridCells;
use Modules\Wallet\Entities\Charge;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use App\Helpers\Common;
use App\Helpers\UserCommon;
use Encore\Admin\Layout\Content;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Controllers\AdminController;

class UserChargeHistoryController extends AdminController
{
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'user charge history';

    public function indexCharge(Content $content, $user_id)
    {
        // Coins + USD of every charge made to / by this user id, taken straight
        // from the URL. The controller extends the bare vendor AdminController,
        // so nothing above it checks anything: any authenticated staffer with
        // any one permission could read any user's charge ledger by editing the
        // id in the address bar.
        //
        // Three slugs are accepted because the screen has exactly two legitimate
        // entry points and they are gated differently: the Charge-to-user grid
        // (UsersChargeController, 'charge-to-user' + its history-switch) and the
        // Reset-balance grid, whose row button links here (browse-reset-user-earnings).
        // Requiring only one of them would lock out a real operator.
        if (
            !Admin::user()->can('*')
            && !Admin::user()->can('history-switch-charge-to-user')
            && !Admin::user()->can('browse-charge-to-user')
            && !Admin::user()->can('browse-reset-user-earnings')
        ) {
            abort(403, trans('admin.deny'));
        }

        if (!request()->has('scope')) {
            return redirect()->to(url()->current() . '?scope=charge-to');
        }
        return $content
            ->title(trans('user charge history'))
            ->row(function ($row) use ($user_id) {
                $row->column(12, $this->gridTabs()); // <-- Tab buttons
            })
            ->row(function ($row) use ($user_id) {
                $row->column(12, $this->customGrid($user_id));
            });
    }
    protected function gridTabs()
    {
        $scope = request('scope', 'charge-to');

        $html = \Illuminate\Support\Facades\Blade::render(
            '<x-panel.tabs :label="$label"><x-panel.tab href="?scope=charge-to" :active="$to">{{ $toLabel }}</x-panel.tab><x-panel.tab href="?scope=charge-from" :active="! $to">{{ $fromLabel }}</x-panel.tab></x-panel.tabs>',
            ['label' => __('Charges'), 'to' => $scope === 'charge-to', 'toLabel' => __('Charged to'), 'fromLabel' => __('Charged from')]
        );

        return $html;
    }


    protected function customGrid($userId)
    {
        $grid = new Grid(new Charge());
        $grid->disableRowSelector();

        $scope = request('scope');
        $model = $grid->model()->with(array_merge(\Modules\Wallet\Services\Charges\ChargePartyPresenter::chargerRelationsQuery(), ['returnCharge']));


        if ($scope === 'charge-to') {
            $model->where('charger_id', $userId)
                ->where('charger_type', 'user');
        } else {
            $model->where('user_id', $userId)
                ->where('user_type', 'user');
        }

        $model->orderByDesc('created_at');

        $grid->column('id', __('ID'));

        if ($scope === 'charge-to') {
            $grid->column('admin.name', __('receiver'))->display(function () {
                return UserChargeHistoryController::renderUserInfo(\Modules\Wallet\Services\Charges\ChargePartyPresenter::getReceiverInfo($this), $this->charger_type, $this->user_type);
            });
        } else {
            $grid->column('charger_id', __('charger'))->display(function () {
                return UserChargeHistoryController::renderUserInfo(\Modules\Wallet\Services\Charges\ChargePartyPresenter::getChargerInfo($this), $this->charger_type, $this->user_type);
            });
        }

        $grid->column('amount', __('Coins'))->display(function () {
            return UserChargeHistoryController::renderCoinColumn($this->amount);
        });

        $grid->column('usd', __('USD'))->display(function () {
            return UserChargeHistoryController::renderUsdColumn($this->usd);
        });



        $grid->column('created_at', __('charge date'));
        if ($scope === 'charge-to') {
            // The return action is retired (meow-live-backend#345, owner
            // decision: no chargeback feature at all). `return_charges` rows already on
            // the clients are history, so the column stays to say a charge was returned
            // in the past; there is nothing left here to return one from now.
            $grid->column('return', __('return'))->display(function () {
                return $this->returnCharge ? KitCell::badge('Returned', 'success') : KitCell::badge('-');
            });
        }

        $grid->tools(function (Grid\Tools $tools) {
            $tools->append(GridCells::button('/admin/user-charges', __('back'), null, 'primary'));
        });

        $grid->disableCreateButton();
        $grid->disableExport();
        $grid->disableActions();

        return $grid;
    }

    public static function renderUserInfo($userInfo, $chargerType, $userType)
    {
        if (empty($userInfo['name']) && empty($userInfo['uid'])) {
            return GridCells::note(__('Unknown'));
        }

        $defaultImage = asset("images/businessman-icon.jpg");
        $url = getImagePath($userInfo['image']) ?? $defaultImage;
        if (!isImageExists($url)) {
            $url = $defaultImage;
        }

        $translatedType = $userType === 'agency'
            ? __('Agency')
            : __('User');

        return GridCells::person((string) $userInfo['name'], 'UID: ' . $userInfo['uid'], $userInfo['url'] ?? null, $url) . ' ' . KitCell::badge($translatedType, 'success');
    }


    public static function renderCoinColumn($coin): string
    {
        return GridCells::amount(number_format($coin), \Modules\PaymentGateways\Admin\Support\GridCells::coinIcon());
    }

    public static function renderUsdColumn($usd): string
    {
        return GridCells::amount(number_format($usd, 2), asset('images/dollar.jpg'));
    }
}
