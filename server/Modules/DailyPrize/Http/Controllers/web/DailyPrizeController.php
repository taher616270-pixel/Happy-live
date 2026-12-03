<?php

namespace Modules\DailyPrize\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Modules\DailyPrize\Entities\DailyGift;
use Modules\DailyPrize\Support\PrizeTypes;

class DailyPrizeController extends MainController
{
    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title = 'daily login gift';
    public $permission_name = 'daily-gift';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('daily login gift'))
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
            ->title(trans('daily login gift'))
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

        $form = $this->form()->edit($id);

        return parent::edit($id, $content
            ->title(trans('daily login gift'))
            ->body($form));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('daily login gift'))
            ->body($this->form()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $type = request('type');
        $grid = new Grid(new DailyGift());
        $grid->model()->where('type', $type)->orderBy('order');
        // $grid->column('order', __('Order'))->editable();
        $grid->column('order', __('days'))
            ->display(function ($order) {
                $days = [
                    1 => __('first_day'),
                    2 => __('second_day'),
                    3 => __('third_day'),
                    4 => __('fourth_day'),
                    5 => __('fifth_day'),
                    6 => __('sixth_day'),
                    7 => __('seventh_day'),
                ];
                return $days[$order] ?? $order;
            });

        $grid->column('gift_type', __('Prize'))->display(fn ($type) => PrizeTypes::offered()[$type] ?? __('Not available on this server'));
        if (request()->filled('_export_')) {
            $grid->column('details', __('gift details'))->display(function () {
                if ($this->gift_type === 'coins') {
                    return $this->target;
                }
                $label = $this->prizeLabel();

                return $label ? ($label['name'] ?? '') . ' (' . __('id') . ': ' . $this->target . ')' : __('Not Found');
            });
        }

        $grid->column('image', __('image'))->display(function () {
            $path = $this->gift_type === 'coins' ? 'coin.png' : ($this->prizeLabel()['image'] ?? '');

            if (request()->filled('_export_')) {
                return '=IMAGE("' . getImagePath($path) . '","flag",1)';
            }

            return \App\Admin\Support\GridImage::product(getImagePath($path), $this->id);
        });

        $grid->column('expire', __('expire'));
        $grid->actions(function ($actions) {

            $actions->disableView();
        });

        $grid->tools(fn (Grid\Tools $tools) => $tools->append(\Illuminate\Support\Facades\Blade::render('<x-panel.button icon="fa fa-arrow-left" :href="$url">{{ $text }}</x-panel.button>', ['url' => url('admin/daily-gift-types'), 'text' => __('back')])));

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
        $show = new Show(DailyGift::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('type', __('Type'));
        $show->field('order', __('Order'));
        $show->field('gift_type', __('Gift type'));
        $show->field('target', __('daily_prize_target_label'));
        $show->field('expire', __('Expire'));

        return $show;
    }

    public function update($id)
    {
        $id = request()->route('id');
        $response = $this->form()->update($id);

        if ($response instanceof \Illuminate\Http\RedirectResponse) {
            $errors = session()->get('errors');
            if ($errors) {
                info('Validation errors: ', $errors->all());
            }
            return $response;
        }

        $type = request()->route('type');
        admin_toastr(__('admin.save_succeeded'));
        return redirect()->route('admin.daily-gifts.index', ['type' => $type]);
    }


    protected function form()
    {
        $form = new Form(new DailyGift());
        $this->disableFormTools($form);

        $typeId = request()->route('type');
        $orderId = request()->route('id');

        $form->select('order', __('order'))->options([
            1 => __('first_day'),
            2 => __('second_day'),
            3 => __('third_day'),
            4 => __('fourth_day'),
            5 => __('fifth_day'),
            6 => __('sixth_day'),
            7 => __('seventh_day'),
        ])->rules('required|unique:daily_gifts,order,' . $orderId . ',id,type,' . $typeId);

        $giftTypes = PrizeTypes::offered();

        $giftType = $form->select('gift_type', __('Gift type'))->options($giftTypes)->rules('required');
        foreach ($giftTypes as $type => $name) {
            // a type is only in the list while the feature that owns it is on, so its picker is never drawn without it
            $giftType->when($type, function () use ($form, $type, $name) {
                if ($picker = PrizeTypes::picker($type)) {
                    $form->belongsTo($picker['field'], $picker['selectable'], $picker['label']);
                } else {
                    $form->number(PrizeTypes::field($type), $name);
                }
            });
        }
        // one field for every type that has days: inside each when() it would be posted once per type and the last copy would win
        if ($withDays = PrizeTypes::typesWithDays()) {
            $giftType->when('in', $withDays, function () use ($form) {
                $form->duration('expire', __('expire'));
            });
        }

        $form->saving(function (Form $form) {
            $type = (string) $form->gift_type;
            if (! array_key_exists($type, PrizeTypes::offered())) {
                return;
            }
            $target = request(PrizeTypes::field($type));
            $expire = PrizeTypes::hasDays($type) ? $form->expire : null;
            if (! PrizeTypes::hasDays($type)) {
                $form->expire = null;
            }

            $errors = collect(PrizeTypes::refusal($type, $target, $expire))->flatten()->all();
            if ($errors !== []) {
                admin_error(__('Validation error'), implode(' / ', array_map('e', $errors)));

                return back();
            }
        });

        return $form;
    }


    public function store()
    {
        $data = request()->all();

        $type = request()->route('type');
        $data['type'] = $type;

        $giftType = (string) ($data['gift_type'] ?? '');
        $data['target'] = $data[PrizeTypes::field($giftType)] ?? null;
        $data['expire'] = PrizeTypes::hasDays($giftType) ? ($data['expire'] ?? null) : null;

        validator($data, [
            'type' => 'required|string',
            'order' => 'required|unique:daily_gifts,order,NULL,id,type,' . $type,
            'gift_type' => 'required|in:' . implode(',', array_keys(PrizeTypes::offered())),
            'target' => 'required',
        ])->validate();

        if (($problems = PrizeTypes::refusal($giftType, $data['target'], $data['expire'])) !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($problems);
        }

        DailyGift::create([
            'type' => $data['type'],
            'order' => $data['order'],
            'gift_type' => $data['gift_type'],
            'target' => $data['target'],
            'expire' => $data['expire'],
        ]);

        admin_toastr(__('admin.save_succeeded'));

        return redirect()->route('admin.daily-gifts.index', ['type' => $type]);
    }
}
