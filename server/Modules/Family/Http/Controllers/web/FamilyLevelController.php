<?php

namespace Modules\Family\Http\Controllers\web;

use App\Admin\Controllers\MainController;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use Modules\Family\Entities\FamilyLevel;
use Encore\Admin\Layout\Content;
use Encore\Admin\Auth\Permission;
use App\Services\AppFeatureService;
use Encore\Admin\Controllers\HasResourceActions;

class FamilyLevelController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    use HasResourceActions;
    public $permission_name = 'families-level';
    public $hiddenColumns = [];
    public function __construct()
    {
        (new AppFeatureService)->validateStatusEnable("families");
    }

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('family levels'))
            ->body($this->grid()));
    }

    public function edit($id, Content $content)
    {
        return parent::edit($id, $content
            ->title(trans('family levels'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('family levels'))
            ->body($this->form()));
    }
    public function show($id, Content $content)
    {
        return parent::show($id, $content
            ->title(trans('family levels'))
            ->body($this->detail($id)));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new FamilyLevel);

        $grid->id(__('ID'));
        $grid->column('name', __('level'))->display(function ($name) {
            $path = @$this->img;
            $defaultImage = asset("images/level.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            // Check if the image exists
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            return \Illuminate\Support\Facades\Blade::render(
                '<x-panel.avatar :src="$src" :name="$name" /> <strong>{{ $name }}</strong>',
                ['src' => $url, 'name' => (string) $name]
            );
        });
        $grid->column('bg_img', __('Level background'))->display(function ($path) {
            return (string) $path === '' ? '-' : \App\Admin\Support\GridImage::productPath($path, 'famlvlbg' . $this->id);
        });
        $grid->column('exp', __('exp'));
        $grid->column('members', __('number of people'));
        $grid->column('admins', __('number of admins'));

        $grid->actions(function ($actions) {
            $actions->disableView();
        });
        $grid->disableExport();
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
        $show = new Show(FamilyLevel::findOrFail($id));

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
        $form = new Form(new FamilyLevel);
        $this->disableFormTools($form);

        // no ID box: the number of a level is made by the database, nobody types it
        // one box, in the panel's default language; the other languages are the translation screen's
        $form->text('name', __('Level name'))->rules(['required', 'string', 'max:191'])
            ->help(__('The name of the level, in the panel language. The other languages come from the translation screen.'));
        $form->image('img', __('Level picture'))
            ->help(__('The small picture of the level, shown next to the family name.'));
        $form->image('bg_img', __('Level background'))
            ->help(__('The picture under the family card in the small profile (for example a purple one for level 1).'));
        $form->number('exp', __('Experience to reach the level'))
            ->rules(['required', 'integer', 'min:0', 'max:9000000000000000'])
            ->help(__('The family experience (the gifts its members receive) that brings the family to this level.'));
        $form->number('members', __('number of people'))
            ->help(__('How many people a family of this level can hold.'));
        $form->number('admins', __('number of admins'))
            ->help(__('How many admins a family of this level can have.'));

        return $form;
    }
}
