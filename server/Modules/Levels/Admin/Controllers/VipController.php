<?php

namespace Modules\Levels\Admin\Controllers;

use Encore\Admin\Auth\Permission;
use Modules\Levels\Entities\LevelTier;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Encore\Admin\Layout\Content;

use App\Services\AppFeatureService;
use App\Admin\Controllers\MainController;

/**
 * User-level ladders admin ("Level List", uri vips).
 *
 * Despite the name, the shared `vips` table holds LEVEL ladders, not the VIP
 * product. Type map (verified against the live demo DB 2026-08-19):
 *   type=1  user RECEIVER levels "Charisma" (tab Appreceived)
 *   type=2  user SENDER levels "Wealth/honor" (default tab Appsender)
 *   type=5  charge levels: the levels-charge add-on's (tab Appcharge while it is installed, and its ChargeVipController, uri charge-vips)
 *
 * The paid VIP product lives elsewhere: `ovips` (OVip) + `wares` get_type=1
 * (WareVipController).
 */
class VipController extends MainController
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

    public $permission_name = 'level';
    public $hiddenColumns = [];

    public function __construct()
    {
        // a middleware, not a call here: building the controller (route:list) must not 403 while the levels switch is closed
        $this->middleware(function ($request, $next) {
            (new AppFeatureService)->validateStatusEnable("levels");

            return $next($request);
        });
    }

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Level List'))
            ->body($this->grid()));
    }

    /** The ladder the page is on, in words: the page title says which level it edits instead of a bare «Level». */
    private function ladderTitle(): string
    {
        $charge = \App\Support\FeatureCalls::has('levels_charge.users_level');

        return match (request('tab', 'Appsender')) {
            'Appreceived' => __('Attraction level'),
            'Appcharge' => $charge ? __('Charge level') : __('Wealth level'),
            default => __('Wealth level'),
        };
    }

    /**
     * Replace the default create button so the form opens pre-locked to the
     * grid's own level type instead of defaulting to the sender type.
     */
    protected function typedCreateButton(Grid $grid, string $tab): void
    {
        $grid->disableCreateButton();
        // a ladder with no level yet says so and offers the add button, like any empty list
        \App\Admin\Grid\KitEmpty::set($grid, __('No levels yet'), __('Add the first level of this ladder and it will show here.'), admin_url('vips/create?tab=' . $tab), __('Add :level', ['level' => mb_strtolower($this->ladderTitle())]));
        $grid->tools(function (Grid\Tools $tools) use ($tab) {
            $tools->append('<a href="' . admin_url('vips/create?tab=' . $tab) . '" class="pnl-btn pnl-btn--sm pnl-btn--primary">
            <i class="fa fa-plus"></i>&nbsp;' . e(__('Add :level', ['level' => mb_strtolower($this->ladderTitle())])) . '</a>');
        });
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
            ->title(trans('level'))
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
            ->title($this->ladderTitle())
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title($this->ladderTitle())
            ->body($this->form()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new LevelTier());

        // Sort by type desc then exp asc
        $grid->model()->orderByDesc('type')->orderBy('exp');

        // Filter model by selected tab. Only the three level products live on
        // this page (owner 2026-08-09): Wealth/Sender (2), Charisma/Receiver (1),
        // Charge (5).
        // the Appcharge tab is the levels-charge add-on's: it is offered, and answers type 5, only while the add-on is installed
        $chargeTab = \App\Support\FeatureCalls::has('levels_charge.users_level');

        $grid->model()->when(request('tab', 'Appsender'), function ($query, $tab) use ($chargeTab) {
            switch ($tab) {
                case 'Appreceived':
                    $query->where('type', 1);
                    break;
                case 'Appcharge':
                    $query->where('type', $chargeTab ? 5 : 2);
                    break;
                case 'Appsender':
                default:
                    $query->where('type', 2);
                    break;
            }
        });

        // Tabs at top rendered from the Blade view
        $grid->header(function () use ($chargeTab) {
            $tabs = [
                'Appsender' => __('AppSender'),
                'Appreceived' => __('AppReceived'),
            ];
            if ($chargeTab) {
                $tabs['Appcharge'] = __('AppCharge');
            }

            // Render the Blade view with tabs data
            return view('levels::admin.tabs', compact('tabs'));
        });

        // Other grid settings
        $grid->quickSearch();
        $this->typedCreateButton($grid, in_array(request('tab', 'Appsender'), ['Appsender', 'Appreceived', 'Appcharge'], true) ? request('tab', 'Appsender') : 'Appsender');

        $grid->column('level', __('Level'))->editable();

        $grid->column('exp', __('Exp'))->display(function ($column, Grid\Column $value) {
            return number_format($value->getOriginal());
        })->editable();

        $grid->column('img', __('Image'))->display(function ($img) {
            return \App\Admin\Support\GridImage::productPath($img, $this->id);
        });

        // the Rewards button of every level of the two ladders that pay rewards (the charge ladder pays none)
        if (LevelRewardOpenController::mayOpen()) {
            // the levels that already have their own interval, read once for the page (not one read per row)
            $own = \Modules\Levels\Entities\LevelInterval::query()->whereColumn('min', 'max')->whereIn('type', LevelRewardOpenController::TYPES)
                ->orderByDesc('id')->get(['id', 'type', 'min'])->mapWithKeys(fn ($i) => [$i->type . ':' . $i->min => $i->id])->all();
            $mayCreate = LevelRewardOpenController::mayCreate();
            $grid->column('rewards', __('Rewards'))->display(function () use ($own, $mayCreate) {
                if (! in_array((int) $this->type, LevelRewardOpenController::TYPES, true)) {
                    return '';
                }
                $label = e(__('Rewards'));
                $id = $own[$this->type . ':' . $this->level] ?? null;
                if ($id !== null) {
                    return '<a href="' . e(admin_url('reward_level_interval/' . $id)) . '" class="pnl-btn pnl-btn--sm pnl-btn--secondary">' . $label . '</a>';
                }
                if (! $mayCreate) {
                    return '';
                }

                return '<form method="POST" action="' . e(admin_url('level-rewards/' . $this->id)) . '" style="margin:0">' . csrf_field()
                    . '<button type="submit" class="pnl-btn pnl-btn--sm pnl-btn--secondary">' . $label . '</button></form>';
            });
        }

        // Any custom grid extensions
        $this->extendGrid($grid);

        // No export button
        $grid->disableExport();
        $grid->disableCreateButton();
        // one add button only (the typed «Add wealth level» of typedCreateButton): the second «New» button is gone
        $grid->tools(function (Grid\Tools $tools) {
            $tools->append('<a href="' . admin_url('level-bulk-images') . '" class="pnl-btn pnl-btn--sm pnl-btn--secondary">
            <i class="fa fa-picture-o"></i>&nbsp;' . e(trans('Bulk create levels with images')) . '</a>');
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
        $show = new Show(LevelTier::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('type', __('Type'))->number();
        $show->field('level', __('Level'))->number();
        $show->field('exp', __('Exp'))->number();
        $show->field('img', __('Image'))->image();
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
        $form = new Form(new LevelTier());
        $this->disableFormTools($form);

        $tabToTypeMap = [
            'Appsender' => 2,   // honor
            'Appreceived' => 1, // receiver
            'Appcharge' => 5,   // charge
        ];
        // ?tab=Appcharge on a form is the add-on's too: without it the tab is unknown and the form falls back to the default type
        if (! \App\Support\FeatureCalls::has('levels_charge.users_level')) {
            unset($tabToTypeMap['Appcharge']);
        }

        $currentTab = request('tab', 'Appsender');
        $currentType = $tabToTypeMap[$currentTab] ?? 2; // Default to 2 if tab not found

        if ($form->isCreating()) {
            $form->hidden('type')->default($currentType);

            $typeLabels = [
                1 => __('receiver'),
                2 => __('honor'),
                5 => __('charge'),
            ];
            $form->display('type_display', __('Type'))->default($typeLabels[$currentType]);
        } else {
            $form->select('type', __('Type'))->options([
                1 => __('receiver'),
                2 => __('honor'),
                5 => __('charge'),
            ]);
        }

        $form->number('level', __('Level'))->required();
        $form->number('exp', __('Exp'))->help(__('levels::form.exp_help'));
        $form->file('img', __('Image'))->removable()->rules('required');
        
        $form->footer(function ($footer) {
            $footer->disableReset();        // Disables the "Reset" button
            $footer->disableViewCheck();    // Disables the "View" checkbox
            $footer->disableEditingCheck(); // Disables the "Continue editing" checkbox
            $footer->disableCreatingCheck(); // Disables the "Continue creating" checkbox
        });

        return $form;
    }
}
