<?php

namespace Modules\Moment\Http\Controllers\web;

use App\Admin\Grid\KitCell;
use App\Admin\Controllers\MainController;
use App\Admin\Presenters\UserPresenter;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Modules\Moment\Entities\Moment;
use Modules\Moment\Entities\ReportMoment;

class ReportMomentController extends MainController
{
    /**
     * Title for current resource.
     *
     * @var string
     */

    public $permission_name = 'report-moment';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('report-moments'))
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
        return $content
            ->title(trans('report-moments'))
            ->body($this->detail($id));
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
        return $content
            ->title(trans('report-moments'))
            ->body($this->form()->edit($id));
    }

    public function create(Content $content)
    {
        return $content
            ->title(trans('report-moments'))
            ->body($this->form());
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */



    protected function grid()
    {
        $grid = new Grid(new ReportMoment());
        $grid->model()->whereHas('moment')->orderByDesc('id');
        // profile, country and the levels are other features' relations on the user: asked for only when that feature put them there
        $related = ['profile:user_id,avatar', 'country', 'senderLevel', 'receiverLevel'];
        $grid->model()->with([
            'moment' => fn($query) => $query->withExists(['likes', 'comments']),
            'reporter',
            'reportedUser',
            ...\App\Support\KnownRelations::onRelated(ReportMoment::class, 'reporter', $related, 'reporter.'),
            ...\App\Support\KnownRelations::onRelated(ReportMoment::class, 'reportedUser', $related, 'reportedUser.'),
        ]);

        $grid->column('id', __('Id'));

        $grid->column('name', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->reporter);
        });

        $grid->column('name', __('Reported User'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->reportedUser);
        });







        $grid->column('moment_id', __('View Moment'))->modal(__('moment'), function ($model) {
            return self::momentShow($model->moment);
        });

        $grid->column('description', __('Description'))->display(fn ($description) => \Modules\Moment\Admin\DescriptionCell::html($description));



        // The app files the category as Arabic text (اباحية / تنمر / عنف / اخري),
        // stored as-is. Read it in the moderator's language; the rows stay untouched.
        $grid->column('type', __('Type'))->display(fn ($type) => self::categoryCell($type));
        // the button shows to who may press it - the condition used to be inverted (shown to everyone WITHOUT the permission, hidden from the rest)
        if (Admin::user()->can('*') || Admin::user()->can('delete-' . $this->permission_name)) {
            $grid->column(__('redirect_button'))->display(function () {
                $delete_moment = __('Delete moment');
                // a POST form with the CSRF token: deleting a moment is never a link
                $url = route('admin.delete-moment', ['moment_id' => $this->moment_id, 'id' => $this->id]);

                return '<form method="POST" action="' . e($url) . '" data-confirm="' . e(__('Are you sure?')) . '">'
                    . csrf_field()
                    . \Illuminate\Support\Facades\Blade::render('<x-panel.button variant="danger" size="sm" type="submit" data-busy>{{ $label }}</x-panel.button>', ['label' => $delete_moment])
                    . '</form>';
            });
        }
        $this->extendGrid($grid);
        $grid->disableCreateButton();
        return $grid;
    }

    public static function momentShow(Moment $moment)
    {
        $show = new Show($moment);

        $show->field('img', __('Image'))->unescape()->as(function ($img) {
            if (!$img) {
                return '<span class="pnl-text-muted">' . e(__('No Image Available')) . '</span>';
            }

            return \App\Admin\Support\GridImage::productPath($img, '', \App\Admin\Support\GridImage::KIND_IMAGE, \App\Admin\Support\GridImage::SIZE_LG);
        });

        $show->panel()->tools(function ($tools) {
            $tools->disableEdit();
            $tools->disableList();
            $tools->disableDelete();
        });

        return $show;
    }



    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(ReportMoment::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('moment_id', __('Moment id'));
        $show->field('Reporter_id', __('Reporter id'));
        $show->field('Reported_id', __('Reported id'));
        $show->field('description', __('Description'));
        // Show escapes as() output itself; only the translation is decided here.
        $show->field('type', __('Type'))->as(fn ($type) => self::categoryText($type));
        $show->field('created_at', __('Created at'));
        $show->field('updated_at', __('Updated at'));

        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new ReportMoment());
        $this->disableFormTools($form);

        $form->number('moment_id', __('Moment id'));
        $form->number('Reporter_id', __('Reporter id'));
        $form->number('Reported_id', __('Reported id'));
        $form->text('description', __('Description'));
        $form->text('type', __('Type'));

        return $form;
    }

    /**
     * The category in the moderator's language, as plain text. `type` is free
     * text any app user can send, so it is only a translation KEY when it
     * resolves to a string: a value like `validation` names a whole lang group
     * and __() would hand back an array.
     */
    public static function categoryText($type): string
    {
        if (!is_string($type) || $type === '') {
            return is_scalar($type) ? (string) $type : '';
        }
        $translated = __($type);

        return is_string($translated) ? $translated : $type;
    }

    /** Grid cells are raw HTML in laravel-admin: user text must be escaped here. */
    public static function categoryCell($type): string
    {
        return e(self::categoryText($type));
    }
}
