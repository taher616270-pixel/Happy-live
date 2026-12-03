<?php

namespace Modules\Levels\Admin\Controllers;


use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Encore\Admin\Layout\Content;
use App\Support\Rewards\RewardPickers;
use App\Admin\Controllers\MainController;
use Encore\Admin\Controllers\HasResourceActions;
use Modules\Levels\Entities\RewardLevelInterval;

class RewardLevelIntervalController extends MainController
{
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'RewardLevelInterval';
    public $permission_name = 'reward-level-interval';

    use HasResourceActions;

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Level Rewards'))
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
        // the url is reward_level_interval/{level_interval_id}/{id}: the first route parameter is the interval's, the reward is `id`
        $id = request()->route('id');

        return parent::show($id, $content
            ->title(trans('Level Rewards'))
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
        $id = request()->route('id');

        return parent::edit($id, $content
            ->title(trans('Level Rewards'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('Level Rewards'))
            ->body($this->form()));
    }

    public function update($id)
    {
        $id = request()->route('id');
        return $this->form()->update($id);
    }

    public function destroy($id)
    {
        return parent::destroy(request()->route('id'));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $level_interval = request('level_interval_id');
        $grid = new Grid(new RewardLevelInterval());

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('type', __('type'))->select([
                    "vip" => __('vip'),
                    'coins' => __('coins'),
                    "ware" => __("ware"),

                ]);
            });
        });
        $grid->model()->with(array_values(array_filter(['ware', 'vip', 'badge', 'badge.images'],
            fn ($relation) => RewardLevelInterval::hasTargetRelation($relation))))->where('level_interval_id', $level_interval)->where('type', '!=', 'achievement');   // a medal is no reward type: an old row of it is not listed
        $grid->column('id', __('Id'));
        $grid->column('type', __('Type'));
        $grid->column('gift_id', __('Rewards'))->display(function () {
            if ($this->type == "ware") {
                return @$this->ware->name;
            } elseif ($this->type == "vip") {
                return @$this->vip->name;
            } elseif ($this->type == "coins") {
                return @$this->target;
            }
        });

        $grid->column('image', __('image'))->display(function ($path) {
            if ($this->type == 'ware') {
                $ware = $this->ware;
                $path = $ware->img2 ?? ($ware->show_img ?? "");
            } elseif ($this->type == 'vip') {
                $vips = $this->vip;
                $path = $vips->img ?? '';
            } elseif ($this->type == 'badge') {
                $path = @$this->badge?->images?->firstWhere('language', app()->getLocale())?->image ?? '';
            } elseif ($this->type == 'coins') {
                $path = 'coin.png';
            } else {
                $path = '';
            }

            /** @var Gift $this */
            $url = getImagePath($path);
            return \App\Admin\Support\GridImage::product($url, $this->id);
        });

        $grid->tools(function (Grid\Tools $tools) {
            $url = '/admin/level-intervals';
            $button = '<a href="' . $url . '" class="pnl-btn pnl-btn--sm pnl-btn--primary"><i class="fa fa-go"></i>&nbsp;&nbsp;' . __("back") . '</a>';
            $tools->append($button);
        });
        $this->extendGrid($grid);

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
        $show = new Show(RewardLevelInterval::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('type', __('Type'));
        $show->field('target', __('Target'));

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new RewardLevelInterval());
        $form->html('<div class="full-column-width">');
        $form->hidden('level_interval_id')->value(request('level_interval_id'));

        // The types on offer are the ones a feature registered a picker for (a base without the store has no ware); coins are paid by the wallet, so they are on offer only while it answers.
        $pickers = app(RewardPickers::class)->all();
        $options = array_filter(
            ['ware' => __('ware'), 'vip' => __('vip'), 'coins' => __('coins')],
            fn ($label, $type) => $type === 'coins' ? \App\Support\FeatureCalls::has('wallet.credit_coins') : isset($pickers[$type]),
            ARRAY_FILTER_USE_BOTH
        );
        $select = $form->select('type', __('Reward type'))->options($options);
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
            ->rules('required')
            // ONE field for every type that has it (#703): inside each when() it was posted once per type and the last copy won
            ->when('in', array_values(array_intersect(['ware', 'vip'], array_keys($options))), function () use ($form) {
                $form->duration('expire', __('expire'));
            });
        $form->html('</div>');

        $form->saving(function (Form $form) {
            $type = $form->type;
            $errors = [];

            switch ($type) {
                case 'ware':
                    if (!$form->target1) $errors[] = __('wares') . ' ' . __('is required');
                    if (empty($form->expire) || !is_numeric($form->expire)) $errors[] = __('expire') . ' ' . __('is required and must be numeric');
                    break;
                case 'vip':
                    if (!$form->target2) $errors[] = __('vips') . ' ' . __('is required');
                    if (empty($form->expire) || !is_numeric($form->expire)) $errors[] = __('expire') . ' ' . __('is required and must be numeric');
                    break;
                case 'coins':
                    if (empty($form->target3) || !is_numeric($form->target3)) $errors[] = __('coins') . ' ' . __('is required and must be numeric');
                    $form->expire = null;
                    break;
            }

            if (count($errors)) {
                admin_error(__('Validation error'), implode('<br>', $errors));
                return back();
            }
        });
        $form->tools(function (Form\Tools $tools) {
            $url = '/admin/reward_level_interval/' . request('level_interval_id');
            $button = '<a href="' . $url . '" class="pnl-btn pnl-btn--sm pnl-btn--primary"><i class="fa fa-go"></i>&nbsp;&nbsp;' . __("back") . '</a>';
            $tools->append($button);
            if (request()->is('*edit*')) {
                $tools->disableDelete();
            }
        });


        return $form;
    }
}
