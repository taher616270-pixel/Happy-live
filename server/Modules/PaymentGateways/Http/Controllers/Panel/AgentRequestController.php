<?php

namespace Modules\PaymentGateways\Http\Controllers\Panel;

use App\Admin\Controllers\MainController;
use App\Helpers\Common;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Encore\Admin\Facades\Admin;
use Modules\PaymentGateways\Entities\AgentEarningWithdrawalRequest;

class AgentRequestController extends MainController
{
    use HasResourceActions;
    public $permission_name = 'internal-sales-system-report';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('report'))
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
            ->title(trans('agent-salary-requests'))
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
            ->title(trans('agent-salary-requests'))
            ->body($this->form()->edit($id)));
    }

    public function create(Content $content)
    {
        return parent::create($content
            ->title(trans('agent-salary-requests'))
            ->body($this->form()));
    }


    protected function grid()
    {
        $grid = new Grid(new AgentEarningWithdrawalRequest());
        $countryID = Common::filteredAreaIds();

        $grid->model()
            ->with([
                'agency',
                'agent',
                'agent.profile',
            ])
            ->when($countryID, fn($q) =>
            $q->where(function ($q) use ($countryID) {
                $q->whereHas('agent', fn($q) => $q->whereIn('country_id', $countryID))
                    ->orWhereHas('agency', fn($q) => $q->whereIn('country_id', $countryID));
            }))
            ->where("status", 0);
        $grid->column('id', __('Id'));
        $grid->column('agency.name', __("agency"))->display(function ($name) {
            $path = @$this->agency->img;
            $defaultImage = asset("images/icon-agency.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            // Check if the image exists
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            $image = handleShowImageWithTypes($this->id, $url, 40, 40);
            if ($this->agency) {
                $showUrl = url("admin/agencies/{$this->agency->id}");
                $name = e($name);
                $link = "
                    <a href='{$showUrl}' style='text-decoration: none; color: inherit; display: flex; align-items: center; gap: 10px;'>
                        <span style='text-decoration: underline; cursor: pointer;'>$name</span>
                    </a>
                ";
            } else {
                $link = "<span style='color: var(--text-muted);'>No Agency</span>"; // Handle missing agency
            }

            return "
                <div style='display: flex; align-items: center; gap: 10px;'>
                    $image
                    $link
                </div>
            ";
        });
        $grid->column('agent.name', __("name"))->display(function ($name) {
            $name = $name ?? '';
            $uid = e(@$this->agent->uid);
            $path = \App\Support\Avatar::of($this->agent);
            $defaultImage = asset("images/businessman-icon.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            // Check if the image exists
            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            $image = handleShowImageWithTypes($this->id, $url, 40, 40);
            $showUrl = url("admin/users/{$this->agent->id}");
            $name = e($name);
            return "
                <div style='display: flex; align-items: center; gap: 10px;'>
                    $image
                    <div>
                       <a href='{$showUrl}' style='text-decoration: none; color: inherit; display: flex; align-items: center; gap: 10px;'>
                         <span style='text-decoration: underline; cursor: pointer;'>$name</span>
                        </a>
                        <span style='color: var(--text-muted); font-size: smaller;'>UID: $uid</span>
                    </div>
                </div>
            ";
        });;
        $grid->column('type', __('Payment method'))->display(function ($q) {
            return $this->type == 1 ? __('coins') : 'usd';
        });
        $grid->column('usd', __('Usd'))->display(function ($usd) {
            $image = asset('images/dollar.jpg'); // Adjust path as needed
            return "<div style='display: flex; align-items: center;'>

                        <span>{$usd}</span>
                          <img src='{$image}' alt='USD' width='20' height='20'>
                    </div>";
        });

        $grid->column('coins', __('Coins'))->display(function ($coins) {
            // the address is the admin's uploaded picture: it goes into an attribute, so it is escaped
            $image = e(\Modules\PaymentGateways\Admin\Support\GridCells::coinIcon());
            return "<div style='display: flex; align-items: center;'>

                        <span>{$coins}</span>
                         <img src='{$image}' alt='Coins' width='20' height='20'>
                    </div>";
        });
        // $grid->column('payment_gateway.title',__("payment title"));
        // $grid->column('country.name',__("country"));
        $grid->disableCreateButton();
        // read only: the old path that answered these requests is gone (the withdrawal add-on answers a request now)
        $grid->actions(function ($actions) {
            $actions->disableEdit();
            $actions->disableDelete();
        });
        $grid->tools(function (Grid\Tools $tools) {
            $tools->append('<a href="' . url('/admin/agent-requests-history') . '"  class="btn btn-sm btn-success">' . __('paymentgateways::admin.history') . '</a>');
        });

        return $grid;
    }

    protected function detail($id)
    {
        $show = new Show(AgentEarningWithdrawalRequest::findOrFail($id));

        $show->id(__('Id'));
        $show->field('agency.name', __('Agency'));
        $show->field('agent.name', __('Agent Name'));
        $show->field('agent.uid', __('Agent ID'));
        $show->field('type', __('Payment Method'))->as(function ($type) {
            return $type == 1 ? __('Coins') : 'USD';
        });
        $show->field('usd', __('USD'));
        $show->field('coins', __('Coins'));
        $show->field('created_at', __('Created At'));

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
        $form = new Form(new AgentEarningWithdrawalRequest);

        $form->display(__('Id'));
        $form->text('type', __('Payment Method'));
        $form->number('usd', __('USD'));
        $form->number('coins', __('Coins'));

        return $form;
    }
}
