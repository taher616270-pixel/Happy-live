<?php

namespace App\Admin\Controllers;


use Encore\Admin\Auth\Permission;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Show;
use App\Helpers\Common;
use App\Models\DeleteAccount;
use Encore\Admin\Layout\Content;
use Encore\Admin\Controllers\AdminController;

// class DeleteAccountController extends AdminController
class DeleteAccountController extends MainController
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
   
     public $permission_name = 'delete-account-details';
    /** the reasons are listed on the Account Settings page: an old link to this list (the tab it used to be) lands there, a toast kept */
    public function index(Content $content)
    {
        Permission::check('browse-' . $this->permission_name);
        session()->reflash();

        return redirect(admin_url('account-settings'));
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
        return  parent::show($id,$content
            ->title(trans('delete-accounts'))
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
        return parent::edit($id,$content
            ->title(trans('delete-accounts'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('delete-accounts'))
            ->body($this->form()));
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    public function reasonsGrid(): Grid
    {
        $grid = new Grid(new DeleteAccount());
        $grid->setResource(admin_url('delete-accounts'));
        \App\Admin\Support\GridSearch::over($grid, ['title']);

        // the reason and its row actions: the id says nothing to an admin, and the picture is optional (most reasons have none), so its column is drawn only when one has it
        $grid->column('title', __('Reason'))->display(fn () => e(\App\Support\I18n\Translated::of($this, 'title')));
        if (DeleteAccount::query()->whereNotNull('image')->where('image', '!=', '')->exists()) {
            $grid->column('image', __('Image'))->image('', 50);
        }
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
        $show = new Show(DeleteAccount::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('title', __('Title'));
        $show->field('image', __('Image'));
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
        $form = new Form(new DeleteAccount());
        $this->disableFormTools($form);
        $form->textarea('title', __('Title'))->required()->rules('string|max:5000');
        // Reasons are text; the picture is optional and most reasons have none.
        $form->image("image", __("Image"));

    
        return $form;
    }
}
