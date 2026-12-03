<?php

namespace Modules\Gifts\Http\Controllers\Web;

use Modules\Gifts\Entities\Gift;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use App\Helpers\Common;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Modules\Gifts\Entities\GiftCategory;
use Illuminate\Support\MessageBag;
use Modules\Gifts\Support\TabsFrom;
use Encore\Admin\Widgets\Box;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\App;
use Modules\Gifts\Actions\MoveGiftCategory;
use Modules\Gifts\Actions\MoveGroupsGifts;
use App\Services\SettingsService;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Auth\Permission;
use App\Admin\Support\MediaTypeForm;
use Modules\AnimatedMedia\Support\AnimatedMedia;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Admin\Controllers\MainController;

class GiftController extends MainController
{

    /**
     * The status switch of the list (KitCell::toggle) sends only `enable` and answers in JSON; any other update is the form's or the inline cell's.
     * It changes the one column, so a gift's category, order and images are never read from a request that does not carry them.
     */
    public function update($id)
    {
        $request = request();
        if (($request->ajax() || $request->wantsJson()) && ! $request->pjax() && $request->has('enable') && $request->except(['_token', '_method', 'enable']) === []) {
            Permission::check('edit-' . $this->permission_name);
            Gift::findOrFail($id)->update(['enable' => $request->boolean('enable') ? 1 : 0]);
            $this->forgetGiftCatalogCache();

            return response()->json(['status' => true, 'message' => __('Saved')]);
        }

        // the inline cell of the list edits the order and nothing else: any other column goes through the form
        if ($request->has('_edit_inline') && array_diff(array_keys($request->except(['_token', '_method', '_edit_inline'])), ['sort']) !== []) {
            abort(422);
        }

        return parent::update($id);
    }

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    use HasResourceActions;

