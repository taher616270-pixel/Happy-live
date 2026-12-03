<?php

namespace Modules\Gifts\Http\Controllers\Web;


use Encore\Admin\Auth\Permission;
use Encore\Admin\Form;

use Encore\Admin\Grid;
use Encore\Admin\Show;
use Modules\Gifts\Entities\GiftCategory;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
use App\Admin\Controllers\MainController;

class GiftCategoryController extends MainController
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
    protected $title = 'GiftCategory';
    public $permission_name = 'gift-categories';




    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Gift Categories'))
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
            ->title(trans('Gift Categories'))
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
            ->title(trans('Gift Categories'))
            ->body($this->form($id)->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('Gift Categories'))
            ->body($this->form()));
    }
    
    /**
     * Update the specified resource in storage.
     */
    public function update($id)
    {
        // #223: was Cache::flush() (whole store) before AND after the update
        // ("Octane fix") — wiped Redis-cached settings, Firebase tokens,
        // scheduler withoutOverlapping locks, every Cache::forever, on a
        // single gift-category save. The actual read-side cache this screen
        // needs to invalidate is the single plain key
        // Api\V1\GiftCategoryController::index() reads (Cache::remember(
        // 'gift_categories:api', ...)) — NOT the 'gift_categories' TAG this
        // file's own clearCache()/sortUpdate() flush below: nothing anywhere
        // in the codebase ever writes a tagged entry under that tag, so
        // those flushes have always been no-ops. Forgetting the real key
        // here, not the tag.
        Cache::forget('gift_categories:api');

        $response = parent::update($id);

        // Force fresh data from database for Octane
        if (function_exists('opcache_reset')) {
            @opcache_reset();
        }

        Cache::forget('gift_categories:api');

        return $response;
    }
    
    /**
     * Clear cache for Octane (called from JavaScript before sorting)
     */
    public function clearCache()
    {
        try {
            // #223: was Cache::tags(['gift_categories'])->flush() — nothing
            // anywhere ever writes a tagged entry under that tag (the real
            // read-side cache is the plain key 'gift_categories:api'), so
            // this button has always been a no-op.
            Cache::forget('gift_categories:api');

            return response()->json([
                'status' => true,
                'message' => 'Cache cleared'
            ]);
        } catch (\Exception $e) {
            \Log::error('GiftCategoryController::clearCache failed', ['error' => $e->getMessage()]);
            return response()->json([
                'status' => false,
                'message' => __('api_responses.something_went_wrong')
            ]);
        }
    }

    /**
     * Handle sort update from grid-sortable extension (for Octane compatibility)
     */
    public function sortUpdate()
    {
        $sorts = request()->input('_sort');
        
        if (empty($sorts)) {
            return response()->json([
                'status' => false,
                'message' => 'No sort data provided'
            ]);
        }
        
        try {
            // #223: was Cache::flush() + cache:clear (whole store) before
            // updating. Scoped to the actual read-side key.
            Cache::forget('gift_categories:api');

            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }

            // Use DB transaction for atomicity
            \DB::beginTransaction();
            
            $updated = 0;
            foreach ($sorts as $sort) {
                // Use raw DB query to bypass Eloquent caching
                $result = \DB::table('gift_categories')
                    ->where('id', $sort['id'])
                    ->update([
                        'sort' => $sort['sort'],
                        'updated_at' => now()
                    ]);
                $updated += $result;
                
            }
            
            \DB::commit();

            // #223: was Cache::flush() + cache:clear (whole store) after
            // updating. Scoped to the actual read-side key.
            Cache::forget('gift_categories:api');

            if (function_exists('opcache_reset')) {
                @opcache_reset();
            }
            
            // Force PHP to clear stat cache
            if (function_exists('clearstatcache')) {
                clearstatcache(true);
            }
            
            return response()->json([
                'status' => true,
                'message' => __('Order updated successfully')
            ])->withHeaders([
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'Expires' => '0'
            ]);
            
        } catch (\Exception $e) {
            \DB::rollBack();

            \Log::error('GiftCategory Sort Update Failed', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);

            return response()->json([
                'status' => false,
                'message' => __('api_responses.something_went_wrong')
            ]);
        }
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        // Force fresh query from database (Octane fix)
        $model = new GiftCategory();
        
        $grid = new Grid($model);
        
        // Enable sortable with custom route
        $grid->sortable();
        
        // Force the grid to always fetch fresh data
        $grid->model()->orderBy('sort', 'asc');
        
        $grid->column('id', __('Id'))->width(50);
        $grid->column('sort', __('Sort Order'))->width(80)->sortable();
        $grid->column('title', __('title'))->display(function ($value) {
            return GiftCategory::adminTitle($value);
        });
        $grid->column('type', __('type'))->display(fn ($type) => e(match ((string) $type) {
            'normal' => __('Normal'),
            'lucky_gift' => __('Lucky gifts'),
            default => (string) $type,
        }));

        $this->extendGrid($grid);
        $grid->disableExport();
        $grid->disableRowSelector();
        
        // Add JavaScript to fix Octane caching issues
        $grid->tools(function ($tools) {
            $tools->append('
            <script>
            $(document).ready(function() {
                console.log("🚀 Octane sortable fix v2 initialized");
                
                // Override the default save handler
                var originalSaveOrder = window.saveOrder;
                
                // Clear cache before sorting starts
                $(".grid-sortable tbody").on("sortstart", function(event, ui) {
                    console.log("⚡ Sort started - clearing cache...");
                    $.ajax({
                        url: "/admin/gift-categories/clear-cache",
                        method: "POST",
                        data: { _token: LA.token },
                        async: false
                    });
                });
                
                // Intercept save order button
                $(document).on("click", ".grid-save-order", function(e) {
                    e.preventDefault();
                    e.stopPropagation();
                    
                    console.log("💾 Saving order with Octane fix...");
                    
                    var $btn = $(this);
                    var sorts = [];
                    
                    // Collect sort data
                    $(".grid-sortable tbody tr").each(function(index) {
                        sorts.push({
                            id: $(this).data("id"),
                            sort: index + 1
                        });
                    });
                    
                    console.log("📊 Sort data:", sorts);
                    
                    // Send to custom endpoint with Octane fixes
                    $.ajax({
                        url: "/admin/gift-categories/sort-update",
                        method: "POST",
                        data: {
                            _token: LA.token,
                            _sort: sorts
                        },
                        cache: false,
                        headers: {
                            "Cache-Control": "no-cache, no-store, must-revalidate",
                            "Pragma": "no-cache",
                            "Expires": "0"
                        },
                        success: function(response) {
                            console.log("✅ Sort saved:", response);
                            
                            $.pjax.reload("#pjax-container");
                            
                            toastr.success(response.message || ' . json_encode(__('Order saved successfully')) . ');

                        },
                        error: function(xhr) {
                            console.error("❌ Sort failed:", xhr);
                            toastr.error(' . json_encode(__('Failed to save order')) . ');
                        }
                    });
                    
                    return false;
                });
                
                console.log("✅ Octane handlers ready");
            });
            </script>
            ');
        });
        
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
        $show = new Show(GiftCategory::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('sort', __('Sort'));
        $show->field('title', __('Title'));
        $show->field('type', __('Type'));
        $show->field('created_at', __('Created at'));
        $show->field('updated_at', __('Updated at'));

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form($id = null)
    {
        $form = new Form(new GiftCategory());

        // ONE title, typed in the panel's default language (the other languages come from the translation page); the column keeps one text per language
        $default = \App\Support\I18n\DefaultLanguageText::code();
        $stored = $id ? (array) (GiftCategory::query()->find($id)?->title ?? []) : [];
        $form->text('title_text', __('Title'))
            ->required()
            ->rules('required|string|max:191')
            ->default((string) ($stored[$default] ?? ''));
        $form->ignore(['title_text']);

        // Type field
        $form->select('type', __('Type'))->options([
            'normal'     => __('Normal'),
            'lucky_gift' => __('Lucky gifts'),
        ])->default('normal')->rules('nullable|in:normal,lucky_gift');

        // empty: the category goes last (the observer numbers it)
        $form->number('sort', __('sort'))
            ->rules('nullable|integer|min:1');

        // Save titles back as array
        $form->saving(function (Form $form) {
            // the default language's text goes in its own slot; the texts of the other languages stay as they are
            $default = \App\Support\I18n\DefaultLanguageText::code();
            $titles = (array) ($form->model()->title ?? []);
            $titles[$default] = trim((string) request()->input('title_text', ''));
            $form->model()->title = $titles;
            // the order column is NOT NULL and the observer numbers a new row only: an edit that leaves the order empty keeps the one it has
            if (blank($form->input('sort')) && $form->model()->exists) {
                $form->input('sort', $form->model()->sort);
            }
            if (blank($form->type)) {
                $form->model()->type = 'normal';
            }
            
            // #223: was Cache::tags(['gift_categories'])->flush() — same
            // no-op tag as clearCache()/update() above; forgets the real key.
            Cache::forget('gift_categories:api');
        });

        // the translation page lists the title: its source is the English text (what i18n:sync reads from the column) or, with none, the default language's
        $form->saved(function (Form $form) {
            $model = $form->model();
            $titles = (array) $model->title;
            $text = trim((string) ($titles['en'] ?? '')) !== '' ? (string) $titles['en'] : (string) ($titles[\App\Support\I18n\DefaultLanguageText::code()] ?? '');
            if ($text !== '') {
                \Illuminate\Support\Facades\DB::transaction(fn () => \App\Support\I18n\ContentKeys::ensure('gift_categories', $model->getKey(), 'title', $text, 'gifts'));
            }
        });

        return $form;
    }
}
