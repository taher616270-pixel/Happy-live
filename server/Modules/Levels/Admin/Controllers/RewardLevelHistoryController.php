<?php

namespace Modules\Levels\Admin\Controllers;


use Encore\Admin\Grid;
use Encore\Admin\Widgets\Table;
use App\Admin\Presenters\UserPresenter;
use App\Admin\Controllers\MainController;
use Encore\Admin\Layout\Content;
use Modules\Levels\Entities\WinnerLevelInterval;

class RewardLevelHistoryController extends MainController
{
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'WinnerLevelInterval';
    public $permission_name = 'level-rewards-history';


    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Level Rewards History'))
            ->body($this->grid()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new WinnerLevelInterval());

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
                    $query->whereDate('created_at', $date);
                }, __('Created At'))->date();
            });
        });

        $grid->model()
            ->selectRaw('
                MIN(id) as id,
                user_id,
                level_interval_id,
                user_level,
                min,
                max,
                 MIN(created_at) as created_at
            ')

            ->with([
                'user',
                'user.senderLevel',
                'user.receiverLevel',
                'user.profile',
                'user.country',
                'levelInterval',
            ])->whereHas('levelInterval', function ($query) {
                $query->where('type', 3);
            })->groupBy('user_id', 'level_interval_id', 'user_level', 'min', 'max');
        $grid->column('id', __('Id'));
        $grid->column('country_account', __('user'))->display(function ($name) {


            $user = $this->user;
            if (!$user) {
                return __('No User');
            }
            return app(UserPresenter::class)->adminUserCard($user);
        });

        $grid->column('members', __('Rewards'))->display(function () {
            $url = url('admin/winner-level-intervals-rewards/' . (int) $this->user_id . '/' . (int) $this->level_interval_id);

            return '<a class="pnl-btn pnl-btn--sm pnl-btn--primary" href="' . e($url) . '">' . e(__('View Rewards')) . '</a>';
        });

        $grid->column('user_level', __('level'));
        $grid->column('created_at', __('Created at'));
        $grid->disableRowSelector();
        $grid->disableExport();
        $grid->disableActions();
        $grid->disableCreateButton();
        return $grid;
    }







    /**
     * The reward-target relations the owning features registered on RewardLevelInterval; one nobody registered is not loaded
     * (a base without that feature has no such target to show).
     *
     * @param  list<string>  $relations
     * @return list<string>
     */
    private function rewardRelations(string $prefix, array $relations): array
    {
        return array_values(array_map(
            fn ($relation) => $prefix . $relation,
            array_filter($relations, fn ($relation) => \Modules\Levels\Entities\RewardLevelInterval::hasTargetRelation($relation))
        ));
    }

    public function getRewards($user_id, $level_interval_id, Content $content)
    {
        $models = WinnerLevelInterval::with($this->rewardRelations('rewardLevelInterval.', ['ware', 'vip']))
            ->where('user_id', $user_id)
            ->where('level_interval_id', $level_interval_id)
            ->get();

        $members = $models->map(function ($member) {

            $gift = '';
            $path = '';

            switch ($member->type) {

                case 'ware':
                    $gift = $member->rewardLevelInterval?->ware?->name ?? '';
                    $path = $member->rewardLevelInterval?->ware?->img2
                        ?? $member->rewardLevelInterval?->ware?->show_img
                        ?? '';
                    break;

                case 'vip':
                    $gift = $member->rewardLevelInterval?->vip?->name ?? '';
                    $path = $member->rewardLevelInterval?->vip?->img ?? '';
                    break;

                case 'coins':
                    $gift = $member->rewardLevelInterval?->target;
                    $path = 'coin.png';
                    break;
            }

            $defaultImage = asset('images/reward.jpg');
            $url = getImagePath($path) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            $image = \App\Admin\Support\GridImage::product($url, $member->id);

            return [
                'id'     => $member->id,
                'type'   => e($member->type),
                'gift'   => e($gift),
                'image'  => $image,
                'expire' => $member->rewardLevelInterval?->expire,
            ];
        });

        $table = new Table(
            ['ID', __('type'), __('Reward'), __('image'), __('expire')],
            $members->toArray()
        );

        return $content
            ->title(__('Rewards'))
            ->body($table);
    }
}
