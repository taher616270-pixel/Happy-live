<?php

namespace Modules\PaymentGateways\Admin\Controllers;

use App\Admin\Controllers\MainController;

use App\Helpers\Common;
use Modules\Wallet\Entities\CoinLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;

class CoinLogController extends MainController
{

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return parent::store();
    }
    use HasResourceActions;
    public function title()
    {
        return __('Coin purchases');
    }

    public $permission_name = 'coin-logs';
    public $hiddenColumns = [

    ];

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new CoinLog);
        $grid->model ()->with('user:id,uid')->where ('status',1);
        $grid->filter (function (Grid\Filter $filter){
            $filter->expand ();
            $filter->column(1/2, function ($filter) {
                $filter->notEqual('uid',__ ('uid'));
                $filter->notEqual('created_at',__('from'))->date();
                $filter->notEqual('updated_at',__('to'))->date();
            });
            $filter->column(1/2, function ($filter) {
                $filter->like('method',__ ('method'));
            });
        });
        if (request ('uid')){
            $user = User::where('uid', request('uid'))->first();
            if ($user) {
                $grid->model()->where('user_id', $user->id);
            } else {
                $grid->model()->whereRaw('1=0');
            }
        }
        if (request ('created_at')){
            $grid->model ()->where ('created_at','>=',request ('created_at'));
        }
        if(request ('updated_at')){
            $grid->model ()->where ('created_at','<=',request ('updated_at'));
        }
        $grid->model ()->where ('method','strip');
        $grid->id('ID');
        $grid->paid_usd(__('paid usd'));
        $grid->obtained_coins(__('obtained coins'));
        $grid->user_id(__('user id'));
        $grid->column('uid',__('user uid'))->display (function (){
            return $this->user?->uid;
        });
        $grid->method(__('method'));
//        $grid->donor_id(__('donor id'));
//        $grid->donor_type(__('donor type'));
        $grid->column('status',__('status'))->using ([0=>__ ('unpaid'),1=>__ ('paid')]);
        $grid->trx(__('trx_no'));
        $grid->pid(__('payment id'));
        $grid->column('created_at',__ ('admin.created_at'))->display (function (){
            return $this->created_at->format('Y-m-d');
        });
        $grid->disableCreateButton ();
        $grid->disableActions ();
        $this->extendGrid ($grid);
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
        $show = new Show(CoinLog::findOrFail($id));

        $this->extendShow ($show);
        return $show;
    }

    /**
     * Make a form builder.
     *
     * @return Form
     */
    protected function form()
    {
        $form = new Form(new CoinLog);

        return $form;
    }
}
