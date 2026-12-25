<?php

namespace Modules\VoiceRooms\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Admin\Support\GridImage;
use App\Support\FeatureCalls;
use App\Support\Rewards\RewardPickers;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Illuminate\Support\Facades\Validator;
use Modules\VoiceRooms\Admin\Controllers\Concerns\ChecksRoomPermissionKeys;
use Modules\VoiceRooms\Entities\RoomLevelReward;

/**
 * The rewards of one interval of room levels (admin/room-level-interval-rewards/{interval_id}): coins, a VIP level, a store ware or a custom
 * medal, what PayRoomLevelRewards gives the owner. The levels' RewardLevelIntervalController as it was at levels 17913cb, on the rooms'
 * table; the name and picture of a ware or a VIP level come from the reward port (the levels read them through relations their owners
 * registered on the levels' model).
 */
class RoomLevelRewardController extends MainController
{
    use ChecksRoomPermissionKeys;

    public const PERMISSIONS = [
        'browse' => 'voice_rooms.browse-level-rewards',
        'show' => 'voice_rooms.show-level-rewards',
        'create' => 'voice_rooms.create-level-rewards',
        'edit' => 'voice_rooms.edit-level-rewards',
        'delete' => 'voice_rooms.delete-level-rewards',
    ];

    public $permission_name = 'room-level-rewards';

    /** every write checks its voice_rooms.* key in the action itself (ChecksRoomPermissionKeys); "create-room-level-rewards" is no key on purpose */
    protected $skipResourceGuard = ['store', 'update', 'destroy'];

    protected function permissionKeys(): array
    {
        return self::PERMISSIONS;
    }

    public function index(Content $content)
    {
        $this->gate('browse');

        return $content
            ->title(trans('Level Gifts'))
            ->body($this->grid());
    }

    // the url is room-level-interval-rewards/{interval_id}/{id}: the first route parameter is the interval's, the reward is `id`

    public function show($id, Content $content)
    {
        $this->gate('show');
        $id = request()->route('id');

        return $content
            ->title(trans('Level Gifts'))
            ->body($this->detail($id));
    }

    public function edit($id, Content $content)
    {
        $this->gate('edit');
        $id = request()->route('id');

        return $content
            ->title(trans('Level Gifts'))
            ->body($this->form()->edit($id));
    }

    public function create(Content $content)
    {
        $this->gate('create');

        return $content
            ->title(trans('Level Gifts'))
            ->body($this->form());
    }

    public function store()
    {
        $this->gate('create');

        return $this->form()->store();
    }

    public function update($id)
    {
        $this->gate('edit');

        return $this->form()->update(request()->route('id'));
    }

    public function destroy($id)
    {
        $this->gate('delete');

        return $this->form()->destroy(request()->route('id'));
    }

    protected function grid()
    {
        $grid = new Grid(new RoomLevelReward());

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('type', __('type'))->select([
                    'vip' => __('vip'),
                    'coins' => __('coins'),
                    'achievement' => __('achievement'),
                    'ware' => __('ware'),
                ]);
            });
        });
        $grid->model()->where('interval_id', request('interval_id'));
        $grid->column('id', __('Id'));
        $grid->column('type', __('Type'));
        $grid->column('gift_id', __('Gifts'))->display(function () {
            return $this->label()['name'] ?? '';
        });
        $grid->column('image', __('image'))->display(function () {
            return GridImage::product(getImagePath($this->label()['image'] ?? ''), $this->id);
        });

        $grid->tools(function (Grid\Tools $tools) {
            $tools->append('<a href="' . e(admin_url('room-level-intervals')) . '" class="pnl-btn pnl-btn--sm pnl-btn--primary"><i class="fa fa-go"></i>&nbsp;&nbsp;' . e(__('back')) . '</a>');
        });
        $this->gateGrid($grid);

        return $grid;
    }

    protected function detail($id)
    {
        $show = new Show(RoomLevelReward::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('type', __('Type'));
        $show->field('target', __('Target'));

        return $show;
    }

    protected function form()
    {
        $form = new Form(new RoomLevelReward());
        $form->html('<div class="full-column-width">');
        $form->hidden('interval_id')->value(request('interval_id'));

        // The types on offer are the ones a feature registered a picker for (a base without the store has no ware); coins are paid by the wallet, so they are on offer only while it answers.
        $pickers = app(RewardPickers::class)->all();
        $options = array_filter(
            ['ware' => __('ware'), 'vip' => __('vip'), 'coins' => __('coins'), 'achievement' => __('achievement')],
            fn ($label, $type) => $type === 'coins' ? FeatureCalls::has('wallet.credit_coins') : isset($pickers[$type]),
            ARRAY_FILTER_USE_BOTH
        );
        $select = $form->select('type', __('Gift type'))->options($options);
        foreach ($pickers as $type => $picker) {
            if (isset($options[$type])) {
                $select->when($type, function () use ($form, $picker) {
                    $form->belongsTo($picker['field'], $picker['selectable'], trans($picker['label']));
                });
            }
        }
        $select->when('coins', function () use ($form) {
            $form->number('target3', __('coins'));
        })
            ->rules('required');
        // ONE field for every type that has it: inside each when() it was posted once per type and the last copy won. With none of these types on offer there is no branch
        $withDuration = array_values(array_intersect(['ware', 'vip', 'achievement'], array_keys($options)));
        if ($withDuration !== []) {
            $select->when('in', $withDuration, function () use ($form) {
                $form->duration('expire', __('expire'));
            });
        }
        $form->html('</div>');

        $form->saving(function (Form $form) {
            $errors = [];

            // an edit that does not post the type keeps the reward's own (and the target is still read from its field)
            switch ($form->type ?? $form->model()?->type) {
                case 'ware':
                    if (! $form->target1) $errors[] = __('wares') . ' ' . __('is required');
                    if (empty($form->expire) || ! is_numeric($form->expire)) $errors[] = __('expire') . ' ' . __('is required and must be numeric');
                    break;
                case 'vip':
                    if (! $form->target2) $errors[] = __('vips') . ' ' . __('is required');
                    if (empty($form->expire) || ! is_numeric($form->expire)) $errors[] = __('expire') . ' ' . __('is required and must be numeric');
                    break;
                case 'coins':
                    // money: a whole number of coins, at least one (no negative, zero or fraction reaches the owner's wallet)
                    if (Validator::make(['coins' => $form->target3], ['coins' => 'required|integer|min:1'])->fails()) $errors[] = __('coins') . ' ' . __('is required and must be numeric');
                    $form->expire = null;
                    break;
                case 'achievement':
                    if (! $form->target4) $errors[] = __('custom_achievement') . ' ' . __('is required');
                    if (empty($form->expire) || ! is_numeric($form->expire)) $errors[] = __('expire') . ' ' . __('is required and must be numeric');
                    break;
            }

            if (count($errors)) {
                admin_error(__('Validation error'), implode('<br>', $errors));

                return back();
            }
        });
        $form->tools(function (Form\Tools $tools) {
            $tools->append('<a href="' . e(admin_url('room-level-interval-rewards/' . (int) request('interval_id'))) . '" class="pnl-btn pnl-btn--sm pnl-btn--primary"><i class="fa fa-go"></i>&nbsp;&nbsp;' . e(__('back')) . '</a>');
            if (request()->is('*edit*')) {
                $tools->disableDelete();
            }
        });

        return $form;
    }
}
