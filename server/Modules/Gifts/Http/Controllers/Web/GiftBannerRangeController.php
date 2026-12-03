<?php

namespace Modules\Gifts\Http\Controllers\Web;

use App\Admin\Controllers\MainController;
use App\Admin\Support\GridImage;
use App\Admin\Support\MediaTypeForm;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Modules\AnimatedMedia\Support\AnimatedMedia;
use Modules\Gifts\Entities\GiftBannerRange;

/**
 * "Gift banner ranges" (owner 2026-11-11): the strip a costly gift draws depends on the coins it is worth. One row per range, the strip to
 * draw (a picture or an animation), and whether it is on. The strip of a gift worth nothing a range holds is the default one, set in Gift
 * Settings; the strip of a VIP sender is the one his level carries (GiftBannerLook gives the order).
 *
 * The permissions are the feature's own (`gifts.<verb>-banner-ranges`), so there is no resource-prefixed slug: every action checks its own
 * explicitly (EnforceResourcePermission skips an empty name, the same shape as the agencies' target settings).
 */
class GiftBannerRangeController extends MainController
{
    public $permission_name = '';

    /** the same ceiling every coin value has (owner rule 2026-11-16) */
    public const CEILING = 9000000000000000;

    /** the one strip type the app draws (the avatars and the price are drawn into it by name) */
    public const TYPE = \Modules\Gifts\Support\GiftBannerLook::TYPE;

    private static function key(string $verb): string
    {
        return 'gifts.' . $verb . '-banner-ranges';
    }

    private static function can(string $verb): bool
    {
        return Admin::user()->can('*') || Admin::user()->can(self::key($verb));
    }

    public function index(Content $content)
    {
        Permission::check(self::key('browse'));

        return $content->title(__('Gift banner ranges'))->description(trans('admin.list'))->body($this->grid());
    }

    public function create(Content $content)
    {
        Permission::check(self::key('create'));

        return $content->title(__('Gift banner ranges'))->description(trans('admin.create'))->body($this->form());
    }

    public function edit($id, Content $content)
    {
        Permission::check(self::key('edit'));

        return $content->title(__('Gift banner ranges'))->description(trans('admin.edit'))->body($this->form()->edit($id));
    }

    public function store()
    {
        Permission::check(self::key('create'));

        return $this->form()->store();
    }

    public function update($id)
    {
        Permission::check(self::key('edit'));

        return $this->form()->update($id);
    }

    public function destroy($id)
    {
        Permission::check(self::key('delete'));

        return $this->form()->destroy($id);
    }

    /** there is no detail page: the grid shows every field of a range */
    public function show($id, Content $content)
    {
        Permission::check(self::key('browse'));

        return redirect(admin_url('gift-banner-ranges'));
    }

    protected function grid()
    {
        $grid = new Grid(new GiftBannerRange());
        $grid->model()->orderBy('min_coins');

        $grid->column('id', __('Id'))->width(50);
        $grid->column('min_coins', __('From (coins)'))->display(fn ($v) => number_format((int) $v));
        $grid->column('max_coins', __('To (coins)'))->display(fn ($v) => $v === null ? e(__('and above')) : number_format((int) $v));
        if (! request()->filled('_export_')) {
            $grid->column('banner_image', __('Banner'))->display(function ($path) {
                $url = getImagePath($path) ?? asset('images/image.png');

                return GridImage::product($url, 'giftbanner' . $this->id);
            });
        }
        $grid->column('status', __('Status'))->display(fn ($v) => e($v ? __('On') : __('Off')));

        $grid->disableExport();
        $grid->disableRowSelector();
        if (! self::can('create')) {
            $grid->disableCreateButton();
        }
        // read here: inside the closure `self` is the actions column's class (the grid calls it bound to that object)
        $canEdit = self::can('edit');
        $canDelete = self::can('delete');
        $grid->actions(function ($actions) use ($canEdit, $canDelete) {
            $actions->disableView();
            if (! $canEdit) {
                $actions->disableEdit();
            }
            if (! $canDelete) {
                $actions->disableDelete();
            }
        });

        return $grid;
    }

    protected function form()
    {
        $form = new Form(new GiftBannerRange());

        $form->number('min_coins', __('From (coins)'))->rules('required|integer|min:0|max:' . self::CEILING)
            ->help(__('The costly gift is worth at least this many coins for this banner to draw.'));
        $form->number('max_coins', __('To (coins)'))->rules('nullable|integer|min:0|max:' . self::CEILING)
            ->help(__('Leave empty for "and above": only the last range can.'));
        $form->file('banner_image', __('Banner'))->required()
            ->help(__('The strip drawn across the app for a gift in this range.'));
        // the app draws the avatars and the price into the strip by name, which only an SVGA strip carries: no other type is offered
        $form->select('image_type', __('Banner type'))->options(AnimatedMedia::formOptions([self::TYPE]))->default(self::TYPE)->required();
        MediaTypeForm::autoDetect(['banner_image' => 'image_type']);
        $form->switch('status', __('Status'))->default(1);

        $editing = ($id = request()->route('gift_banner_range')) ? (int) $id : null;

        $form->saving(function (Form $form) use ($editing) {
            $min = (int) $form->min_coins;
            $max = trim((string) $form->max_coins) === '' ? null : (int) $form->max_coins;
            $form->input('max_coins', $max);

            if ($max !== null && $max < $min) {
                admin_error(__('"To" must not be below "From".'));

                return back()->withInput();
            }
            $on = in_array($form->status, ['on', 1, '1', true], true);
            if ($on && GiftBannerRange::overlaps($min, $max, $editing)) {
                admin_error(__('Another active range already covers some of these coins: a gift must fall in one range only.'));

                return back()->withInput();
            }

            $type = MediaTypeForm::resolveOnSaving($form, 'banner_image', 'image_type') ?? $form->input('image_type');
            if ($type !== self::TYPE) {
                admin_error(__('Only an SVGA banner can be drawn for now.'));

                return back()->withInput();
            }
        });

        return $form;
    }
}
