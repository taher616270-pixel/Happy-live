<?php

namespace Modules\Vip\Http\Controllers\web;

use App\Models\Config;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Admin\Selectables\Privileges;
use Encore\Admin\Facades\Admin;
use Illuminate\Validation\Rule;
use Encore\Admin\Layout\Content;
use Encore\Admin\Auth\Permission;
use Modules\Vip\Services\VipPrivilegeFormService;
use App\Admin\Controllers\MainController;
use Encore\Admin\Controllers\HasResourceActions;


class OVipController extends MainController
{
    use HasResourceActions;
    public $permission_name = 'VIPs';
    public $permission_setting = 'ovip-settings';


    public $hiddenColumns = [];
    public function __construct()
    {
        $this->middleware(\Modules\Vip\Http\Middleware\CheckVipFeatureEnabled::class);
    }

    public function vipSettings(Content $content)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('browse-' . $this->permission_setting);
        }

        $config = Config::pluck('value', 'name')->toArray();
        $config['enable_vip_auto'] = true;
        return $content->title(trans('VIP Settings'))->view('vip::vip_settings', compact('config'));
    }

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('VIP Levels'))
            ->row(function ($row) {
                $row->column(12, $this->grid());
            }));
    }

    public function show($id, Content $content)
    {
        $oVip = OVip::findOrFail($id);
        return parent::show($id, $content->title(__('OVip'))->view('vip::ovip_profile', compact('oVip')));
    }

    /**
     * The ware a VIP level carries for one privilege type, as the VIP profile page shows it (GET admin/gift-ovip). It was a method of
     * the store's MallController: it reads the VIP ware rows, not the store.
     *
     * Admin-only: the page is reached through show(), which MainController gates on show-VIPs; the XHR behind it was gated on nothing, so
     * any admin holding one unrelated permission could read it. Same slug as the page (PermissionTypeSeeder key VIPs).
     */
    public function giftOVip(\Illuminate\Http\Request $request)
    {
        if (!Admin::user()->can('*')) {
            Permission::check('show-VIPs');
        }

        try {
            $ware = app(\Modules\Vip\Contracts\VipWares::class)->vipGift($request->level, $request->type);

            if (!$ware) {
                return response()->json([
                    'error' => 'No gift found for the specified level and type'
                ], 404);
            }

            return response()->json([
                'image_url' => getImagePath($ware->show_img),
                'title' => $ware->title
            ]);
        } catch (\Exception $e) {
            \Log::error('OVipController::giftOVip failed', ['class' => get_class($e), 'error' => $e->getMessage()]);

            return response()->json([
                'error' => __('api_responses.something_went_wrong')
            ], 500);
        }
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
            ->title(trans('VIP Levels'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('VIP Levels'))
            ->body($this->form()));
    }

    /**
     * A delete the model refuses runs INSIDE Model::delete(), but Encore's Form::destroy() calls deleteFiles($model), which deletes the
     * badge/background image from disk, BEFORE calling $model->delete(): a refused delete would leave the row in place with its images gone
     * (#HIGH-1, 2026-09-24). The question is asked here, before parent::destroy() ever reaches Form::destroy(), so a blocked delete never
     * touches a file.
     *
     * It holds for a product the level OWNS (get_type 1) that a feature still gives as a prize: deleting the level deletes the product,
     * the store refuses that delete (mall.ware_used_by), and by then the images were gone. The batch is judged whole, before the first level
     * of it is touched: Form::destroy() goes level by level and an earlier level would already be deleted when a later one is refused.
     * The linked store items (get_type 4/6) are only unlinked by the delete, so they are not asked about.
     */
    public function destroy($id)
    {
        Permission::check('delete-' . $this->permission_name);

        $ids = collect(explode(',', $id))->filter()->values();

        $levels = OVip::with('wares')->whereIn('id', $ids)->get();

        $ownedWareIds = $levels
            ->flatMap(fn ($oVip) => $oVip->wares->filter(fn ($ware) => (int) $ware->get_type === 1)->pluck('id'))
            ->unique()
            ->values()
            ->all();

        if ($ownedWareIds && ($message = $this->ownedProductsInUseMessage($ownedWareIds))) {
            return response()->json(['status' => false, 'message' => $message]);
        }

        return parent::destroy($id);
    }

    /**
     * Where the given products are still given as a prize, as the refusal the admin reads; null when no feature uses any of them (or the store,
     * which owns the question, is not installed: nobody answers and the default is "unused").
     *
     * @param  list<int>  $wareIds
     */
    private function ownedProductsInUseMessage(array $wareIds): ?string
    {
        $rows = \App\Support\FeatureCalls::call('mall.ware_used_by', [], $wareIds);
        if (! $rows) {
            return null;
        }

        $where = collect($rows)
            ->map(fn (array $row) => '#' . $row['ware_id'] . ' - ' . $row['feature'] . ': ' . $row['reward'] . (! empty($row['url']) ? ' - ' . $row['url'] : ''))
            ->implode(' | ');

        return __('vip::dashboard.levelProductInUse', ['where' => $where]);
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */



    protected function grid()
    {

        $grid = new Grid(new OVip);
        $grid->model()->with('privilegs');
        $grid->id('ID');
        $grid->column('level', __('level'));
        $grid->column('name', __('name'));
        $grid->column('img', __('img'))->display(function ($path) {
            /** @var OVip $this */
            $defaultImage = asset("images/image.png");
            $url = getImagePath($path) ?? $defaultImage;
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            return \App\Admin\Support\GridImage::product($url, $this->id);
        });
        $grid->column('price', __('price'))->display(function ($coin) {
            return view('vip::admin.partials.price_coin', ['price' => $coin])->render();
        });
        $grid->column('expire', __('expire'));

        if (Admin::user()->can('browse-' . 'vip-gift') || Admin::user()->can('*')) {
            $grid->column(__('file'))->display(function () {
                $privilegeTypes = optional($this->privilegs)->mapWithKeys(fn ($p) => [$p->type => $p->name])->sortKeys();
                $type = $privilegeTypes?->keys()->first();
                $url1 = url('admin/ovip-gift/' . $this->id . '?type=' . $type);

                return \App\Admin\Grid\KitCell::link($url1, __('setting'));
            });
        }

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
        $show = new Show(OVip::findOrFail($id));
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

        $form = new Form(new OVip);
        $this->disableFormTools($form);

        $form->divider(__('vip level section basics'));
        $form->display('id', __('ID'));
        $form->number('level', __('level'))
            ->rules(function () use ($form) {
                return [
                    'required',
                    $form->isCreating()
                        ? Rule::unique('o_vips', 'level')
                        : Rule::unique('o_vips', 'level')->ignore($form->model()->id),
                ];
            });

        $form->text('name', __('name'));

        $form->divider(__('vip level section pictures'));
        if (request()->is('*edit*')) {
            $form->html(function (Form $form) {
                $path = $form->model()->img;
                if (!$path) {
                    return '';
                }

                return animatedFilePreview('ovip_badge_' . $form->model()->id, $path);
            }, __('current badge'));
        }

        // a delete builds this form only to reach Form::destroy, which wipes the files of the form's own file fields AHEAD of the row: a delete a
        // later listener refuses, or a failing step rolls back, then left a level without its pictures. The form of a delete has no file field;
        // the pictures go with the row once it has committed (OVip::boot)
        if (! $this->isDeleting()) {
            $form->file('img', __('badge image'))
                ->options(['showPreview' => false]);

            $form->image('background_img', __('level background'));
        }


        $form->divider(__('vip level section colours'));
        $hex = 'nullable|regex:/^#[0-9a-fA-F]{6}$/';
        $form->text('bg_color', __('level background color'))->attribute(['dir' => 'ltr', 'maxlength' => 7, 'placeholder' => '#RRGGBB'])->rules($hex);
        $form->text('gold_color', __('level gold color'))->attribute(['dir' => 'ltr', 'maxlength' => 7, 'placeholder' => '#RRGGBB'])->rules($hex);
        $form->text('gold_light_color', __('level light gold color'))->attribute(['dir' => 'ltr', 'maxlength' => 7, 'placeholder' => '#RRGGBB'])->rules($hex);
        $form->divider(__('vip level section price'));
        // Whole coins only: o_vips.price is BIGINT (VipService::buyVip() charges
        // it straight against users.coin_balance, an integer diamond balance) - `numeric`
        // let an operator save a fraction the column can no longer hold exactly.
        // digits(0) stops the currency inputmask from appending ".00", but the
        // rule still tolerates a trailing ".00" (whatever posts it) while
        // rejecting real fractions like "100.5" - `integer` alone (FILTER_VALIDATE_INT)
        // rejects any decimal point, including "100.00", and silently blocked every
        // save from the panel (#HIGH-1, 2026-09-29).
        $form->currency('price', __('price'))->symbol('🪙')->digits(0)
            ->rules('required|numeric|min:1|regex:/^\d+(\.0+)?$/');

        if (Admin::user()->can('*')) {
            $form->duration('expire', __('expire'));
        } else {
            $form->duration('expire', __('expire'))->maxDays(30);
        }
        $form->belongsToMany('privilegs', Privileges::class, __('privileges'))->rules('nullable|array');
        $form->number('chat_pin_limit', __('chat pin limit'))->min(0)->max(1000)->default(0)->rules('nullable|integer|min:0|max:1000')->help(__('chat pin limit help'));

        $form->saving(function (Form $form) {
            // a blank "extra pinned chats" is none (the field is not required)
            if (request()->has('chat_pin_limit') && trim((string) request('chat_pin_limit')) === '') {
                $form->chat_pin_limit = 0;
            }
            app(VipPrivilegeFormService::class)->handleSaving($form);
        });

        return $form;
    }

    private function isDeleting(): bool
    {
        return request()->route()?->getActionMethod() === 'destroy';
    }
}
