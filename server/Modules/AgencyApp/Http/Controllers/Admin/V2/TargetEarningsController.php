<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\V2;

use App\Models\User;
use function request;
use Modules\AgencyApp\Entities\Agency;
use Encore\Admin\Grid;
use App\Helpers\Common;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\DB;
use App\Admin\Presenters\UserPresenter;
use Modules\AgencyApp\Actions\EarningsAction;
use Modules\AgencyApp\Actions\PayEarningsAction;
use App\Admin\Controllers\MainController;

class TargetEarningsController extends MainController
{
    public $permission_name = 'target-earnings';
    public function index(Content $content)
    {
        // a year or month that is not one is dropped with a word to the admin, never a 500 (Mariam 11-21)
        \Modules\AgencyApp\Support\TargetMonth::panelFilter(request());
        return $content->title(trans('Target earnings'))->description(__(request('desc') ?: 'users'))->row(function ($row) {
            $row->column(2, view('agencyapp::admin.grid.common.earnings-fields'));
            $row->column(10, $this->grid());
        });
    }

    private const GRIDS = ['users', 'agencies'];

    /**
     * Grid dispatch is driven by ?name=, so the value is attacker-controlled.
     * GRIDS is the ONLY thing that keeps it from reaching inherited methods.
     *
     * Do not relax this into method_exists(): that lets ?name=response,
     * ?name=title, ?name=getMiddleware and ?name=grid (unbounded self-recursion
     * until memory_limit is exhausted - kills an Octane worker) through.
     *
     * !! Most importantly it blocks ?name=store. HasResourceActions::store()
     * runs $this->form()->store(), and EnforceResourcePermission binds the
     * 'create-' check to the ROUTE action, not to the method. Reaching store()
     * from inside index() therefore bypasses the permission gate entirely.
     * Today that only fatals because this controller has no form(). The day
     * someone adds a form() here, this allowlist is the only thing standing
     * between a GET request and an unauthorised create. Keep it strict.
     *
     * Strict in_array(): exact match only, so casing differences (PHP method
     * names are case-insensitive) and non-string input (?name[]=) are rejected.
     * Laravel has already percent-decoded the value, so the comparison runs on
     * the decoded form.
     */
    protected function grid()
    {
        // a year or month that is not one is dropped with a word to the admin, never a 500 (Mariam 11-21)
        \Modules\AgencyApp\Support\TargetMonth::panelFilter(request());
        $name = request('name');
        if ($name === null || $name === '') {
            $name = 'users';
        }

        // is_string() first: ?name[]=users arrives as an array, and an
        // array reaching $this->{...}() is a fatal, not a 404. Malformed
        // input is refused outright rather than quietly served the
        // default, so probing shows up as 404s instead of blending in.
        abort_unless(is_string($name) && in_array($name, self::GRIDS, true), 404);

        $grid = $this->{$name}();
        $grid->disableexport();
        $grid->disableActions();
        $grid->disableCreateButton();
        return $grid;
    }

    protected function users()
    {
        $grid  = new Grid(new User());
        $countryID = Common::filteredAreaIds();

        $model =
            $grid->model()
            ->when($countryID, fn($q) =>
            $q->where(function ($q) use ($countryID) {
                $q->whereIn('country_id', $countryID)
                    ->orWhereHas('agency', fn($q) => $q->whereIn('country_id', $countryID));
            }))
            ->where('agency_id', '!=', 0)->withSum(
                ['totalUserSalary as total' => function ($q) {
                    $q->select(DB::raw('SUM(earning_usd - cut_amount)'));
                }],
                ''
            );
        if (request('salary_only') == 1) {
            $model->having('total', '>', 0);
        }
        $model->with([
            'profile:id,user_id,avatar',
            'totalUserSalary',
            'country',
        ])->orderByRaw('total DESC');
        $grid->filter(function (Grid\Filter $filter) {
            $filter->disableIdFilter();
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $input = $this->input;
                    $query->where(function ($q) use ($input) {
                        $q->where('name', 'like', "%$input%")
                            ->orWhere('uid', 'like', "%$input%")
                            ->orWhereIn('users.id', app(\App\Contracts\DisplayId::class)->userIdsMatching((string) $input))
                            ->orWhere('email', 'like', "%$input%");
                    });
                }, __('User'))->placeholder(__('Search by UID'));
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->equal('agency_id', __('agency'))->select(\Modules\AgencyApp\Support\AgencyFilterOptions::plain());
            });
        });
        $grid->column('id', __('id'));
        $grid->column('name', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this, withoutLevels: true);
        });
        $grid->column('total', __('earnings'))->default(0);
        if (Admin::user()->isRole('developer') || Admin::user()->isRole('admin')) {
            $grid->column('pay', __('pay'))->display(function () {
                return (new PayEarningsAction($this->id, 'user',))->render();
            });
        }
        $grid->tools(function (Grid\Tools $tools) {
            $tools->append(\Modules\AgencyApp\Admin\Support\GridCells::button(url('/admin/withdrawals-log?type=0'), __('agencyapp::admin.history')));
        });
        return $grid;
    }

    protected function agencies()
    {
        $grid = new Grid(new Agency());
        $countryID = Common::filteredAreaIds();

        $model = $grid->model()
            ->when($countryID, fn($q) => $q->whereIn('country_id', $countryID))
            ->LeftJoin('agency_target_earnings', 'agencies.id', '=', 'agency_target_earnings.agency_id')
            ->select('agencies.id', 'agencies.name', DB::raw('SUM(agency_target_earnings.earning_usd - agency_target_earnings.cut_amount) AS total'))
            //            ->where('agencies.id', request('id'))
            ->orderByRaw('total desc')
            ->groupBy('agencies.id', 'agencies.name');

        if (request('salary_only') == 1) {
            $model->having('total', '>', 0);
        }
        $grid->filter(function (Grid\Filter $filter) {
            $filter->disableIdFilter();
            $filter->expand();

            $filter->column(12, function (Grid\Filter $filter) {
                $filter->where(function ($q) {
                    $q->where('agencies.id', '=', $this->input);
                }, 'id');
            });
        });

        $grid->column('id', __('id'));
        $grid->column('name', __('name'));
        $grid->column('total', __('earnings'))->default(0);

        //        $grid->column('cashing', __('cashing'))->display(function () {
        //            $options = ['agency' => __('agency')];
        //            return (new EarningsAction($this->id, 'agency'))->render();
        //        });
        $grid->column('pay', __('pay'))->display(function () {
            return (new PayEarningsAction($this->id, 'agency',))->render();
        });
        $grid->tools(function (Grid\Tools $tools) {
            $tools->append(\Modules\AgencyApp\Admin\Support\GridCells::button(url('/admin/withdrawals-log?type=1'), __('agencyapp::admin.history')));
        });
        return $grid;
    }

}
