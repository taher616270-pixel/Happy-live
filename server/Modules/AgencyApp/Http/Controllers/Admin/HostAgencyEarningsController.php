<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use App\Helpers\Common;
use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Admin\Controllers\MainController;

/**
 * "Host Agencies Earnings" (owner 2026-08-15): the agencies half of the old
 * Agencies Wallet page, rebuilt as its own page. Per agency for the filtered
 * month: who owns it, what landed in its wallet (agency_target_earnings.earning_usd —
 * kept in sync by UserEarningsObserver as SUM(user_target_earnings.agency_earning_usd)
 * of the month), and how many of its hosts achieved (user_target_earnings rows with
 * earning_usd > 0 for hosts, the same definition Host Earnings lists). Only
 * agencies that actually earned in the month are listed.
 */
class HostAgencyEarningsController extends MainController
{
    public $permission_name = 'host-agency-earnings';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Host Agencies Earnings'))
            ->body($this->grid()));
    }

    protected function grid()
    {
        $grid = new Grid(new Agency);
        $countryID = Common::filteredAreaIds();

        $month = (int) (request('month') ?: now()->month);
        $year  = (int) (request('year') ?: now()->year);

        $achieversSub = DB::table('user_target_earnings as us')
            ->join('users as u', 'u.id', '=', 'us.user_id')
            ->where('us.month', $month)
            ->where('us.year', $year)
            ->where('us.earning_usd', '>', 0)
            // a host now (a member of an agency), its owner too (owner 11-14: he is a host in his own agency)
            ->where('u.agency_id', '>', 0)
            ->groupBy('us.user_agency_id')
            ->selectRaw('us.user_agency_id, COUNT(*) AS achievers_count');

        $grid->model()
            ->with('owner')
            ->when($countryID, fn($q) => $q->whereIn('agencies.country_id', $countryID))
            ->join('agency_target_earnings as asal', function ($join) use ($month, $year) {
                $join->on('asal.agency_id', '=', 'agencies.id')
                    ->where('asal.month', $month)
                    ->where('asal.year', $year);
            })
            ->leftJoinSub($achieversSub, 'ach', 'ach.user_agency_id', '=', 'agencies.id')
            ->where('asal.earning_usd', '>', 0)
            ->select([
                'agencies.*',
                DB::raw('asal.earning_usd AS earnings'),
                DB::raw('COALESCE(ach.achievers_count, 0) AS achievers_count'),
            ])
            ->orderByDesc('asal.earning_usd');

        $grid->filter(function (Grid\Filter $filter) use ($month, $year) {
            $filter->disableIdFilter();
            $filter->expand();

            $filter->column(1 / 4, function ($filter) {
                $filter->where(function ($query) {
                    $query->where('agencies.id', $this->input);
                }, __('agency'), 'agency_id')->select(\Modules\AgencyApp\Support\AgencyFilterOptions::plain());
            });

            $filter->column(1 / 4, function ($filter) {
                $filter->where(function ($query) {
                    $query->whereHas('owner', function ($subQuery) {
                        $subQuery->where('uid', 'like', "%{$this->input}%");
                    });
                }, __('UID'))->placeholder(__('search for agency owner by UID'));
            });

            // month/year are consumed by the joins above, not as column
            // conditions — the where() closures stay empty on purpose (the
            // same pattern the old AgencyWalletController used).
            $filter->column(1 / 4, function ($filter) use ($month) {
                $filter->where(function ($query) {
                }, __('Month'), 'month')->select([
                    1 => __('January'),
                    2 => __('February'),
                    3 => __('March'),
                    4 => __('April'),
                    5 => __('May'),
                    6 => __('June'),
                    7 => __('July'),
                    8 => __('August'),
                    9 => __('September'),
                    10 => __('October'),
                    11 => __('November'),
                    12 => __('December'),
                ])->default($month);
            });

            $filter->column(1 / 4, function ($filter) use ($year) {
                $currentYear = now()->year;
                $years = [];
                for ($i = $currentYear; $i >= $currentYear - 10; $i--) {
                    $years[$i] = $i;
                }
                $filter->where(function ($query) {
                }, __('Year'), 'year')->select($years)->default($year);
            });
        });


        $grid->column('name', __('Agency'))->display(function ($name) {
            if (request()->filled('_export_')) {
                return "{$name} (ID: {$this->id})";
            }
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

        $grid->column('owner_name', __('owner'))->display(function () {
            $name = @$this->owner->name ?? '';
            $uid = @$this->owner->uid ?? '';
            if (request()->filled('_export_')) {
                return "{$name} (UID: {$uid})";
            }
            $name = e($name);
            $uid = e($uid);
            if (!$this->owner) {
                return '-';
            }
            $showUrl = url("admin/users/{$this->owner->id}");
            return "
                <div style='display: flex; flex-direction: column;'>
                    <a href='{$showUrl}' style='text-decoration: none; color: inherit;'>
                        <span style='text-decoration: underline; cursor: pointer;'>{$name}</span>
                    </a>
                    <span style='color: var(--text-muted); font-size: smaller;'>UID: {$uid}</span>
                </div>
            ";
        });

        $grid->column('earnings', __('Wallet Earnings'))->display(function ($usd) {
            $usd = truncateAndTrim($usd) ?? 0;
            if (request()->filled('_export_')) {
                return $usd;
            }
            $image = asset('images/dollar.jpg');
            return "<div style='display: flex; align-items: center; '>
                        <span>{$usd}</span>
                          <img src='{$image}' alt='USD' width='20' height='20'>
                    </div>";
        });

        $grid->column('achievers_count', __('Achieving Hosts'));

        $grid->disableActions();
        $grid->disableCreateButton();
        $this->extendGrid($grid);
        return $grid;
    }
}