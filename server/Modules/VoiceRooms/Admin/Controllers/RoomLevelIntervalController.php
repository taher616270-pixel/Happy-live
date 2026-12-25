<?php

namespace Modules\VoiceRooms\Admin\Controllers;

use App\Admin\Controllers\MainController;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Modules\VoiceRooms\Admin\Controllers\Concerns\ChecksRoomPermissionKeys;
use Modules\VoiceRooms\Entities\RoomLevelRewardInterval;

/**
 * The intervals of room levels whose rewards a room owner wins (the room level rewards are the rooms'). The levels'
 * LevelIntervalController as it was at levels 17913cb, on the rooms' table: every interval there is a room one, so the type the levels'
 * shared table needed (receiver, sender, room) is not asked.
 */
class RoomLevelIntervalController extends MainController
{
    use ChecksRoomPermissionKeys;

    public const PERMISSIONS = [
        'browse' => 'voice_rooms.browse-level-intervals',
        'show' => 'voice_rooms.show-level-intervals',
        'create' => 'voice_rooms.create-level-intervals',
        'edit' => 'voice_rooms.edit-level-intervals',
        'delete' => 'voice_rooms.delete-level-intervals',
    ];

    public $permission_name = 'room-level-intervals';

    /** every write checks its voice_rooms.* key in the action itself (ChecksRoomPermissionKeys); "create-room-level-intervals" is no key on purpose */
    protected $skipResourceGuard = ['store', 'update', 'destroy'];

    protected function permissionKeys(): array
    {
        // the Gifts button of a row opens the interval's rewards: drawn for who may browse them
        return self::PERMISSIONS + ['browse-rewards' => RoomLevelRewardController::PERMISSIONS['browse']];
    }

    public function index(Content $content)
    {
        $this->gate('browse');

        return $content
            ->title(trans('Level Gifts'))
            ->body($this->grid());
    }

    public function show($id, Content $content)
    {
        $this->gate('show');

        return $content
            ->title(trans('Level Gifts'))
            ->body($this->detail($id));
    }

    public function edit($id, Content $content)
    {
        $this->gate('edit');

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

        return $this->form()->update($id);
    }

    public function destroy($id)
    {
        $this->gate('delete');

        return $this->form()->destroy($id);
    }

    protected function grid()
    {
        $grid = new Grid(new RoomLevelRewardInterval());

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('min', __('min'));
            });
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('max', __('max'));
            });
        });

        $grid->column('id', __('Id'));
        $grid->column('name', __('name'));
        $grid->column('min', __('min'));
        $grid->column('max', __('max'));

        if (! request()->filled('_export_') && $this->allows('browse-rewards')) {
            $rewards = admin_url('room-level-interval-rewards');
            $label = e(__('Gifts'));
            $grid->column(__('Procedures'))->display(function () use ($rewards, $label) {
                return "<a href='{$rewards}/" . (int) $this->id . "' class='pnl-btn pnl-btn--sm pnl-btn--secondary'>" . $label . ' </a>';
            });
        }

        $this->gateGrid($grid);

        return $grid;
    }

    protected function detail($id)
    {
        $show = new Show(RoomLevelRewardInterval::findOrFail($id));

        $show->field('id', __('id'));
        $show->field('name', __('name'));
        $show->field('min', __('min'));
        $show->field('max', __('max'));

        return $show;
    }

    protected function form()
    {
        $form = new Form(new RoomLevelRewardInterval());
        $this->disableFormTools($form);

        $form->text('name', __('name'));
        $form->number('min', __('min'));
        $form->number('max', __('max'));

        return $form;
    }
}
