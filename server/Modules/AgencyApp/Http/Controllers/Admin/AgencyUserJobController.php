<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use App\Models\User;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Modules\AgencyApp\Entities\AgencyUserJob;
use App\Admin\Controllers\MainController;

class AgencyUserJobController extends MainController
{
    use HasResourceActions;
    public $permission_name = 'agencyUserJob';
    public $hiddenColumns = [

    ];

    public function index(Content $content)
    {
        return $content
            ->header(trans('admin.index'))
            ->description(trans('admin.description'))
            ->body($this->grid());
    }
    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return $this->form()->store();
    }
    protected function grid()
    {
        $agency_id = \request('agency_id');
        $grid = new Grid(new AgencyUserJob());
        $grid->model ()->where('agency_id',$agency_id)->orderByDesc ('id');
        $grid->column('agency.name',__('agency'));
        $grid->column('agency_id',__('agency id'));
        $grid->column('user.name',__('user'));
        $grid->column('user.uid',__('user id'));
        $grid->column('type',__('type'));

        $grid->disableCreateButton();

        $grid->tools(function (Grid\Tools $tools){
            $url = '/admin/agency-user-job/'.request('agency_id').'/create';
            $create_new = __('agencyapp::admin.create_new');
            $button = \Modules\AgencyApp\Admin\Support\GridCells::button($url, $create_new, 'fa fa-plus', 'primary', 'sm');
            $tools->append($button);
        });
        // No edit action: this resource has no update route and never had one,
        // so an edit link would only lead to a form with nowhere to submit.
        $grid->actions(function ($actions) {
            $actions->disableEdit();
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
        $show = new Show(AgencyUserJob::findOrFail($id));
        $this->extendShow ($show);
        return $show;
    }

    protected function form()
    {
        $users=User::query()->where('agency_id',request('agency_id'))->pluck('name', 'id')->toArray();
        $form = new Form(new AgencyUserJob);
        $form->hidden('agency_id')->value(request('agency_id'));
        $form->select('user_id', __('user id'))->options ($users);
        $form->select('type', __('type'))->options ([
            'requestManger'=>'Request Manger'
        ] );

        return $form;
    }
}
