<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use Modules\AgencyApp\Presenters\AgencyCardPresenter;
use App\Admin\Presenters\UserPresenter;
use Modules\AgencyApp\Entities\EarningPayoutTransaction;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;

use function request;
use App\Admin\Controllers\MainController;

/**
 * Admin Payments Log (admin/withdrawals-log) — renamed 2026-08-19 to separate
 * it from the Withdrawal Requests Log: this page is the archive of payouts an
 * ADMIN executed manually from the salary pages (earning_payout_transactions), while the
 * requests log is the in-app withdrawal queue archive (user_withdrawals).
 * type=0 rows are user payouts, type=1 rows are agency payouts.
 */
class EarningPayoutHistoryController extends MainController
{
    use HasResourceActions;

    public $permission_name = 'earning-payout-history';

    /**
     * Index interface.
     *
     * @return Content
     */
    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Admin Payments Log'))
            ->description(trans('Payments executed manually by admins from the earnings pages'))
            ->row($this->typeTabs())
            ->row($this->grid()));
    }

    /** Users / Agencies tabs over the same grid (earning_payout_transactions.type 0/1). */
    protected function typeTabs(): string
    {
        $type = (int) request('type', 0);
        $tabs = [
            0 => trans('Users'),
            1 => trans('Agencies'),
        ];

        $items = '';
        foreach ($tabs as $value => $label) {
            $active = $type === $value ? 'class="active"' : '';
            $url = admin_url('withdrawals-log') . '?type=' . $value;
            $items .= "<li {$active}><a href='{$url}'>{$label}</a></li>";
        }

        return "<ul class='nav nav-tabs' style='margin-bottom: 10px;'>{$items}</ul>";
    }

    protected function grid()
    {
        $type = (int) request('type', 0);

        $grid = new Grid(new EarningPayoutTransaction);
        $grid->model()->where('type', $type)->orderByDesc('id')
            ->with([
                'user.profile:id,user_id,avatar',
                'user.country',
                'user.senderLevel',
                'user.receiverLevel',
                'agency',
            ]);
        $grid->id(__('Id'));
        if ($type === 0) {

            $grid->column('name', __('user'))
                ->display(function () {

                    $user = $this->user;
                    if (! $user) {
                        return '';
                    }

                    return app(UserPresenter::class)->adminUserCard($user);
                });
        } else {
            $grid->column('name', __('Agency'))->display(function ($name) {
                $agency = $this->agency;
                if (! $agency) {
                    return '';
                }

                return app(AgencyCardPresenter::class)->adminAgencyData($agency);
            });
        }
        $grid->actions(function ($actions) {
            $actions->disableEdit();
            $actions->disableView();
        });

        $grid->amount()->display(function ($num) {
            if ($num > 0) {
                return "<span class='text-primary '>$num</span>";
            }
            $num *= -1;

            return "<span class='text-danger '>$num</span>";

        });
        $grid->disableExport();
        $grid->disableCreateButton();

        return $grid;
    }
}