    public $permission_name = 'gift';
    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Gifts'))
            // ->row(function (Row $row) {
            //     $row->column(12, $this->grid2());
            // })
            ->row(function ($row) {
                $row->column(12, $this->grid());
            }));
    }

    /** The kill switch for every gift send (setting close_open_gifts): platform admins only. It was UserController::close_open_gift. */
    public function closeOpenGift(Request $request)
    {
        if (! Admin::user()->can('*')) {
            abort(403);
        }

        $value = $request->stop_gifts == "true" ? "1" : "0";

        \App\Helpers\Common::withGuardedKeyWrite(fn () => settings()->set("close_open_gifts", $value));
    }

    protected function grid2()
    {
        $stop_gifts = settings()->get('close_open_gifts');
        return (new Box(
            title: __('gifts::admin.Actions'),
            content: view('gifts::admin.close_open_gifts', compact(['stop_gifts'])),
        ));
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
        $gift = Gift::with(\App\Support\KnownRelations::of(Gift::class, ['category', 'vip']))->findOrFail($id);

        $uses = \Modules\Gifts\Support\GiftUsage::totals([(int) $gift->id])[(int) $gift->id] ?? 0;

        return parent::show($id, $content
            ->title(trans('Gifts'))
            ->body(view('gifts::admin.gift_detail', compact('gift', 'uses'))));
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

        if (url()->previous() != url()) {
            session(['return_url' => url()->previous()]);
        }

        return parent::edit($id, $content
            ->title(trans('Gifts'))
            ->body($this->form($id)->edit($id)));
    }

    /**
     * Create interface.
     *
     * @param Content $content
     * @return Content
     */
    public function create(Content $content)
    {
        Permission::check('create-' . $this->permission_name);

        // a gift is filed under a category: with none yet the page sends the admin to make one first
        if (! GiftCategory::query()->exists()) {
            return $content
                ->title(trans('Gifts'))
                ->body(view('gifts::admin.need_category', ['url' => admin_url('gift-categories')]));
        }

        // Store the previous URL for redirect after save (similar to edit method)
        if (url()->previous() != url()) {
            session(['return_url' => url()->previous()]);
        }

        return parent::create($content
            ->title(trans('Gifts'))
            ->body($this->form()));
    }



    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new Gift);

        $categories = $this->categoryOptions();
        $tab = (string) request('filter', 'all');
        if ($tab !== 'all' && ! isset($categories[(int) $tab])) {
            $tab = 'all';
        }
        $category = $tab !== 'all' ? GiftCategory::find((int) $tab) : null;

        $grid->model()
            ->with(\App\Support\KnownRelations::of(Gift::class, ['category']))
            ->where('type', '!=', 8)
            ->when($tab !== 'all', fn ($q) => $q->where('gift_category_id', (int) $tab))
            ->orderByRaw('ISNULL(`sort`), `sort` ASC')
            ->orderBy('use_count', 'desc')
            ->orderBy('price');

        // drag-drop ordering only inside one category: the order is a category's own
        if ($tab !== 'all') {
            $grid->sortable();
        }

        $grid->paginate(20);

        // one tab per category, "All" first
        $grid->header(function () use ($tab, $categories) {
            $strip = [];
            foreach (['all' => __('All')] + $categories as $key => $label) {
                $strip[] = [
                    'name' => $label,
                    'url' => request()->fullUrlWithQuery(['filter' => $key, 'page' => null]),
                    'active' => $tab === (string) $key,
                ];
            }

            return view('panel.partials.pill-tab-strip', ['tabs' => $strip])->render();
        });

        // search by name, and the filters: category and status
        \App\Admin\Support\GridSearch::over($grid, ['name'], __('Search by gift name'), true);
        $grid->filter(function (Grid\Filter $filter) use ($categories) {
            $filter->disableIdFilter();
            $filter->equal('gift_category_id', __('Category'))->select($categories);
            $filter->equal('enable', __('Status'))->select([1 => __('Enabled'), 0 => __('Disabled')]);
        });

        // the main button: a new gift, in the category of the open tab
        $createUrl = admin_url('gifts/create') . ($category ? '?category=' . $category->id : '');
        \App\Admin\Grid\KitCreate::set($grid, \Illuminate\Support\Facades\Blade::render(
            '<x-panel.button variant="primary" size="sm" icon="fa fa-plus" :href="$url">{{ $text }}</x-panel.button>',
            ['url' => $createUrl, 'text' => __('Add a gift')]
        ));
        $grid->disableCreateButton();

        $grid->id(__('ID'));
        $grid->column('name', __('name'))->display(function ($name) {
            return \App\Admin\Grid\KitCell::link(admin_url("gifts/{$this->id}"), (string) $name);
        });

        $grid->column('gift_category_id', __('Category'))->display(function () use ($categories) {
            return e($categories[(int) $this->gift_category_id] ?? '—');
        });

        $grid->column('vip_level', __('level_num'))->display(fn ($level) => (int) $level > 0 ? e('VIP ' . (int) $level) : '—');

        $grid->column('price', __('price'))->display(function ($coin) {
            $icon = asset('images/coin.jpg');
            return "
            <div style='display: flex; align-items: center; gap: 5px;'>
                <span>" . number_format((int) $coin) . "</span>
                <img src='{$icon}' alt='Coin' width='20' height='20'>
            </div>
        ";
        });

        $grid->column('img', __('Gift icon'))->display(function ($path) {
            $imgPath = getImagePath($path) ?: asset("images/image.png");

            return view('gifts::admin.cells.gift_icon', [
                'image' => \App\Admin\Support\GridImage::product($imgPath, $this->id),
                'music' => $this->music_gift == 1,
            ])->render();
        });

        $grid->column('show_img', __('Gift animation'))->display(function ($path) {
            $url = getImagePath($path) ?: asset('images/image.png');
            // an animation draws its still picture in its stage until it holds one of the places to play (the gift's own image)
            $poster = $this->img ? getImagePath($this->img) : null;

            return \App\Admin\Support\GridImage::product($url, $this->id, \App\Admin\Support\GridImage::KIND_AUTO, \App\Admin\Support\GridImage::SIZE_MD, $poster ?: null);
        });

        // the order: a number the admin edits in the cell (in a category tab the rows can also be dragged)
        $grid->column('sort', __('Sort'))->editable();

        // the status: a switch that saves by itself (PUT gifts/{id} with enable=1|0, see update()); locked for who cannot edit a gift.
        // 1 is on; 0 is off, and so is 2 (the weekly job that retires the least used gifts)
        $canToggle = Admin::user()->can('edit-gift') || Admin::user()->can('*');
        $grid->column('enable', __('Status'))->display(function ($value) use ($canToggle) {
            return \App\Admin\Grid\KitCell::toggle((int) $value === 1, admin_url('gifts/' . $this->id), __('Status'), 'enable', 'PUT', ! $canToggle);
        });

        // how many times the gift was sent, from the log of what was sent (one read for the page); the use_count column is a weekly popularity, not a total
        $grid->model()->collection(function ($gifts) {
            $totals = \Modules\Gifts\Support\GiftUsage::totals($gifts->pluck('id')->all());
            foreach ($gifts as $gift) {
                $gift->setAttribute('times_sent', $totals[(int) $gift->id] ?? 0);
            }

            return $gifts;
        });
        $grid->column('times_sent', __('Times sent'))->display(fn ($n) => number_format((int) $n));

        $this->extendGrid($grid);

        $grid->disableExport();

        $permission = $this->permission_name;
        $grid->actions(function ($actions) use ($permission) {
            $model = $actions->row;

            if (
                (Admin::user()->can('move-switch-' . $permission) || Admin::user()->can('*'))
                && $model->category?->type != null
            ) {
                $actions->add(new MoveGiftCategory());
            }
        });
        $grid->batchActions(function ($batch) {
            $batch->disableDelete();
            $batch->add(new MoveGroupsGifts());
        });

        if ($tab !== 'all') {
            $grid->tools(function ($tools) use ($tab) {
                // custom drag-drop handling per category: the order is saved through our own endpoint
                $tools->append('
                <script>
                $(document).ready(function() {
                    // Clear cache before sorting starts
                    $(".grid-sortable tbody").on("sortstart", function(event, ui) {
                        $.ajax({
                            url: "/admin/gifts/clear-cache",
                            method: "POST",
                            data: { _token: LA.token },
                            async: false
                        });
                    });

                    // Intercept save order button
                    $(document).on("click", ".grid-save-order", function(e) {
                        e.preventDefault();
                        e.stopPropagation();

                        var sorts = [];
                        $(".grid-sortable tbody tr").each(function(index) {
                            sorts.push({
                                id: $(this).data("id"),
                                sort: index + 1
                            });
                        });

                        $.ajax({
                            url: "/admin/gifts/sort-update",
                            method: "POST",
                            data: {
                                _token: LA.token,
                                _sort: sorts,
                                category_id: ' . json_encode($tab) . '
                            },
                            cache: false,
                            headers: {
                                "Cache-Control": "no-cache, no-store, must-revalidate",
                                "Pragma": "no-cache",
                                "Expires": "0"
                            },
                            success: function(response) {
                                toastr.success(response.message || ' . json_encode(__('Order saved successfully')) . ');

                                // refresh the grid in place: pjax asks the server again, so the data is fresh
                                $.admin.reload();
                            },
                            error: function(xhr) {
                                toastr.error(' . json_encode(__('Failed to save order')) . ');
                            }
                        });

                        return false;
                    });
                });
                </script>
                ');
            });
        }

        return $grid;
    }

    /** @return array<int, string> every category's id => its title in the panel's language (the first it has when that one is missing) */
    protected function categoryOptions(): array
    {
        $locale = App::getLocale();
        $out = [];
        foreach (GiftCategory::query()->select('id', 'title', 'sort')->orderBy('sort')->orderBy('id')->get() as $category) {
            $titles = (array) $category->title;
            $out[(int) $category->id] = GiftCategory::adminTitle($titles, '#' . $category->id);
        }

        return $out;
    }

    /**
     * Invalidate the entire API gift catalog cache (gifts list / by-category / images)
     * in one shot via the 'gifts' cache tag.
     */
    protected function forgetGiftCatalogCache(): void
    {
        \App\Support\TaggedCache::flush(['gifts']);
    }

    /**
     * Clear cache for Octane (called from JavaScript before sorting)
     */
    public function clearCache()
    {
        Permission::check('edit-' . $this->permission_name);

        try {
            // #223: forgetGiftCatalogCache() already scopes the flush to the
            // 'gifts' cache tag. Artisan::call('cache:clear') wiped the WHOLE
            // store on top of it — Redis-cached settings, Firebase tokens,
            // scheduler withoutOverlapping locks, every Cache::forever — on
            // an admin clicking a "clear cache" button meant for one grid.
            $this->forgetGiftCatalogCache();

            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            if (function_exists('clearstatcache')) {
                clearstatcache(true);
            }

            return response()->json([
                'status' => true,
                'message' => 'Cache cleared'
            ]);
        } catch (\Exception $e) {
            \Log::error('GiftController::clearCache failed', ['error' => $e->getMessage()]);
            return response()->json([
                'status' => false,
                'message' => __('api_responses.something_went_wrong')
            ]);
        }
    }

    /**
     * Handle sort update from grid-sortable extension
     */
    public function sortUpdate()
    {
        Permission::check('edit-' . $this->permission_name);

        $sorts = request()->input('_sort');
        $categoryId = request()->input('category_id');

        // the order is a category's own: a save names the category, and the rows it orders are that category's
        if (! is_array($sorts) || $sorts === [] || ! is_numeric($categoryId)) {
            return response()->json([
                'status' => false,
                'message' => __('Failed to save order'),
            ], 422);
        }
        $categoryId = (int) $categoryId;

        try {
            // Invalidate the gift catalog caches before updating.
            // #223: cache:clear (whole-store flush) removed — see clearCache().
            $this->forgetGiftCatalogCache();

            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            // Use DB transaction for atomicity
            DB::beginTransaction();

            $updated = 0;
            foreach ($sorts as $sort) {
                // Use raw DB query to bypass Eloquent caching
                $result = DB::table('gifts')
                    ->where('id', (int) $sort['id'])
                    ->where('gift_category_id', $categoryId)
                    ->update([
                        'sort' => max(0, min(255, (int) $sort['sort'])),
                        'updated_at' => now()
                    ]);
                $updated += $result;
            }

            DB::commit();

            // Invalidate the gift catalog caches after updating.
            // #223: cache:clear (whole-store flush) removed — see clearCache().
            $this->forgetGiftCatalogCache();

            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            // Force PHP to clear stat cache
            if (function_exists('clearstatcache')) {
                clearstatcache(true);
            }

            return response()->json([
                'status' => true,
                'message' => __('Gift order updated successfully')
            ])->withHeaders([
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0'
            ]);
        } catch (\Exception $e) {
            DB::rollBack();

            \Log::error('GiftController::sortUpdate failed', ['error' => $e->getMessage()]);

            return response()->json([
                'status' => false,
                'message' => __('api_responses.something_went_wrong')
            ]);
        }
    }




    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(Gift::findOrFail($id));

        $this->extendShow($show);
        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form($id = null)
    {

        $form = new TabsFrom(new Gift);
        $this->disableFormTools($form);
        $model = $id
            ? Gift::findOrFail($id)
            : $form->model();
        $type = old('type', $model?->type ?? null);

        // one form for add and edit: no field that only one of them draws (the id was one and moved the price out of its place)
        $form->text('name', __('name'))->required();

        // a plain text field with a numeric keypad: the browser draws a number input's digits in the language of its own interface (Arabic-Indic, tiny), a text field keeps the ones typed
        $form->text('price', __('price'))->attribute(['inputmode' => 'numeric', 'dir' => 'ltr'])->required()->rules('required|integer|min:1|max:9000000000000000')->help(__('A gift is sold for coins: the price is at least 1.'));

        $categories = $this->categoryOptions();
        $selectedCategoryId = request('category') ?? request()->route('type') ?? $model?->gift_category_id;
        $locale = App::getLocale();

        // the fields that follow the category (a VIP level, the note of the lucky gifts) are drawn by the page script from the chosen one
        $form->select('gift_category_id', __('Category'))
            ->options($categories)
            ->default(isset($categories[(int) $selectedCategoryId]) ? (int) $selectedCategoryId : null)
            ->help(__('The category the gift is listed under in the app'));
        $form->html(view('gifts::admin.gift_type', [
            'categories' => GiftCategory::query()->get(['id', 'type']),
            'locale' => $locale,
            'model' => $model,
        ]));

        // the files and their preview, the same on add and edit: the picture at once, the animation played in place (the Animated Media feature's preview),
        // and the kind detected from the file next to it; the kinds of the select are that feature's list
        $iconUrl = $model?->img ? getImagePath($model->img) : null;
        $animUrl = $model?->show_img ? getImagePath($model->show_img) : null;
        $form->file('img', __('Gift icon'));
        $form->html(AnimatedMedia::preview('img', $iconUrl, 'image'));
        $form->file('show_img', __('Gift animation'));
        $form->html(AnimatedMedia::preview('show_img', $animUrl, $model?->image_type));
        $form->select('image_type', __('Animation type'))
            ->options(AnimatedMedia::formOptions(['svga', 'alpha', 'mp4', 'vap', 'pag', 'image']))
            ->help(__('Picked by itself from the animation file'));
        MediaTypeForm::autoDetect(['show_img' => 'image_type']);

        // the order: a new gift goes last of its category
        $nextSort = 0;
        if (! $id && isset($categories[(int) $selectedCategoryId])) {
            $nextSort = ((int) Gift::where('gift_category_id', (int) $selectedCategoryId)->max('sort')) + 1;
        }
        $form->text('sort', __('Sort'))->attribute(['inputmode' => 'numeric', 'dir' => 'ltr'])->rules('nullable|integer|min:0|max:255')->default($nextSort)->help(__('Lower numbers appear first'));

        $form->switch('enable', __('Status'))->states(Common::getSwitchStates())->default(1);

        $form->switch('music_gift', trans('music_gift'))->states(Common::getSwitchStates());


        // Before saving, handle validations and model fields
        $form->saving(function (Form $form) {

            if (request()->has('_edit_inline'))
                return;

            // Handle sort shifting to avoid duplicates
            $newSort = (int) $form->input('sort');
            $categoryId = $form->input('gift_category_id');
            $currentId = $form->model()->id;

            if ($categoryId && $newSort > 0) {
                // Check if sort value exists in the same category
                $query = Gift::where('gift_category_id', $categoryId)
                    ->where('sort', '>=', $newSort);

                // Exclude current gift if editing
                if ($currentId) {
                    $query->where('id', '!=', $currentId);
                }

                // Shift all gifts with sort >= newSort
                $query->increment('sort');
            }

            $form->model()->gift_category_id = $categoryId;

            // Legacy per-gift lucky percentages (win_probability/min/mid/max) were
            // removed — the lucky round never read them; economy is central.
            // the level a gift asks for belongs to the gift, whatever section it sits in (0 or empty = open to everybody)
            $vipLevel = (int) $form->input('vip_level');
            $form->model()->vip_level = $vipLevel > 0 ? min($vipLevel, 255) : null;
        });

        $form->saving(function (Form $form) {
            // Content-based whitelist for the icon (img): reject anything the
            // detector cannot identify (replaces the old client-extension check).
            if ($form->img instanceof \Illuminate\Http\UploadedFile
                && \App\Services\Media\MediaUploader::extensionFor($form->img) === null) {
                throw \Illuminate\Validation\ValidationException::withMessages([
                    'img' => [\App\Services\Media\MediaFormats::refusal()],
                ]);
            }

            // image_type describes the show_img animation; detection is
            // content-based (single source of truth: MediaTypeDetector).
            MediaTypeForm::resolveOnSaving($form, 'show_img', 'image_type');
        });

        $form->saved(function (Form $form) {
            // Invalidate the API gift catalog caches on any create/update.
            // (Legacy LuckyGift per-gift row write removed — unused by the lucky round.)
            $this->forgetGiftCatalogCache();
        });

        // Invalidate the API gift catalog caches on delete
        $form->deleted(function (Form $form) {
            $this->forgetGiftCatalogCache();
        });

        // The reward guard moved to GiftObserver::deleting() -
        // gifts have five separate admin delete routes, and a hook on this
        // one form left the other four able to repeat #101.

        return $form;
    }
}
