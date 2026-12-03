<?php

namespace Modules\Mall\Admin\Controllers;

use Encore\Admin\Auth\Permission;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Encore\Admin\Layout\Row;
use Encore\Admin\Widgets\Box;
use Illuminate\Support\MessageBag;
use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use App\Admin\Controllers\MainController;
use App\Admin\Support\MediaTypeForm;
use Modules\Mall\Admin\Support\WareFormFields;
use Encore\Admin\Controllers\HasResourceActions;
use Modules\Mall\Services\StoreKindHooks;
use Modules\Mall\Services\StoreTypes;
use App\Services\UserCounterServices;

class WareController extends MainController
{
    /**
     * The names the Type column offers, by ware type. Every type a user can wear (WearService::SLOT_TO_TYPE) has to be here:
     * a column that does not list a type shows a ware of that type as a blank cell.
     *
     * @return array<int, string>
     */
    public static function typeNames(): array
    {
        // plus the kinds the add-ons sell: a product of a kind this column does not list is a blank cell
        return \Modules\Mall\Services\StoreTypes::options(array_values(array_unique([1, 3, 4, 5, 6, 12, 28, ...\Modules\Mall\Services\StoreTypes::knownTypes()])));
    }


    /**
     * The kinds the product form offers: the ones the store sells (StoreTypes, #715; a kind whose add-on is not installed is not offered). A product already saved with another
     * kind keeps it in the list, so opening it and saving does not blank its type.
     *
     * @return array<int, string>
     */
    public static function formTypeNames($current = null): array
    {
        $types = \Modules\Mall\Services\StoreTypes::offeredTypes();
        if (is_numeric($current) && ! in_array((int) $current, $types, true)) {
            $types[] = (int) $current;
        }

        // StoreTypes::options names a kind the enum has no case for (the kinds the features sell) by the name its feature gave, else by its number
        return \Modules\Mall\Services\StoreTypes::options($types);
    }

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        // the form carries every media field; a new product keeps only the ones its kind reads
        WareFormFields::scrub(request(), request()->input('type'));
        self::normalizeEnable(request());

