<?php

namespace Modules\VoiceRooms\Admin\Controllers;

use App\Admin\Controllers\MainController;
use App\Admin\Grid\KitCell;
use App\Admin\Presenters\UserPresenter;
use App\Admin\Support\GridImage;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Modules\VoiceRooms\Entities\RoomReport;

/** The reports people filed in the voice rooms: read only, newest first. */
class RoomReportController extends MainController
{
    public const PERMISSION = 'voice_rooms.browse-room-reports';

    public $permission_name = 'room-reports';

    public function index(Content $content)
    {
        Permission::check(self::PERMISSION);

        return $content
            ->title(__('Room reports'))
            ->body($this->grid());
    }

    protected function grid()
    {
        $grid = new Grid(new RoomReport());
        $grid->model()->with(['reporter.profile:user_id,avatar', 'reportedUser.profile:user_id,avatar', 'room:id,room_name'])->orderByDesc('id');

        $grid->column('id', __('Id'));
        $grid->column('reporter_id', __('Reporter'))->display(fn () => app(UserPresenter::class)->adminUserCard($this->reporter));
        $grid->column('reported_user_id', __('Reported User'))->display(fn () => app(UserPresenter::class)->adminUserCard($this->reportedUser));
        $grid->column('room_id', __('Room'))->display(fn () => KitCell::trunc($this->room?->room_name ?? '', 30));
        $grid->column('type', __('Type'))->display(fn ($type) => KitCell::badge(__('room_report_type_' . $type), 'neutral'));
        $grid->column('details', __('Report details'))->display(fn ($details) => KitCell::trunc($details, 80));
        $grid->column('image', __('image'))->display(fn ($image) => GridImage::productPath($image, $this->id));
        $grid->column('created_at', __('Created at'))->display(fn ($at) => KitCell::when($this->created_at));

        $grid->paginate(20);
        $grid->disableCreateButton();
        $grid->disableExport();
        $grid->disableRowSelector();
        $grid->disableActions();
        $grid->filter(function ($filter) {
            $filter->disableIdFilter();
            $filter->equal('type', __('Type'))->select(collect(RoomReport::TYPES)->mapWithKeys(fn ($t) => [$t => __('room_report_type_' . $t)])->all());
            $filter->equal('reported_user_id', __('Reported User'));
        });

        return $grid;
    }
}
