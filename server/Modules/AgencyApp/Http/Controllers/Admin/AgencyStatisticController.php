<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Encore\Admin\Widgets\InfoBox;
use App\Admin\Controllers\MainController;

class  AgencyStatisticController extends MainController
{
    /** the platform-wide agency counts and earnings of this page: read by nobody without it (the platform admin passes) */
    public const BROWSE = 'agencies.browse-statistics';

    public function index ( Content $content )
    {
        abort_unless(\Encore\Admin\Facades\Admin::user()?->can(self::BROWSE), 403, __('Unauthorized access'));

        // Through the model, not DB::table: Agency carries HostAgencyScope
        // (agencies.type = 1) and SoftDeletes, so this tile counts exactly the
        // rows the `admin/agencies` grid it links to lists. The raw table count
        // added the shipping agencies and the deleted ones on top.
        $agencies = Agency::count();
        $month = date('m');
        $year = date('Y');

        $activeAgencyCount = Agency::whereHas('agencySalaries', function ($q) use ($month, $year) {
                $q->where('month', $month)
                    ->where('year', $year);
            })
            ->count();
        $agencySalaries = AgencyTargetEarning::where('month', $month)->where('year', $year)->sum (\DB::raw('earning_usd - cut_amount'));
        $users = User::where("is_host",1)->whereNotNull("agency_id")->count();
        return $content
            ->title(trans('statistics').' '.trans('agencies'))
            ->description(__(request('desc') ?: 'Home'))
            ->row(function (\Encore\Admin\Layout\Row $row) use ( $users, $agencies,$activeAgencyCount,$agencySalaries) {
                $row->column(12, \Modules\AgencyApp\Admin\Support\GridCells::button(url('admin/agency-settings'), __('Agencies Settings'), 'fa fa-cog', 'primary', 'default'));
                $row->column(3, new InfoBox(__('Number of agencies'), 'building', 'green', url('admin/agencies'), number_format(@$agencies ?? 0)));
                $row->column(3, new InfoBox(__('Active Agencies'), 'bell', 'green', url('admin/agencies?active=true'), number_format(@$activeAgencyCount ?? 0)));
                $row->column(3, new InfoBox(__('Agencies Earnings'), 'dollar', 'green', url('admin/agencies'), number_format(@$agencySalaries ?? 0)));
                $row->column(3, new InfoBox(__('Host Users'), 'user', 'green', route('admin.users'), number_format(@$users ?? 0)));
            });
    }
}
