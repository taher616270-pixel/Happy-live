<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\AgencyControllers;

use App\Support\Boundaries;
use App\Admin\Controllers\MainController;
use Modules\AgencyApp\Presenters\AgencyCardPresenter;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use App\Helpers\UserCommon;
use Carbon\Carbon;
use Encore\Admin\Controllers\HasResourceActions;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;

class HostDiamondController extends MainController
{
    use HasResourceActions;

    public $permission_name = 'host-diamond';

    public function index(Content $content)
    {
        $this->arabicToEnglishDates();

        return parent::index($content
            ->title(trans('Host Diamond'))
            ->body($this->grid()));
    }

    public function arabicToEnglishDates()
    {
        if (request()->has('from_date')) {
            request()->merge([
                'from_date' => UserCommon::arabicToEnglishNumbers(request('from_date')),
            ]);
        }
        if (request()->has('to_date')) {
            request()->merge([
                'to_date' => UserCommon::arabicToEnglishNumbers(request('to_date')),
            ]);
        }
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        // the report is a grid over the gifts the hosts received: without the gifts feature there is nothing to report
        $giftLogs = \Modules\AgencyApp\Services\Agencies\HostGiftReads::logModelClass() ?? abort(404);
        $grid = new Grid(new $giftLogs());
        $countryID = Common::filteredAreaIds();

        $grid->model()
            ->when($countryID, fn($q) =>
            $q->where(function ($q) use ($countryID) {
                $q->whereHas('receiver', fn($q) => $q->whereIn('country_id', $countryID))
                    ->orWhereHas('agency', fn($q) => $q->whereIn('country_id', $countryID));
            }))
            ->selectRaw('receiver_id, agency_id, SUM(giftPrice) as total_gift_price')
            ->with([
                'receiver:id,uid,name,country_id',
                'receiver.profile:id,user_id,avatar',
                'receiver.country:id,name,e_name,flag',
                'agency:id,name,img'
            ])
            ->where('agency_id', '!=', 0)
            ->groupBy('receiver_id', 'agency_id')
            ->when(!request('from_date'), fn($q) => $q->where('created_at', '>=', Boundaries::range(Boundaries::MONTH)[0]))
            ->when(!request('to_date'), fn($q) => $q->where('created_at', '<=', Boundaries::window(Boundaries::MONTH)[1]))
            ->when(request('total_gift_price'), fn($q) => $q->havingRaw('total_gift_price >= ?', [(int) request('total_gift_price')]))
            ->orderByDesc('total_gift_price');

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();
            $filter->column(1 / 2, function (Grid\Filter $filter) {
                $filter->equal('receiver.uid', __('uid'));
                $filter->where(function ($query) {
                    $input = $this->input ?? Boundaries::range(Boundaries::MONTH)[0];
                    $date = UserCommon::arabicToEnglishNumbers($input);

                    $utcDate = Boundaries::startOfDate($date);

                    $query->where('created_at', '>=', $utcDate);
                }, __('from_date'), 'from_date')
                    ->date()
                    ->default(request('from_date'));

                $filter->where(function ($query) {}, __('Greater than diamond'), 'total_gift_price')->integer();
            });

            $filter->column(1 / 2, function ($filter) {
                $filter->equal('agency.id', __('agency id'));
                $filter->where(function ($query) {
                    $input = $this->input ?? Boundaries::window(Boundaries::MONTH)[1];
                    $date = UserCommon::arabicToEnglishNumbers($input);
                    $utcDateOnly = Carbon::parse($date)->toDateString();
                    $query->whereDate('created_at', '<=', $utcDateOnly);
                }, __('to_date'), 'to_date')
                    ->date()
                    ->default(request('to_date'));
            });
        });

      
        // ── User Column (Modern Card) ──
        $grid->column('receiver', __('user'))->display(function () {
            if (request()->filled('_export_')) {
                return $this?->receiver?->name ?: __('No user');
            }
            $user = @$this->receiver ?? '';

            /** @var UserPresenter $service */
            $service = app(UserPresenter::class);

            return $service->adminUserCard($user, withoutLevels: true);
        });

        // ── Agency Column ──
        $grid->column('agency_id', __('agency'))->display(function () {
            if (request()->filled('_export_')) {
                return $this?->agency?->name ?: __('No agency');
            }
            $agency = $this->agency;
            /** @var AgencyCardPresenter $agencyService */
            $agencyService = app(AgencyCardPresenter::class);

            return $agencyService->adminAgencyData($agency);
        });

        // ── Total Diamond Column ──
        $grid->column('total_gift_price', __('Total Diamond received'))->display(function ($val) {
            if (request()->filled('_export_')) {
                return "\t" . number_format($val);
            }
            return '<span class="pnl-ucell"><bdi dir="ltr" class="pnl-num">' . number_format($val) . '</bdi>' . \App\Admin\Support\DiamondIcon::html('host') . '</span>';
        });

        $grid->disableActions();
        $grid->disableCreateButton();
        $grid->disableRowSelector();

        return $grid;
    }
}
