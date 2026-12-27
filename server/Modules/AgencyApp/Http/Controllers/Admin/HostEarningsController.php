<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use App\Admin\Controllers\MainController;

/**
 * "Host Earnings" (owner 2026-08-15): the achievers-only replacement for the
 * hosts half of the old Agencies Wallet page (AgencyWalletController?name=users).
 * Shows ONLY hosts that actually earned in the filtered month — a row exists
 * in user_target_earnings with earning_usd > 0 (FixedTargetService writes earning_usd
 * only when the achieved USD is > 0, so this IS the "achieved" definition).
 * Withdrawals (cut_amount) are deliberately not shown: that is the wallet's
 * concern, not this report's.
 */
class HostEarningsController extends MainController
{
    public $permission_name = 'host-earnings';

    public function index(Content $content)
    {
        return parent::index($content
            ->title(trans('Host Earnings'))
            ->body($this->grid()));
    }

    protected function grid()
    {
        $grid = new Grid(new UserTargetEarning);
        $countryID = Common::filteredAreaIds();

        // Default period = current month; the filter selects only override it.
        $month = (int) (request('month') ?: now()->month);
        $year  = (int) (request('year') ?: now()->year);

        $grid->model()
            ->with([
                'user',
                'user.profile',
                'user.country',
                'user.senderLevel',
                'user.receiverLevel',
                'agency',
            ])
            ->where('earning_usd', '>', 0)
            // hosts now (members of an agency), an agency's owner among them: he is a host in his own agency (owner 11-14)
            ->whereHas('user', fn($q) => $q->where('agency_id', '>', 0))
            ->when($countryID, fn($q) =>
            $q->where(function ($q) use ($countryID) {
                $q->whereHas('user', fn($q) => $q->whereIn('country_id', $countryID))
                    ->orWhereHas('agency', fn($q) => $q->whereIn('country_id', $countryID));
            }))
            // The equal() filters below apply themselves when filled; these
            // keep the page scoped to the current month on first load.
            ->when(!request()->filled('month'), fn($q) => $q->where('month', $month))
            ->when(!request()->filled('year'), fn($q) => $q->where('year', $year))
            ->orderByDesc('earning_usd');

        $grid->filter(function (Grid\Filter $filter) use ($month, $year) {
            $filter->disableIdFilter();
            $filter->expand();

            $filter->column(1 / 4, function ($filter) {
                $filter->where(function ($query) {
                    $query->whereHas('user', function ($subQuery) {
                        $subQuery->where('uid', 'like', "%{$this->input}%");
                    });
                }, __('UID'))->placeholder(__('search for host by UID'));
            });

            $filter->column(1 / 4, function ($filter) {
                $filter->equal('user_agency_id', __('agency'))->select(\Modules\AgencyApp\Support\AgencyFilterOptions::plain());
            });

            $filter->column(1 / 4, function ($filter) use ($month) {
                $filter->equal('month', __('Month'))->select([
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
                $filter->equal('year', __('Year'))->select($years)->default($year);
            });
        });

        // Owner 2026-08-19: no Special ID on this report — the freed space
        // carries the agency name right under the host's name. The grid
        // scrolls horizontally (nowrap cells), so the agency column is often
        // off-screen; the subtitle keeps the host↔agency pairing visible at a
        // glance. Reads the already eager-loaded `agency` relation — zero
        // extra queries.
        $grid->column('name', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard(
                $this->user,
                subtitle: $this->agency->name ?? null
            );
        });

        $grid->column('user_agency_id', __('agency'))->display(function () {
            $name = @$this->agency->name ?? '';
            if (request()->filled('_export_')) {
                return $name;
            }
            $name = e($name);
            $path = @$this->agency->img;
            $defaultImage = asset("images/icon-agency.jpg");
            $url = getImagePath($path) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            $image = handleShowImageWithTypes($this->id, $url, 40, 40);
            $showUrl = $this->agency ? url("admin/agencies/profile/{$this->agency->id}") : '#';

            return "
            <div style='display: flex; align-items: center; gap: 10px;'>
                <a href='{$showUrl}' style='text-decoration: none; color: inherit; display: flex; align-items: center; gap: 10px;'>
                $image
                <span>$name</span>
            </div>
        ";
        });

        $grid->column('month', __('date'))->display(function ($month) {
            return $month . '/' . $this->year;
        });

        $grid->column('hours', __('hours'));
        $grid->column('days', __('days'));

        $grid->column('diamond', __('user diamonds'))->display(function ($diamond) {
            if (request()->filled('_export_')) {
                return $diamond;
            }
            $image = asset('images/diamond.jpg');
            return "<div style='display: flex; align-items: center; '>
                        <span>{$diamond}</span>
                          <img src='{$image}' alt='diamond' width='20' height='20'>
                    </div>";
        });

        $grid->column('earning_usd', __('Wallet Earnings'))->display(function ($usd) {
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

        $grid->disableActions();
        $grid->disableCreateButton();
        $this->extendGrid($grid);
        return $grid;
    }
}
