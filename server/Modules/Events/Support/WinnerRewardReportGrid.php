<?php

namespace Modules\Events\Support;

use App\Admin\Presenters\UserPresenter;
use Closure;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Modules\Events\Entities\WinnerReward;

/**
 * The prize report of the events kept in the events feature's own prize table (WinnerReward): the weekly star's tab of the event
 * reports screen. Each add-on registers its tab (EventReportTabs) with the grid of its kind.
 */
class WinnerRewardReportGrid
{
    /** the permission name is the screen's (EventReportController::$permission_name) */
    public function weeklyStar(string $permission_name): Grid
    {
        return $this->grid($permission_name, __('Gifts'), fn ($query) => $query->where('type', 'weekly_star')->orWhere('type', null));
    }

    /** @param Closure(mixed): mixed $scope narrows the prize rows to the kind of event the tab is for */
    private function grid(string $permission_name, string $giftsLabel, Closure $scope): Grid
    {
        $grid = new Grid(new WinnerReward());
        $scope($grid->model()->with([
            'winner',
            'winner.profile',
            'winner.country',
            'winner.senderLevel',
            'winner.receiverLevel',
            'reward',
            'reward.vip:id,name,img',
            'reward.ware:id,name,img2,show_img',
        ]));
        $grid->column('id', __('ID'));

        $grid->column('nameWinner', __('winner'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->winner);
        });

        $grid->column('reward.level', __('level'));
        $grid->column('reward.type', __('type'));
        $grid->column($giftsLabel)->display(fn () => $this->reward ? e((string) (EventPrizes::label($this->reward)['name'] ?? '')) : null);
        $grid->column('image', __('image'))->display(fn () => \App\Admin\Support\GridImage::product(EventPrizes::url($this->reward ? EventPrizes::image($this->reward) : EventPrizes::coinPicture()), $this->id));
        if (Admin::user()->can('return-switch-' . $permission_name) || Admin::user()->can('*')) {
            $grid->column(__('return'))->display(function () {
                return (new \Modules\Events\Http\Actions\EventReportAction($this->id, 'weekly'))->render();
            });
        }

        return $grid;
    }
}
