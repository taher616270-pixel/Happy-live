<?php

namespace Modules\VoiceRooms\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Admin\Presenters\UserPresenter;
use App\Admin\Support\GridImage;
use App\Models\User;
use App\Support\KnownRelations;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Widgets\Table;
use Modules\VoiceRooms\Admin\Controllers\Concerns\ChecksRoomPermissionKeys;
use Modules\VoiceRooms\Entities\RoomLevelRewardWinner;

/**
 * Who won the rewards of which interval of room levels (admin/room-level-winners), one line per owner and interval, and what each was
 * given (admin/room-level-winners-rewards/{user_id}/{interval_id}). The levels' RewardLevelHistoryController as it was at levels 17913cb,
 * on the rooms' table: every row there is a room one. Read only.
 */
class RoomLevelRewardHistoryController extends MainController
{
    use ChecksRoomPermissionKeys;

    public const PERMISSIONS = [
        'browse' => 'voice_rooms.browse-level-winners',
    ];

    public $permission_name = 'room-level-winners';

    protected function permissionKeys(): array
    {
        return self::PERMISSIONS;
    }

    public function index(Content $content)
    {
        $this->gate('browse');

        return $content
            ->title(trans('room level history'))
            ->body($this->grid());
    }

    protected function grid()
    {
        $grid = new Grid(new RoomLevelRewardWinner());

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
                interval_id,
                user_level,
                min,
                max,
                MIN(created_at) as created_at
            ')
            // the senderLevel / receiverLevel relations are the levels feature's: a server without it has neither
            ->with(array_merge(['user', 'user.profile', 'user.country', 'interval'], array_map(
                fn (string $relation) => 'user.' . $relation,
                KnownRelations::of(User::class, ['senderLevel', 'receiverLevel'])
            )))
            ->groupBy('user_id', 'interval_id', 'user_level', 'min', 'max');
        $grid->column('id', __('Id'));
        $grid->column('country_account', __('user'))->display(function () {
            $user = $this->user;
            if (! $user) {
                return __('No User');
            }

            return app(UserPresenter::class)->adminUserCard($user);
        });

        $rewards = admin_url('room-level-winners-rewards');
        $label = e(__('View Rewards'));
        $grid->column('members', __('Rewards'))->display(function () use ($rewards, $label) {
            return '<a class="pnl-btn pnl-btn--sm pnl-btn--primary" href="' . e($rewards . '/' . (int) $this->user_id . '/' . (int) $this->interval_id) . '">' . $label . '</a>';
        });

        $grid->column('user_level', __('level'));
        $grid->column('created_at', __('Created at'));
        $grid->disableRowSelector();
        $grid->disableExport();
        $grid->disableActions();
        $grid->disableCreateButton();

        return $grid;
    }

    public function getRewards($user_id, $interval_id, Content $content)
    {
        $this->gate('browse');

        $members = RoomLevelRewardWinner::query()->with('reward')
            ->where('user_id', (int) $user_id)
            ->where('interval_id', (int) $interval_id)
            ->get()
            ->map(function (RoomLevelRewardWinner $member) {
                // a winner whose reward is gone has none (reward_id null): his line stays, with no name and the default picture
                $label = $member->reward?->label() ?? [];

                // the levels' picture (images/reward.jpg), shipped by the rooms under their own name: it is there without the levels
                $defaultImage = asset('images/room-level-reward.jpg');
                $url = getImagePath($label['image'] ?? '') ?? $defaultImage;
                if (! isImageExists($url)) {
                    $url = $defaultImage;
                }

                return [
                    'id' => $member->id,
                    'type' => e($member->type),
                    'gift' => e($label['name'] ?? ''),
                    'image' => GridImage::product($url, $member->id),
                    'expire' => $member->reward?->expire,
                ];
            });

        $table = new Table(
            ['ID', __('type'), __('gift'), __('image'), __('expire')],
            $members->toArray()
        );

        return $content
            ->title(__('Rewards'))
            ->body($table);
    }
}
