<?php

namespace Modules\PaymentGateways\Http\Controllers\Panel;

use App\Admin\Controllers\MainController;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Grid;
use Modules\PaymentGateways\Entities\AgentEarningWithdrawalRequest;

class AgentRequestHistoryController extends MainController
{
    use HasResourceActions;
    public $permission_name = 'agent-request-history';

    protected function grid()
    {
        $grid = new Grid(new AgentEarningWithdrawalRequest());
        $grid->model()->where("status",1);
        $grid->filter (function (Grid\Filter $filter){
            $filter->disableIdFilter();
            $filter->column(1/2, function ($filter) {
                $filter->equal('type',__('payment method'))->select([1=>__('coins'),2=>__('usd')]);

            });
        });
        $grid->column('id', __('Id'));
        $grid->column('agency.name',__("agency"));
        $grid->column('agent.name',__("name"));
        $grid->column('agent.uid',__("Id"));
        $grid->column('type',__('payment method'))->display(function($q){
            return $this->type == 1 ? 'coins' : 'usd' ;
        });
        $grid->column('usd',__("amount usd"));
        $grid->column('coins',__("amount coins"));
        // $grid->column('payment_gateway.title',__("payment title"));
        // $grid->column('country.name',__("country"));
        $grid->disableCreateButton();
        
        
        $grid->disableActions ();
        return $grid;
    }
}