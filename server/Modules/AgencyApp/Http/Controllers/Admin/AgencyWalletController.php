<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use App\Models\User;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Layout\Row;
use Encore\Admin\Widgets\Box;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

use function request;
use App\Admin\Controllers\MainController;

class AgencyWalletController extends MainController
{
    public $permission_name = 'users-Wallet';

    public function index(Content $content)
    {
        // a year or month that is not one is dropped with a word to the admin, never a 500 (Mariam 11-21)
        \Modules\AgencyApp\Support\TargetMonth::panelFilter(request());
        return parent::index($content
            ->title(trans('Agencies Wallet'))
            ->description(__(request('desc') ?: 'users'))
            ->row(function ($row) {
                $row->column(3, $this->salaryNavbar());
                $row->column(9, $this->grid());
            }));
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
        $grid = new Grid(new User());
        $countryID = Common::filteredAreaIds();

        $grid->disableRowSelector();
        $month = request('month');
        $year  = request('year');

        $grid->model()
            ->with([
                'profile',
                'country',
                'senderLevel',
                'receiverLevel',
            ])
            ->when($countryID, fn($q) => $q->whereIn('country_id', $countryID))
            ->where('agency_id', '!=', 0)

            ->leftJoin('user_target_earnings as us', function ($join) use ($month, $year) {
                $join->on('us.user_id', '=', 'users.id')
                    ->where('us.is_paid', 0)->orderByDesc('id');

                if ($month && $year) {
                    $join->where('us.year', $year)
                        ->where('us.month', $month);
                }
            })

            ->selectRaw('
        users.id,
        users.name,
        users.uid,
        users.country_id,
        users.agency_id,
        users.online,
        users.sender_level, 
        users.received_level,
        users.created_at,
        users.updated_at,
        COALESCE(SUM(us.earning_usd),0) AS earning_usd,
        COALESCE(SUM(us.cut_amount),0) AS withdrawal,
        COALESCE(SUM(us.earning_usd - us.cut_amount),0) AS total
    ')
            ->groupBy(
                'users.id',
                'users.name',
                'users.uid',
                'users.country_id',
                'users.agency_id',
                'users.online',
                'users.created_at',
                'users.updated_at',
                'users.sender_level',
                'users.received_level'
            );

        $grid->filter(function (Grid\Filter $filter) {
            $filter->disableIdFilter();
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('uid', __('uid'));
            });

            $filter->column(1 / 2, function ($filter) {

                $filter->where(function ($query) {
                    $year = request('year');
                }, __('Year'), 'year')->integer();
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $month = request('month');
                }, __('Month'), 'month')->integer();
            });
        });

        $grid->column('name', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this);
        });

        $grid->column('total', __('net earnings'))->display(function ($v) {
            $v = truncateAndTrim($v) ?? 0;
            $img = asset('images/dollar.jpg');
            return "<div style='display:flex;align-items:center'>
              <span>{$v}</span>
              <img src='{$img}' width='20'>
            </div>";
        });

        $grid->column('earning_usd', __('earnings'))->display(function ($v) {
            $v = truncateAndTrim($v) ?? 0;
            $img = asset('images/dollar.jpg');
            return "<div style='display:flex;align-items:center'>
              <span>{$v}</span>
              <img src='{$img}' width='20'>
            </div>";
        });

        $grid->column('withdrawal', __('withdrawal'))->display(function ($v) {
            $v = truncateAndTrim($v) ?? 0;
            $img = asset('images/dollar.jpg');
            return "<div style='display:flex;align-items:center'>
              <span>{$v}</span>
              <img src='{$img}' width='20'>
            </div>";
        });

        $grid->tools(function (Grid\Tools $tools) {
            //  $tools->append(\Modules\AgencyApp\Admin\Support\GridCells::button(url('admin/wallet-export-users?uid=' . request('uid')), __('agencyapp::admin.exportExcel'), 'fa fa-download', 'secondary', 'sm', '_blank'));
            $tools->append(\Modules\AgencyApp\Admin\Support\GridCells::button(url('admin/wallet-export-users?uid=' . request('uid') . '&month=' . request('month') . '&year=' . request('year')), __('agencyapp::admin.exportExcel'), 'fa fa-download', 'secondary', 'sm', '_blank'));

            $tools->append(\Modules\AgencyApp\Admin\Support\GridCells::button(url('/admin/withdrawals-log?type=0'), __('agencyapp::admin.history')));
        });

        return $grid;
    }

    protected function agencies()
    {
        $grid = new Grid(new Agency());
        $countryID = Common::filteredAreaIds();

        //     $grid->model()->when($countryID, fn($q) => $q->where('country_id', $countryID));

        $month = request('month');
        $year  = request('year');

        $agencySalarySub = AgencyTargetEarning::query()
            ->selectRaw('
        agency_id,
        SUM(earning_usd) AS salary,
        SUM(cut_amount) AS withdrawal,
        SUM(earning_usd - cut_amount) AS total
    ')
            ->when(
                $month && $year,
                fn($q) =>
                $q->where('year', $year)
                    ->where('month', $month)
            )
            ->groupBy('agency_id');
        $grid->model()
            ->when($countryID, fn($q) => $q->whereIn('agencies.country_id', $countryID))
            ->leftJoinSub($agencySalarySub, 'asum', 'asum.agency_id', '=', 'agencies.id')
            ->select([
                'agencies.*',
                DB::raw('COALESCE(asum.salary, 0) AS earning_usd'),
                DB::raw('COALESCE(asum.withdrawal, 0) AS withdrawal'),
                DB::raw('COALESCE(asum.total, 0) AS total'),
            ]);
        $grid->disableRowSelector();

        $grid->filter(function (Grid\Filter $filter) {
            $filter->disableIdFilter();
            $filter->expand();

            $filter->where(function ($query) {
                $query->where('agencies.id', $this->input) // Match directly on agency_id
                    ->orWhereHas('owner', function ($subQuery) {
                        $subQuery->where('uid', $this->input); // Match on related owner UID
                    });
            }, __('UID'), 'agency_or_uid')->placeholder(__('search for agency or host by UID'));

            $filter->column(1 / 2, function ($filter) {

                $filter->where(function ($query) {
                    $year = request('year');
                }, __('Year'), 'year')->integer();
            });

            $filter->where(function ($query) {
                $month = request('month');
            }, __('Month'), 'month')->integer();
        });

        $grid->column('name', __('Agency'))
            ->display(function ($name) {
                $cacheKey = "agency_image_{$this->id}";
                $image = Cache::remember($cacheKey, 3600, function () {
                    $path = @$this->img;
                    $defaultImage = asset("images/icon-agency.jpg");
                    $url = getImagePath($path) ?? $defaultImage;

                    if (!isImageExists($url)) {
                        $url = $defaultImage;
                    }

                    return handleShowImageWithTypes($this->id, $url, 40, 40);
                });

                $profileUrl = route('admin.agency.profile', ['id' => $this->id]);

                $name = e($name);
                return "
                    <a href='{$profileUrl}' style='text-decoration: none; color: inherit;'>
                        <div style='display: flex; align-items: center; gap: 10px;'>
                            {$image}
                            <div style='display: flex; flex-direction: column;'>
                                <span style='text-decoration: underline; cursor: pointer;'>{$name}</span>
                                <span style='font-size: smaller;'>ID: {$this->id}</span>
                            </div>
                        </div>
                    </a>
                ";
            });

        $grid->column('total', __('net earnings'))->display(function ($v) {
            $v = truncateAndTrim($v) ?? 0;
            $img = asset('images/dollar.jpg');
            return "<div style='display:flex;align-items:center'>
              <span>{$v}</span>
              <img src='{$img}' width='20'>
            </div>";
        });

        $grid->column('earning_usd', __('earnings'))->display(function ($v) {
            $v = truncateAndTrim($v) ?? 0;
            $img = asset('images/dollar.jpg');
            return "<div style='display:flex;align-items:center'>
              <span>{$v}</span>
              <img src='{$img}' width='20'>
            </div>";
        });

        $grid->column('withdrawal', __('withdrawal'))->display(function ($v) {
            $v = floor($v ?? 0);
            $img = asset('images/dollar.jpg');
            return "<div style='display:flex;align-items:center'>
              <span>{$v}</span>
              <img src='{$img}' width='20'>
            </div>";
        });

        $grid->tools(function (Grid\Tools $tools) {
            //  $tools->append(\Modules\AgencyApp\Admin\Support\GridCells::button(url('admin/wallet-export-agency?id=' . request('2f787fe5f965209024c8597149cbb43e')), __('agencyapp::admin.exportExcel'), 'fa fa-download', 'secondary', 'sm', '_blank'));
            $tools->append(\Modules\AgencyApp\Admin\Support\GridCells::button(url('admin/wallet-export-agency') . '?' . http_build_query([
                'id' => request('agency_or_uid'),
                'month' => request('month'),
                'year' => request('year'),
            ]), __('agencyapp::admin.exportExcel'), 'fa fa-download', 'secondary', 'sm', '_blank'));
            $tools->append(\Modules\AgencyApp\Admin\Support\GridCells::button(url('/admin/withdrawals-log?type=1'), __('agencyapp::admin.history')));
        });

        return $grid;
    }

    private function salaryNavbar()
    {
        $content = new Row();

        $box = (new Box(
            title: __('Fields'),
            content: view('agencyapp::admin.grid.common.wallet-fields')
        ));
        $content->column(12, $box);
        $box = (new Box(
            title: __('Details'),
            content: view('agencyapp::admin.grid.common.wallet-statistics')
        ))->collapsable();
        $content->column(12, $box);

        return $content;
    }
}
