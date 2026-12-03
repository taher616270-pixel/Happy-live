<?php

namespace Modules\VoiceRooms\Admin\Controllers;


use Encore\Admin\Auth\Permission;
use Modules\VoiceRooms\Entities\RoomLevelTier;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Encore\Admin\Layout\Content;
use App\Admin\Controllers\MainController;


/**
 * "Room Levels" admin page (uri room-levels, formerly room-vips).
 *
 * The shared `level_tiers` ladder store is keyed by `type` — this page only
 * manages type=4, through the rooms' own RoomLevelTier entity. Full map (verified against the live demo DB 2026-08-19):
 *   type=1  user RECEIVER levels "Charisma/broadcaster" (VipController Level
 *           List tab Appreceived + vips-receiver)
 *   type=2  user SENDER levels "Wealth/honor" (VipController default tab
 *           Appsender)
 *   type=3  CP levels (VipController::cpIndex, uri vips-cp)
 *   type=4  ROOM levels — THIS controller (and VipController::roomIndex)
 *   type=5  charge levels (ChargeVipController, uri charge-vips)
 *
 * NOT in this table: the paid VIP product lives in `ovips` (OVip model, uri
 * ovip) and `wares` get_type=1 (WareVipController, uri wares-vips).
 *
 * permission_name stays 'room-vip' on purpose: the admin_permissions slugs
 * (browse-room-vip etc.) are internal tokens, same no-rename policy as the
 * 2026-08-18 entity-naming pass.
 */
class RoomVipController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    /**
     * Title for current resource.
     *
     * @var string
     */


    public $permission_name = 'room-vip';
    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Room Levels'))
            ->body($this->grid()));
    }

    /**
     * Show interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function show($id, Content $content)
    {
        return parent::show($id, $content
            ->title(trans('Room Levels'))
            ->body($this->detail($id)));
    }

    /**
     * Edit interface.
     *
     * @param mixed $id
     * @param Content $content
     * @return Content
     */
    public function edit($id, Content $content)
    {
        return parent::edit($id, $content
            ->title(trans('Room Levels'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('Room Levels'))
            ->body($this->form()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new RoomLevelTier());
        $grid->model()->orderBy('exp');

        $grid->quickSearch();
        $grid->column('id', __('Id'));
        $grid->column('name', __('Name'));
        $grid->column('level', __('Level'))->editable();
        $grid->column('exp', __('Exp'))->display(function ($column, Grid\Column $value) {
            $value = $value->getOriginal();
            return number_format($value);
        })->editable();
        //        $grid->column('di', __('Diamonds'));
        //        $grid->column('co', __('Coins'));
        $grid->column('img', __('Image'))->display(function ($path) {
            return \App\Admin\Support\GridImage::productPath($path, $this->id);
        });
        $this->extendGrid($grid);
        $grid->disableExport();
        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(RoomLevelTier::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('type', __('Type'))->number();
        $show->field('level', __('Level'))->number();
        $show->field('exp', __('Exp'))->number();
        //        $show->field('di', __('Diamonds'))->number ();
        //        $show->field('co', __('Coins'))->number ();
        $show->field('img', __('Image'))->image();
        //        $show->field('created_at', __('Created at'));
        //        $show->field('updated_at', __('Updated at'));
        $this->extendShow($show);
        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new RoomLevelTier());
        $this->disableFormTools($form);


        $form->hidden('type')->value(4);
        $form->number('level', __('Level'))->required();
        $form->number('exp', __('Exp'))->help(__('sender: 1 coin = 1 exp -- receiver: 1 coin = 1 exp'));
        $rowId = request()->route()?->parameter('room_level') ?? request()->route()?->parameter('id');
        \App\Support\I18n\SingleLanguageField::text($form, 'level_tiers', 'name', __('Name'), ctype_digit((string) $rowId) ? (int) $rowId : null, ['nullable', 'string', 'max:191']);
        //        $form->number('di', __('Diamonds'));
        //        $form->number('co', __('Coins'));
        $form->image('img', __('Image'));

        return $form;
    }
}
