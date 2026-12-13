<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use App\Admin\Controllers\MainController;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use App\Models\AdminUser;
use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Carbon\Carbon;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReportController extends MainController
{
    public $permission_name = 'reports';

    public function index(Content $content)
    {
        // a year or month that is not one is dropped with a word to the admin, never a 500 (Mariam 11-21)
        \Modules\AgencyApp\Support\TargetMonth::panelFilter(request());
        $name = request('name', 'users');

        $title = match ($name) {
            'users'     => __('Host reports'),
            'agencies'  => __('agencies report'),
            'bd'        => __('BD report'),
            default     => __('Host reports'),
        };

        // Start building content
        $content = $content
            ->title($title)
            ->description(__(request('desc', 'users')));

        // BD total salary card
        $total_earning = $name === 'bd' ? app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->reportTotal() : null;
        if ($total_earning !== null) {
            // #442: only the BD tab shows this card; the sum used to run for every tab.
            $formattedSalary = number_format($total_earning, 2);
            $content->row(\Illuminate\Support\Facades\Blade::render(
                '<div class="pnl-stats"><x-panel.stat-card :label="$label" :value="$value" icon="fa fa-dollar" /></div>',
                ['label' => __('total_earning'), 'value' => '$' . $formattedSalary]
            ));
        }

        // main row
        $content->row(function ($row) {
            $row->column(2, view('agencyapp::grid.common.actions'));
            $row->column(10, $this->grid());
        });

        return parent::index($content);
    }

    private const GRIDS = ['users', 'agencies', 'agencies_manger', 'bd'];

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

        return $this->{$name}();
    }

    protected function users()
    {
        $grid = new Grid(new User());
        $countryID = Common::filteredAreaIds();

        $grid->disableRowSelector();

        $month = (int) request('month', now()->month);
        $year  = (int) request('year', now()->year);

        $salarySub = DB::table('user_target_earnings')
            ->selectRaw('
        user_id,
        SUM(earning_usd) as salary_sum,
        SUM(cut_amount) as cut_sum,
        SUM(earning_usd - cut_amount) as total_salary
    ')
            ->where('is_paid', 0)
            ->where('month', $month)
            ->where('year', $year)
            ->groupBy('user_id');

        $diamondSub = DB::table('user_target')
            ->selectRaw('
        user_id,
        SUM(user_diamonds) as diamonds
    ')
            ->where('add_month', $month)
            ->where('add_year', $year)
            ->groupBy('user_id');

        $grid->model()
            ->leftJoinSub(
                $salarySub,
                'salary_table',
                fn($j) =>
                $j->on('salary_table.user_id', '=', 'users.id')
            )
            ->leftJoinSub(
                $diamondSub,
                'diamond_table',
                fn($j) =>
                $j->on('diamond_table.user_id', '=', 'users.id')
            )

            ->with([
                'latestUserSalary',
                'latestTarget',
                'profile',
                'targets',
                'userSallary' => fn($q) => $q->where('month', $month)->where('year', $year),
                'agency'
            ])
            ->when($countryID, fn($q) => $q->whereIn('country_id', $countryID))
            ->where('agency_id', '!=', 0)
            ->where('agency_id', '!=', '')
            ->where('agency_id', '!=', null)
            ->select([
                'users.id',
                'users.name',
                'users.uid',
                'users.agency_id',
                'users.sender_level',
                'users.received_level',
                'users.country_id',
                DB::raw('COALESCE(diamond_table.diamonds,0) as diamonds'),
                DB::raw('COALESCE((SELECT FLOOR(SUM(us.cut_amount)) FROM user_target_earnings us
              WHERE us.user_id = users.id
                AND us.user_agency_id = users.agency_id
                AND us.is_paid = 0
                AND concat(us.year,"-", us.month) <= "' . "$year-$month" . '"),0) as expenses'),
                DB::raw('COALESCE(salary_table.total_salary,0) as total'),
            ]);

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();

            $filter->column(1 / 2, function ($filter) {
                $filter->equal('id', __('ID'));
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->equal('uid', __('Unique ID'));
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->equal('agency_id', __('agency'))
                    ->select(\Modules\AgencyApp\Support\AgencyFilterOptions::plain());
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    if (!empty($this->input)) {
                        $query->whereHas(
                            'userSallary',
                            fn($q) =>
                            $q->where('year', $this->input)
                        );
                    }
                }, __('Year'), 'year')->integer();
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    if (!empty($this->input)) {
                        $query->whereHas(
                            'userSallary',
                            fn($q) =>
                            $q->where('month', $this->input)
                        );
                    }
                }, __('Month'), 'month')->integer();
            });
        });
        $grid->column('id', __('Id'));

        $grid->column('name', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this);
        });
        $grid->column('diamonds', __('diamond'))->display(function ($v) {
            $diamond = floor($v ?? 0);
            $image = asset('images/diamond.jpg'); // Adjust path as needed
            return "<div style='display: flex; align-items: center; '>
                    <span>{$diamond}</span>
                    <img src='{$image}' alt='USD' width='20' height='20'>
                </div>";
        });

        $grid->column('target', __('Target'))->display(function () {
            return $this->latestTarget->target_id ?? 0;
        });

        $grid->column('expenses', __('Expenses'))->display(function ($v) {
            return (int) ($v ?? 0);
        });

        $grid->column('total', __('earnings'))->display(function ($v) {
            $salary = round($v, 2) ?? 0;
            $image = asset('images/dollar.jpg'); // Adjust path as needed
            return "<div style='display: flex; align-items: center;'>
                    <span>{$salary}</span>
                    <img src='{$image}' alt='USD' width='20' height='20'>
                </div>";
        });

        $grid->column('earning_year', __('Year'))->display(function () {
            return $this->latestUserSalary->year ?? '-';
        });

        $grid->column('earning_month', __('Month'))->display(function () {
            $month = request('month') ?? now()->month;
            $monthName = Carbon::create()->month($month)->translatedFormat('F'); // اسم الشهر حسب اللغة

            $earning_usd = $this->userSallary;

            return $earning_usd ? $monthName : '-';
        });

        $grid->column('moments_and_reels', __('Moments & Reels'))->display(function () {
            $salary = $this->userSallary;

            if (!$salary || empty($salary->extras)) {
                return \Modules\AgencyApp\Admin\Support\GridCells::note('No Data');
            }

            $extras = (is_string($salary->extras) ? json_decode($salary->extras, true) : $salary->extras);

            return view('agencyapp::moments-reels', ['extras' => $extras])->render();
        });

        $grid->column('agency', __('agency'))->display(function () {
            $name = e(@$this->agency->name ?? '');
            $path = @$this->agency->img;
            $defaultImage = asset("images/icon-agency.jpg");
            $url = getImagePath($path) ?? $defaultImage;
            $showUrl = $this->agency ? url("admin/agencies/profile/{$this->agency->id}") : 0;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            $image = handleShowImageWithTypes($this->id, $url, 40, 40);

            return "
            <div style='display: flex; align-items: center; gap: 10px;'>
                <a href='{$showUrl}' style='text-decoration: none; color: inherit; display: flex; align-items: center; gap: 10px;'>
                    $image
                    <span>$name</span>
                </a>
            </div>
        ";
        });

        $grid->tools(function (Grid\Tools $tools) {
            $tools->append(\Modules\AgencyApp\Admin\Support\GridCells::button(route('admin.custom-export-users', ['month' => request('month'), 'year' => request('year'), 'agency_id' => request('agency_id'), 'id' => request('id')]), __('agencyapp::admin.exportExcel'), 'fa fa-download', 'secondary', 'sm', '_blank'));
        });

        $grid->disableExport();
        $grid->disableActions();
        $grid->disableCreateButton();

        return $grid;
    }

    protected function agencies(): Grid
    {
        $grid = new Grid(new Agency());
        $countryID = Common::filteredAreaIds();
        $month = request('month', now()->month);
        $year  = request('year', now()->year);

        $grid->disableRowSelector();

        $userSalarySub = DB::table('user_target_earnings')
            ->selectRaw('
            user_agency_id as agency_id,
            SUM(target_diamonds) as total_target
        ')
            ->where('month', $month)
            ->where('year', $year)
            ->groupBy('user_agency_id');

        $agencySalarySub = DB::table('agency_target_earnings')
            ->selectRaw('
            agency_id,
            SUM(earning_usd) as salary_sum,
            SUM(cut_amount) as cut_sum,
            SUM(earning_usd - cut_amount) as net_salary
        ')
            ->where('is_paid', 0)
            ->where(DB::raw('concat(year,"-", month)'), '<=', "$year-$month")
            ->groupBy('agency_id');

        $grid->model()

            ->leftJoinSub(
                $userSalarySub,
                'user_salary_table',
                fn($j) => $j->on('user_salary_table.agency_id', '=', 'agencies.id')
            )
            ->leftJoinSub(
                $agencySalarySub,
                'agency_salary_table',
                fn($j) => $j->on('agency_salary_table.agency_id', '=', 'agencies.id')
            )
            ->when($countryID, fn($q) => $q->whereIn('agencies.country_id', $countryID))
            //  ->with(['owner.profile'])

            ->select([
                'agencies.*',
                DB::raw('COALESCE(user_salary_table.total_target,0) as total_target'),
                DB::raw('COALESCE(agency_salary_table.salary_sum,0) as total_salary'),
                DB::raw('COALESCE(agency_salary_table.cut_sum,0) as expenses'),
                DB::raw('COALESCE(agency_salary_table.net_salary,0) as net_salary'),
            ])->withCount(['members']);

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();

            $filter->disableIdFilter();

            $filter->equal('id', __('agencyapp::dashboard.agency'))
                ->select()
                ->ajax(route('admin.filter-agencies'));

            $filter->column(1 / 2, function ($filter) {
                $filter->where(function ($query) {
                    $year = request('year');
                    if (!empty($year)) {
                        $query->whereHas('agencySalaries', fn($q) => $q->where('year', $year));
                    }
                }, __('Year'), 'year')->integer();
            });

            $filter->where(function ($query) {
                $month = request('month');
                if (!empty($month)) {
                    $query->whereHas('agencySalaries', fn($q) => $q->where('month', $month));
                }
            }, __('Month'), 'month')->integer();
        });
        $grid->column('id', __('ID'));

        $grid->column('agency', __('agencyapp::dashboard.agency'))->display(function () {
            $defaultImage = asset('images/icon-agency.jpg');
            $url = getImagePath($this->img) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            $url = e($url);
            $name = e($this->name);

            $profileUrl = route('admin.agency.profile', ['id' => $this->id]);

            return "<a href='{$profileUrl}' style='text-decoration: none; color: inherit;'>
                        <div style='display: flex; align-items: center; gap: 10px;'>
                            <img src='$url' style='height: 40px !important; width: 40px !important; object-fit: cover;' />
                            <div style='display: flex; flex-direction: column;'>
                                <span style='text-decoration: underline; cursor: pointer;'>{$name}</span>
                                <span style='font-size: smaller;'>ID: {$this->id}</span>
                            </div>
                        </div>
                    </a>";
        });

        $grid->column('total_target', __('target'))->display(function ($v) {
            $value = is_array($v) ? ($v['target'] ?? 0) : $v;
            return floor((float) $value);
        });

        $grid->column('net_salary', __('Net Earnings'))->display(fn($v) => round($v, 2));

        $grid->column('expenses', __('expenses'))->display(fn($v) => round($v, 2));

        $grid->column('total_salary', __('earnings'))->display(function ($v) {
            $salary = round($v, 2);
            $image = asset('images/dollar.jpg');
            return "<div style='display: flex; align-items: center;'>
                    <span>{$salary}</span>
                    <img src='{$image}' alt='USD' width='20' height='20'>
                </div>";
        });

        $grid->column('members_count', __('agencyapp::dashboard.hosts'))->display(function ($value) {
            return '<a href="?name=users&desc=' . e(urlencode($this->name)) . '&aid=' . $this->id . '">' . $value . '</a>';
        });

        $grid->tools(function (Grid\Tools $tools) {
            $query = http_build_query([
                'id' => request('id'),
                'month' => request('month'),
                'year' => request('year'),
            ]);

            $tools->append(\Modules\AgencyApp\Admin\Support\GridCells::button(route('agency-export-report') . '?' . $query, __('agencyapp::admin.exportExcel'), 'fa fa-download', 'secondary', 'sm', '_blank'));
        });

        $grid->disableExport();
        $grid->disableActions();
        $grid->disableCreateButton();

        return $grid;
    }

    protected function agencies_manger()
    {
        $grid = new Grid(new AdminUser());
        $countryID = Common::filteredAreaIds();

        $grid->disableRowSelector();
        $grid->model()->with([
            'user',
            'user.profile',
            'user.agencies.agencyWallet',
        ])
            ->when($countryID, fn($q) => $q->whereHas('user', fn($q) => $q->whereIn('country_id', $countryID)))
            ->where('app_id', '!=', 0);

        $grid->column('user.id', __('Id'));

        $grid->filter(function ($filter) {
            $filter->disableIdFilter();
            $filter->equal('user.id', __('User ID'));
        });
        $grid->column('user.name', __('name'))->display(function ($name) {
            $uid = e(@$this->user->uid);
            $path = \App\Support\Avatar::of($this?->user);
            $defaultImage = asset("images/businessman-icon.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }

            $image = handleShowImageWithTypes($this->id, $url, 40, 40);
            $showUrl = $this->user ? url("admin/users/{$this->user->id}") : 0;

            $name = e($name);
            return "<a href='{$showUrl}' class='pnl-ucell'>$image<span><bdi class='pnl-ucell__name'>$name</bdi><span class='pnl-ucell__ids'><span>UID: $uid</span></span></span></a>";
        });
        // #513: what the manager is due = what his host agencies can spend, the number the agency itself sees (Agency::salary =
        // balance - cut_amount - pending_amount of its own wallet). The old column fetched /admin/due-salary, removed in 5125512.
        // agencies_manger_id is the agency's owner (one host agency per owner); a shipping agency has no dollar wallet and adds 0.
        $grid->column('due', __('Due'))->display(function () {
            $due = '0.00';
            foreach ($this->user?->agencies ?? [] as $agency) {
                $due = bcadd($due, number_format((float) $agency->salary, 2, '.', ''), 2);
            }

            return \Illuminate\Support\Facades\Blade::render(<<<'BLADE'
            <x-panel.badge :tone="bccomp($due, '0', 2) > 0 ? 'success' : 'neutral'" data-due="{{ $due }}">${{ number_format((float) $due, 2) }}</x-panel.badge>
            BLADE, ['due' => $due]);
        });

        $grid->export(function ($export) {
            $export->filename('report');
            $export->column('uid', function ($value, $original) {
                return $value;
            });
        });

        $grid->disableExport(); // the Excel export (AgencyMangerExporter + its route) was removed in 5125512; its button made the tab throw

        return $grid;
    }

    protected function bd()
    {
        return app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->reportGrid() ?? abort(404);
    }

    public function momentsReels(Request $request)
    {
        if (! \Modules\AgencyApp\Support\TargetMonth::sentAreMonths($request->input('year'), $request->input('month'))) {
            return response()->json(['message' => __('validation.integer', ['attribute' => 'year / month'])], 422);
        }
        $userId = $request->user_id;
        $month  = $request->month;
        $year   = $request->year;
        $salary = UserTargetEarning::query()
            ->where('user_id', $userId)
            ->where('month', $month)
            ->where('year', $year)
            ->first();

        if (!$salary || empty($salary->extras)) {
            return response()->json([
                'html' => \Modules\AgencyApp\Admin\Support\GridCells::note('No Data')
            ]);
        }

        $extras = (is_string($salary->extras) ? json_decode($salary->extras, true) : $salary->extras);

        return response()->json([
            'html' => view('agencyapp::moments-reels', [
                'extras' => $extras
            ])->render()
        ]);
    }

    public function expenses(Request $request)
    {
        if (! \Modules\AgencyApp\Support\TargetMonth::sentAreMonths($request->input('year'), $request->input('month'))) {
            return response()->json(['message' => __('validation.integer', ['attribute' => 'year / month'])], 422);
        }
        $id = $request->id;
        $month = $request->month ?? now()->month;
        $year  = $request->year ?? now()->year;

        $user = User::find($id);
        if (!$user) {
            return response()->json(['expenses' => 0]);
        }

        if ($user->agency_id) {
            $earningRow = UserTargetEarning::query()
                ->where('user_id', $user->id)
                ->where('user_agency_id', $user->agency_id)
                ->where('is_paid', 0)
                ->where(DB::raw('concat(year,"-", month)'), '<=', "$year-$month")
                ->sum(DB::raw('cut_amount'));

            return response()->json([
                'expenses' => floor($earningRow ?? 0),
            ]);
        }

        return response()->json(['expenses' => 0]);
    }
}
