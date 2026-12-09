<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Screens;

use App\Admin\Controllers\MainController;
use App\Admin\Presenters\UserPresenter;
use App\Support\Scope\PortalScope;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Modules\AgencyApp\Support\AgencyDirectories;
use Modules\AgencyApp\Entities\UserTargetEarning;

/**
 * The hosts' targets of a portal (Hesham's regions spec 1112, section 3; owner 2026-11-11: the country and the BD have no wallet and see
 * the target and the statistics): one screen for the country and the region portals (a BD reads his in the app, /api/bd/host-targets, B2), the portal copy of the admin's host-earnings
 * page without a single amount of money. A row is a host's target of a month: the host, the agency, the hours, the days, the achieved
 * diamonds and the level reached - never earning_usd, agency_earning_usd, bd_commission_usd, app_profit or any other dollar or coin.
 *
 * Whose rows: the agencies the portal owns (AgencyDirectories::current()->ownedAgencyIdsQuery) - the country's agencies (agencies.country_id), the
 * region's countries' agencies - matched on the agency the target was booked under
 * (user_target_earnings.user_agency_id). The portal is a property of the class, never read from the request. Read-only: a list, no form.
 */
abstract class PortalHostTargetsController extends MainController
{
    /** 'country' or 'region' */
    protected string $portalKey;

    public function index(Content $content)
    {
        // MainController::index checks browse-<permission> before the page renders (the grid reads nothing until it is rendered)
        return parent::index($content->title(__('Host Targets'))->body($this->grid()));
    }

    protected function grid()
    {
        $grid = new Grid(new UserTargetEarning());
        $month = (int) (request('month') ?: now()->month);
        $year = (int) (request('year') ?: now()->year);

        $grid->model()
            // only the columns the page shows: no amount of money is even read
            ->select(['id', 'user_id', 'user_agency_id', 'target_id', 'hours', 'days', 'achieved_diamond', 'month', 'year'])
            ->with(['user', 'user.profile', 'agency:id,name', 'target:id,level'])
            ->whereIn('user_agency_id', AgencyDirectories::current()->ownedAgencyIdsQuery(PortalScope::current()))
            ->whereHas('user', fn ($q) => $q->where('agency_id', '>', 0))
            ->when(! request()->filled('month'), fn ($q) => $q->where('month', $month))
            ->when(! request()->filled('year'), fn ($q) => $q->where('year', $year))
            ->orderByDesc('achieved_diamond')
            ->orderBy('id');

        $grid->filter(function (Grid\Filter $filter) use ($month, $year) {
            $filter->disableIdFilter();
            $filter->expand();
            $filter->column(1 / 3, function ($filter) {
                $filter->where(function ($query) {
                    $query->whereHas('user', fn ($q) => $q->where('uid', 'like', '%' . $this->input . '%'));
                }, __('UID'))->placeholder(__('search for host by UID'));
            });
            $filter->column(1 / 3, function ($filter) use ($month) {
                $months = [];
                foreach (['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'] as $i => $name) {
                    $months[$i + 1] = __($name);
                }
                $filter->equal('month', __('Month'))->select($months)->default($month);
            });
            $filter->column(1 / 3, function ($filter) use ($year) {
                $years = [];
                for ($y = now()->year; $y >= now()->year - 10; $y--) {
                    $years[$y] = $y;
                }
                $filter->equal('year', __('Year'))->select($years)->default($year);
            });
        });

        $grid->column('user_id', __('user'))->display(function () {
            return $this->user ? app(UserPresenter::class)->adminUserCard($this->user) : '-';
        });
        $grid->column('user_agency_id', __('agency'))->display(fn () => e($this->agency->name ?? '-'));
        $grid->column('month', __('date'))->display(fn ($month) => (int) $month . '/' . (int) $this->year);
        $grid->column('hours', __('hours'));
        $grid->column('days', __('days'));
        $grid->column('achieved_diamond', __('Achieved diamonds'));
        $grid->column('target_id', __('Level'))->display(fn () => $this->target ? (int) $this->target->level : '-');

        $grid->disableActions();
        $grid->disableCreateButton();
        $grid->disableExport();
        $grid->disableRowSelector();

        return $grid;
    }
}
