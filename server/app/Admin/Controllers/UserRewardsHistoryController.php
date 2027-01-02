<?php

namespace App\Admin\Controllers;

use App\Admin\Presenters\UserPresenter;
use App\Models\RewardGrant;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;

/**
 * سجل مكافآت المستخدمين — the user rewards history: every prize the reward
 * engine actually gave (the `reward_grants` ledger), newest first, with the
 * user card, the prize type, its picture and the day it was given, as the
 * rewards feature's own picture shows. Read-only: a history is never
 * created, edited or deleted from the panel.
 */
class UserRewardsHistoryController extends MainController
{
    protected $title = 'User Rewards History';

    public $permission_name = 'user-rewards-history';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('User Rewards History'))
            ->body($this->grid()));
    }

    protected function grid()
    {
        $grid = new Grid(new RewardGrant());

        $grid->model()
            ->with(['user', 'user.senderLevel', 'user.receiverLevel', 'user.profile', 'user.country'])
            ->orderBy('id', 'DESC');

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();
            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $query->whereHas('user', function ($q) {
                        $q->where('name', 'like', "%{$this->input}%");
                    });
                }, __('username'))->placeholder(__('search for host by username'));
            });
            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $date = \App\Helpers\UserCommon::arabicToEnglishNumbers($this->input);
                    $query->whereDate('granted_at', $date);
                }, __('Created At'))->date();
            });
        });

        $grid->column('id', __('Id'));
        $grid->column('country_account', __('user'))->display(function () {
            if (! $this->user) {
                return __('No User');
            }

            return app(UserPresenter::class)->adminUserCard($this->user);
        });
        $grid->column('kind', __('type'))->display(fn ($kind) => e((string) $kind));
        $grid->column('reward', __('Reward'))->display(function () {
            $label = null;
            try {
                $label = app(\App\Rewards\Rewards::class)->label((string) $this->kind, (string) $this->target, app()->getLocale());
            } catch (\Throwable) {
                $label = null;   // the kind's feature is gone: the row still lists, by its target
            }
            $name = $label['name'] ?? (string) $this->target;
            $image = $label['image'] ?? null;
            if ($this->kind === 'coins' && ($image === null || $image === '')) {
                $image = 'coin.png';
            }
            $url = $image ? (getImagePath($image) ?? asset('images/reward.jpg')) : asset('images/reward.jpg');
            if (! isImageExists($url)) {
                $url = asset('images/reward.jpg');
            }
            $img = \App\Admin\Support\GridImage::product($url, $this->id);
            $days = $this->duration_days ? ' · ' . (int) $this->duration_days . ' ' . __('days') : '';

            return $img . '<div>' . e((string) $name) . e($days) . '</div>';
        });
        $grid->column('surface', __('surface'));
        $grid->column('granted_at', __('Created at'))->display(fn ($at) => '<bdi dir="ltr">' . e((string) $at) . '</bdi>');

        $grid->disableRowSelector();
        $grid->disableExport();
        $grid->disableActions();
        $grid->disableCreateButton();

        return $grid;
    }
}