        return parent::store();
    }
    use HasResourceActions;
    public $permission_name = 'wares';
    public $hiddenColumns = [];

    public function index(Content $content)
    {
        // #714: the one products screen: a tab per store kind (StoreTypes, the owner's order) above the list of every product
        return parent::index($content
            ->title(trans('Products'))
            ->row(function (Row $row) {
                $row->column(12, new Box(content: view('mall::product_tabs', ['types' => self::tabTypes()])));
            })
            ->row(function (Row $row) {
                $row->column(12, $this->grid());
            }));
    }

    /** @return array<int, string> the store kinds as tabs, in the order the owner arranged them */
    public static function tabTypes(): array
    {
        $names = \Modules\Mall\Services\StoreTypes::names();
        $tabs = [];
        foreach (\Modules\Mall\Services\StoreTypes::all() as $row) {
            if (! $row['installed']) {
                continue;
            }
            $tabs[$row['type']] = $names[$row['type']];
        }

        return $tabs;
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
            ->title(trans('wares'))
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
            ->title(trans('wares'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('wares'))
            ->body($this->form()));
    }

    /**
     * The purchase gate a feature registered (place `mall.buy_gate`: `label` a translation key, `levels` a closure answering the levels
     * a product can ask for), or null while none is installed: then a product has no buy-with-level field, filter or column.
     *
     * @return array{label:string,levels:\Closure}|null
     */
    public static function buyGate(): ?array
    {
        $gate = \App\Admin\Support\PanelSlots::all('mall.buy_gate');

        return $gate === [] ? null : array_values($gate)[0];
    }

    /**
     * The words of the purchase gate's field. The store writes the label of a gate it knows in its own PHP file (`mall::form.buy_gate.<label>`),
     * which no other feature's JSON text can overwrite (a JSON key shared by two features is won by the one that loads last, and the VIP's copy of
     * this one had "vip" in small letters); a gate the store has no words for keeps the label its feature registered.
     */
    public static function buyGateLabel(array $gate): string
    {
        $own = 'mall::form.buy_gate.' . $gate['label'];
        $text = trans($own);

        return $text !== $own ? (string) $text : (string) __($gate['label']);
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */

    protected function grid()
    {
        $grid = new Grid(app(\Modules\Mall\Contracts\WareCatalog::class)->model());
        // $grid->model()->whereNot('get_type', 1);
        $grid->model()->where('get_type', '!=', 1);

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                if (self::buyGate() !== null) {
                    $filter->equal('level', __('level'));
                }
            });

            $filter->column(1 / 2, function ($filter) {

                $filter->equal('type', __('type'))->select(\Modules\Mall\Services\StoreTypes::names());
            });

            $filter->where(function ($query) {
                $query->whereNull('expire')->orWhere('expire', 0);
            }, trans('grid_filters.expired_zero_or_null'))->checkbox([
                1 => trans('grid_filters.yes'),
            ]);
            
        });

        $grid->id(__('ID'));
        $grid->column('name', __('name'))->editable();
        if (Admin::user()->can('edit_ware_price') || Admin::user()->can('*')) {
            $grid->column('price', __('price'))->editable();
            // $grid->setResource('wares/toggle-enable');
            //  $grid->column('enable', __('enable'))->switch(Common::getSwitchStates());
            $grid->column('enable', __('Status'))->display(function ($value) {
                return \App\Admin\Grid\KitCell::toggle((bool) $value, admin_url('wares/toggle-enable/' . $this->id), __('Status'));
            });
        } else {
            $grid->column('price', __('price'));
        }

        // #770: a kind with no picture draws its own columns (its add-on says so)
        $kindColumns = StoreKindHooks::get(request()->get('type'), 'gridColumns');
        if ($kindColumns instanceof \Closure) {
            $kindColumns($grid);
        } else {
            // ONE column for what the product shows: its picture and, beside it, its animation file when it has one
            $grid->column('show_img', __('show_img'))->display(function ($path) {
                /** @var Ware $this */
                $picture = \App\Admin\Support\GridImage::productPath($path, $this->id);
                $animation = trim((string) $this->img2) === '' ? '' : \App\Admin\Support\GridImage::product(getImagePath($this->img2), $this->id);

                return $picture . $animation;
            });
        }
        $grid->column('get_type', __('Base type'))->select(translate(\Modules\Mall\Support\WareTypes::GET_TYPE));
        $grid->column('type', __('type'))->select(self::typeNames());

        $grid->title(__('title'));
        $states = [
            'on' => ['value' => 1, 'text' => 'open', 'color' => 'primary'],
            'off' => ['value' => 0, 'text' => 'close', 'color' => 'default'],
        ];
        //        $grid->score('score');
        if (self::buyGate() !== null) {
            $grid->level(__('level'));
        }

        if (! $kindColumns instanceof \Closure) {
            $grid->column('color', __('color'));
        }
        $grid->expire(__('expire'));
        $grid->column('is_active_for_vip', __("active vip"))->switch($states);

        $grid->sort(__('sort'), __('sort'));
        $this->extendGrid($grid);
        $grid->disableExport();


        // #714: "add" opens the form on the kind of the open tab
        $openType = request()->get('type');
        if (is_numeric($openType) && Admin::user()->can('create-' . $this->permission_name)) {
            $grid->disableCreateButton();
            $grid->tools(function (Grid\Tools $tools) use ($openType) {
                $url = e(url('/admin/wares/create') . '?type=' . (int) $openType);
                $add = e(trans('admin.new'));
                $tools->append('<a href="' . $url . '" class="pnl-btn pnl-btn--sm pnl-btn--primary"><i class="fa fa-plus"></i> ' . $add . '</a>');
            });
        }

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
        $show = new Show(app(\Modules\Mall\Contracts\WareCatalog::class)->findOrFail($id));

        return $show;
    }

    /** wares.price is an unsigned INT: anything above this is refused by the database (a 500 on save) */
    public const PRICE_RULES = 'nullable|numeric|min:0|max:4294967295';

    public static function priceMessages(): array
    {
        return [
            'numeric' => __('The price must be a number.'),
            'min' => __('The price cannot be negative.'),
            'max' => __('The price is above the allowed limit (4,294,967,295). Change the number.'),
        ];
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(app(\Modules\Mall\Contracts\WareCatalog::class)->model());

        if ($form->isEditing()) {
            $form->display('id', __('ID'));
        }
        // #737: the one way to get a product is purchase, so there is nothing to pick: a new product takes it, an old one keeps its own
        $stored = $form->isEditing() ? app(\Modules\Mall\Contracts\WareCatalog::class)->find(request()->route('ware')) : null;
        // a delete builds this form only to reach Form::destroy, which wipes the files of the form's own file fields ahead of the row and for the
        // one kind the request names (a batch holds several): the form of a delete has no file field, and the model removes the pictures of
        // each row it deletes, by that row's kind (WarePictures)
        $kind = $this->isDeleting() ? null : WareFormFields::formType(request(), $stored?->type, self::formTypeNames($stored?->type));
        if (! $form->isEditing()) {
            $form->hidden('get_type')->default(4);
        }
        $form->select('type', trans('type'))->options(
            fn ($current) => self::formTypeNames($current)
        )->attribute(['id' => 'type'])->config('placeholder', ['id' => '', 'text' => __('Choose the type')])->default(request('type'))->rules(['required', 'in:' . implode(',', array_keys(self::formTypeNames($stored?->type)))]);
        // one box each, in the default language (the owner's rule: only that one is required); the other languages come from the translation screen
        $form->text('name', trans('name'))->rules(['required', 'string', 'max:255']);
        $form->text('title', trans('title'))->rules(['nullable', 'string', 'max:255']);
        // "buy with a level": a feature that gates a purchase by a level registers it under mall.buy_gate (label key, options); none, no field
        if (($gate = self::buyGate()) !== null) {
            $form->select('level', self::buyGateLabel($gate))->config('placeholder', ['id' => '', 'text' => __('Choose the level')])->options(function ($value) use ($gate) {
                $levels = array_values(array_unique(array_map('intval', (array) ($gate['levels'])())));
                sort($levels);

                return array_combine($levels, $levels) ?: [];
            });
        }
        if (!$form->isEditing()) {
            if (Admin::user()->can('add_ware_price') || Admin::user()->can('*')) {
                $form->currency('price', __('price'))->symbol('🪙')->digits(0)->rules(self::PRICE_RULES, self::priceMessages());
                // $form->switch('enable', trans('enable'))->states(Common::getSwitchStates());
            }
        }
        if ($form->isEditing()) {
            if (Admin::user()->can('edit_ware_price') || Admin::user()->can('*')) {
                $form->currency('price', __('price'))->symbol('🪙')->digits(0)->rules(self::PRICE_RULES, self::priceMessages());
                // $form->switch('enable', trans('enable'))->states(Common::getSwitchStates());
            }
        }
        //        $form->number('score', trans('score'));
        // $form->number('level', trans('level'));
        $states = [
            'on' => ['value' => 1, 'text' => 'open', 'color' => 'primary'],
            'off' => ['value' => 0, 'text' => 'close', 'color' => 'default'],
        ];
        // $form->switch('is_active_for_vip', __("active vip"))->states($states);
        // $form->number('exp', __('exp'));
        // ONE form for the "All" tab and for every kind's tab: the media fields are all on the page and the type picked in it shows the ones that
        // kind reads (WareFormFields::map(), no reload). A delete builds this form only to reach Form::destroy, so it keeps no file field.
        if (! $this->isDeleting()) {
            // the kind's own names for its pictures (its add-on gave them); a kind that gave none keeps the usual words; with no kind yet (the "All"
            // form) the words are neutral, since the picture's meaning is the kind's
            $names = $kind === null ? [] : StoreTypes::pictureLabels($kind);
            $mainLabel = isset($names['show_img']) ? __($names['show_img']) : ($kind === null ? __('ware_picture_main') : trans('img'));
            $secondLabel = isset($names['img2']) ? __($names['img2']) : ($kind === null ? __('ware_picture_second') : trans('svg'));
            $form->image('show_img', $mainLabel)->default('1.png');
            $form->switch('half_image_profile', trans('half image'))->states(Common::getSwitchStates());
            $form->file('img2', $secondLabel);
            $form->select('image_type1', __('animation file type'))->config('placeholder', ['id' => '', 'text' => __('Choose the file type')])
                ->options(\Modules\AnimatedMedia\Support\AnimatedMedia::formOptions())
                ->help(__('animation file type help'))
                ->attribute(['id' => 'image_type1'])
                ;
            MediaTypeForm::autoDetect(['img2' => 'image_type1']);
        }
        if (($kindFields = StoreKindHooks::get($kind, 'formFields')) instanceof \Closure) {
            $kindFields($form, $stored);
        }
        if (! $this->isDeleting()) {
            \Modules\Mall\Admin\Support\DeveloperSettings::add($form, true, true);
            $form->html(view('mall::partials.ware-form-groups', [
                'groups' => WareFormFields::map(array_keys(self::formTypeNames($stored?->type))),
                'columns' => WareFormFields::columns(),
                'kind' => $kind,
            ])->render())->plain();
        }

        //        $form->file('img3', trans('video'));
        // $form->color('color', trans('color'));
        // #420: a product always has a duration (1-255 days); 0 / blank used to mean permanent.
        $form->duration('expire', __('Duration in days'))->help(__('From 1 to :max days.', ['max' => \App\Support\DayCount::maxDays()]));

        //        $form->number('sort', 'sort');
        // $form->number('num', __('num'));
        // the on/off switch lives in the list of products, not in this form; a new product starts on
        if (! $form->isEditing()) {
            $form->hidden('enable')->default(1);
        }
        $form->saving(function (Form $form) {
            // a product with no picture at all is refused (the guard the retired Ware Management form had, #714); the coloured
            // name (18) is a colour, not a picture
            // input($key, $value) WRITES $value when it is not null, so the kind is read with a plain input() and the stored one is the fallback
            $finalType = (int) ($form->input('type') ?? $form->model()->type);
            if (WareFormFields::has($finalType, WareFormFields::PICTURE)) {
                $hasShowImg = $form->show_img || $form->model()->show_img;
                $hasImg2 = $form->img2 || $form->model()->img2;
                if (WareFormFields::needsBothPictures($finalType) && (! $hasShowImg || ! $hasImg2)) {
                    return back()->withInput()->with(['error' => new MessageBag(['title' => 'Error', 'message' => 'Please upload both images'])]);
                }
                if (! $hasShowImg && ! $hasImg2) {
                    return back()->withInput()->with(['error' => new MessageBag(['title' => 'Error', 'message' => 'Please upload at least one image'])]);
                }
            }

            $this->dropBlankKeyValueRows($form, 'key_json');

            if (($kindNormalize = StoreKindHooks::get($finalType, 'normalize')) instanceof \Closure) {
                $kindNormalize($form);
            }

            $resolved = WareFormFields::has($finalType, WareFormFields::ANIMATION)
                ? MediaTypeForm::resolveOnSaving($form, 'img2', 'image_type1', assignTo: 'image_type')
                : 'none';

            // Only editing can demand a type. resolveOnSaving returns null when
            // there is no animation file, no posted type AND no stored one —
            // which on CREATE is simply an item that has no animation (the svga
            // field is optional; a plain image in show_img is a complete item).
            // Blocking it here made creating any such item impossible, and the
            // refusal was invisible: the form posts through pjax, which
            // swallows this redirect, so the admin filled everything in,
            // pressed save, and nothing happened. WareTabController and
            // WareSaveService already scope the same check to editing.
            if ($form->isEditing() && is_null($resolved)) {
                return MediaTypeForm::typeRequiredResponse()->withInput();
            }

            (new UserCounterServices)->eventUsers('ware');
        });
        $form->disableReset();

        // No delete guard hangs on this form: wares are deleted through several admin routes, and a hook on one form left the others able to
        // repeat #101. A product a feature still gives as a prize (WareUsage, the store's) is refused on the model's 'deleting' event, where every delete path passes.

        return $form;
    }

    /** the status is a plain 1/0 now (no switch in the form); a page that was open before the switch left still posts "on"/"off" */
    private static function normalizeEnable(Request $request): void
    {
        if ($request->request->has('enable')) {
            $request->request->set('enable', filter_var($request->input('enable'), FILTER_VALIDATE_BOOLEAN) ? 1 : 0);
        }
    }

    private function isDeleting(): bool
    {
        return request()->route()?->getActionMethod() === 'destroy';
    }

    /**
     * Drops key/value rows whose KEY is blank before the field is saved.
     *
     * The vendor keyvalue view marks each key input `required`, which — inside
     * the collapsed "Advanced settings" fieldset — is a required control the
     * browser cannot focus, so it refused to submit the form at all and said so
     * only in the console. The local view override removes that attribute, and
     * the rule lives here instead, where a blank row can be dropped quietly
     * rather than stopping the save.
     *
     * Encore's KeyValue::prepare() runs array_combine(keys, values), so a blank
     * key would otherwise be stored as an empty-string entry.
     */
    private function dropBlankKeyValueRows(Form $form, string $column): void
    {
        $cleaned = self::withoutBlankKeyValueRows($form->input($column));
        if ($cleaned !== null) {
            $form->input($column, $cleaned);
        }
    }

    /**
     * The rule itself, free of the form object so it can be exercised directly.
     * Returns null when there is nothing of this shape to clean.
     */
    public static function withoutBlankKeyValueRows($input): ?array
    {
        if (!is_array($input) || !isset($input['keys']) || !is_array($input['keys'])) {
            return null;
        }

        $keys = [];
        $values = [];
        foreach ($input['keys'] as $i => $key) {
            if (trim((string) $key) === '') {
                continue;
            }
            $keys[] = $key;
            $values[] = $input['values'][$i] ?? '';
        }

        return ['keys' => $keys, 'values' => $values];
    }

    /**
     * The inline edits of the list: only the name and the price may be changed by an in-cell edit, and the two switches by their
     * toggle (the allow-list the retired Ware Management screen had, #714); a full form save goes the usual way.
     */
    public function update($id)
    {
        $request = request();

        if ($request->ajax() && $request->has('_editable')) {
            $field = $request->input('name');
            $value = $request->input('value');

            if (in_array($field, ['name', 'price'], true)) {
                if ($field === 'price') {
                    $check = Validator::make(['price' => $value], ['price' => self::PRICE_RULES], self::priceMessages());
                    if ($check->fails()) {
                        return response()->json(['status' => false, 'message' => $check->errors()->first('price')]);
                    }
                }
                $model = app(\Modules\Mall\Contracts\WareCatalog::class)->findOrFail($id);
                $model->$field = $value;
                $model->save();

                return response()->json(['status' => true, 'message' => __('Updated successfully')]);
            }

            return response()->json(['status' => false, 'message' => __('Field not allowed to be edited.')]);
        }

        $toggleFields = ['enable', 'is_active_for_vip'];
        $editableField = collect($request->except(['_token', '_method', '_edit_inline']))->keys()->first();

        if ($request->ajax() && $request->has('_edit_inline') && in_array($editableField, $toggleFields, true)) {
            $model = app(\Modules\Mall\Contracts\WareCatalog::class)->findOrFail($id);
            $model->$editableField = $request->input($editableField);
            $model->save();

            return response()->json(['status' => true, 'message' => __('Updated successfully')]);
        }

        // #737: the form carries the fields of the kind it was built for; a save naming another kind (one the list does not offer)
        // must not write them
        $type = $request->input('type', app(\Modules\Mall\Contracts\WareCatalog::class)->valueOf($id, 'type'));
        WareFormFields::scrub($request, $type);
        self::normalizeEnable($request);

        return parent::update($id);
    }

    public function toggleEnable($id, Request $request)
    {
        Permission::check('edit-wares');

        try {
            // #380: findOrFail() leaked a ModelNotFoundException whose
            // default message names the Eloquent model class.
            $ware = app(\Modules\Mall\Contracts\WareCatalog::class)->find($id);
            if (!$ware) {
                return response()->json([
                    'status' => false,
                    'message' => __('This ware not found'),
                ], 404);
            }

            if (!$request->has('enable')) {
                return response()->json([
                    'status' => false,
                    'message' => 'Missing enable value.',
                ], 422);
            }

            $enable = $request->input('enable') == '1' ? true : false;

            $ware->enable = $enable;

            $ware->save();
            // dd($ware);
            return response()->json([
                'status' => true,
                'message' => __('Status updated successfully.'),
            ]);
        } catch (\Exception $e) {
            \Log::error('WareController::toggleEnable failed', [
                'ware_id' => $id,
                'error' => $e->getMessage(),
            ]);
            return response()->json([
                'status' => false,
                'message' => __('api_responses.something_went_wrong'),
            ], 500);
        }
    }
}
