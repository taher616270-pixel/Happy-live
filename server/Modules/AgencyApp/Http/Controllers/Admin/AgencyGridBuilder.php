<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use App\Support\Boundaries;
use Modules\AgencyApp\Actions\ChangeUsersAgencyAction;
use Modules\AgencyApp\Http\Controllers\Admin\Concerns\AgencyPortalTrait;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use Modules\AgencyApp\Entities\Agency;
use Modules\AgencyApp\Entities\AgencyFreezeHistory;
use Modules\AgencyApp\Entities\AgencyJoinRequest;
use Modules\AgencyApp\Entities\AgencyTargetEarning;
use Modules\AgencyApp\Entities\AgencyUserJob;
use Modules\PaymentGateways\Entities\ShippingAgency;
use App\Models\User;
use Modules\AgencyApp\Entities\UserTargetEarning;
use Modules\AgencyApp\Entities\UsersJoinedAgency;
use Modules\AgencyApp\Observers\AgencyObserver;
use Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod;
use Carbon\Carbon;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;
use Illuminate\Http\Request as req;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use App\Admin\Controllers\MainController;

/** the agencies grid, its balance details and its detail page (the agencies split, card 9: moved verbatim out of AgencyController) */
trait AgencyGridBuilder
{
    // handleDuplicateOwner() dropped (#348) - byte-identical to
    // AgencyPortalTrait's copy, inherited from there now.

    /**
     * Make a grid builder.
     *
     * @return Grid
     */

    protected function grid()
    {
        $grid = new Grid(new Agency);

        // #348: was an inline `Common::filteredAreaIds()` + ->when(...) copy
        // of the exact predicate constrainAgenciesToPortal() now also backs
        // edit()/profile() - one source of truth for the preview-scope
        // predicate instead of two that could drift apart again.
        $this->constrainAgenciesToPortal($grid->model(), 'country_id');

        $grid->model()
            ->select(['agencies.id', 'agencies.name', 'agencies.app_owner_id', 'agencies.phone_code', 'agencies.phone', 'agencies.coins', 'agencies.country_id', 'agencies.img', 'agencies.is_frozen', 'agencies.created_by', 'agencies.type'])
            ->with([
                'owner:id,name,uid,country_id,sender_level,received_level',
                'owner.country',
                ...\App\Support\UserPayload::value(null, 'bag_eager', 'owner', [], ['shape' => 'packs']),
                'owner.profile',
                'owner.senderLevel',
                'owner.receiverLevel',
                'agencySalaries',
                'agencyWallet',
                'creator',
                'country',
                'lastFreezeChange.admin',
            ])
            ->where(function ($query) {
                $query
                    ->whereDoesntHave('additionalInfo')
                    ->orWhereHas('additionalInfo', fn($query) => $query->where('status', 1));
            })
            ->orderByDesc('agencies.id');

        if (request("active") == true) {
            $grid->model()->whereHas("agencySalaries", function ($q) {
                $q->where('month', now()->month)
                    ->where('year', now()->year);
            });
        }

        if (request()->created == 'today') {
            $grid->model()->whereBetween('agencies.created_at', Boundaries::window(Boundaries::DAY));
        }

        if (request()->created == 'month') {
            $grid->model()->whereMonth('agencies.created_at', now()->month)
                ->whereYear('agencies.created_at', now()->year);
        }

        if (request()->pending == 1) {
            $grid->model()->whereHas('joinRequests', fn($q) => $q->where('status', 1));
        }

        // --- Agency name column ---
        $grid->column('name', __('Agency'))->display(function ($name) {
            $path = $this->img;
            $defaultImage = asset("images/icon-agency.jpg");
            $url = getImagePath($path) ?? $defaultImage;
            $url = e($url);
            $image = "<img src='{$url}' onerror=\"this.onerror=null;this.src='{$defaultImage}'\" style='height:40px !important; width:40px !important; border-radius:50%; object-fit:cover;' alt='' />";
            $flagHtml = '';
            if (!empty($this->country?->flag)) {
                $flagPath = getImagePath($this->country->flag);
                $flagTitle = e(app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class)->nameOf($this->country));

                $flagHtml = "<img src='{$flagPath}'
                         class='flag-image'
                         alt='flag Image'
                         title='{$flagTitle}'
                         style='width:20px;height:auto;vertical-align:middle;margin-left:5px;'>";
            }
            $profileUrl = route('admin.agency.profile', ['id' => $this->id]);
            $name = e($name);

            return "<a href='{$profileUrl}' style='text-decoration: none; color: inherit;'>
                    <div style='display: flex; align-items: center; gap: 10px;'>
                        {$image}
                        <div style='display: flex; flex-direction: column;'>
                            <span style='text-decoration: underline; cursor: pointer;'>{$name}</span>{$flagHtml}<br>
                            <span style='font-size: smaller;'>ID: {$this->id}</span>
                        </div>
                    </div>
                </a>";
        })->sortable();

        $grid->column('owner.name', __('owner'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->owner);
        })->sortable(['users.name' => 'asc']);;
        // --- Phone column ---
        $grid->column('phone', trans('phone'))->display(function ($number) {
            if (!$number) return '-';

            $iconUrl = asset('images/phone.jpg');
            $phoneCode = e($this->phone_code);
            $locale = app()->getLocale();

            $direction = (isRtl($locale)) ? 'row-reverse' : 'row';
            $margin = (isRtl($locale)) ? 'margin-left:5px;' : 'margin-right:5px;';

            $number = e($number);
            return "
            <div style='display: flex; align-items: center; flex-direction: {$direction};'>
                <img src='{$iconUrl}' alt='flag' width='20' height='20' style='{$margin} filter: invert(1);'>
                <span style='direction:ltr; unicode-bidi:bidi-override;'>{$phoneCode}{$number}</span>
            </div>
        ";
        })->sortable();

        // --- Salary column (using withSum preload) ---
        $grid->column('salary', __('Agency wallet'))->display(function () {
            // the agency's own wallet, spendable (Agency::salary): `current_salary` was computed by a selectRaw removed in 5125512, so it read 0
            // two decimals, ROUNDED, never truncateAndTrim(): its floor(x*100)/100 turns the float 0.29 into 0.28, 8.20 into 8.19, 19.99 into 19.98
            $coin = number_format((float) ($this->salary ?? 0), 2, '.', '');
            $icon = asset('images/dollar.jpg');
            return "<div style='display: flex; align-items: center; gap: 5px;'>
                <span>{$coin}</span>
                <img src='{$icon}' alt='Coin' width='20' height='20'>
            </div>";
        });

        // --- Frozen column ---
        // the suspension switch (owner 11-13) is its own permission: editing an agency is not enough to suspend it
        $frozen = $grid->column('is_frozen', __("frozen"))->display(fn() => $this->is_frozen ? 1 : 0)->sortable();
        if (self::holdsSuspendSwitch()) {
            $frozen->switch(Common::getSwitchStates());
        }

        // voice-room/meow-live-backend#44: who last froze/unfroze this
        // agency, and when - the toggle above carries no such record on its
        // own.
        $grid->column('last_freeze_change', __('last frozen change'))->display(function () {
            $last = $this->lastFreezeChange;
            if (!$last) {
                return '';
            }

            $adminName = $last->admin_id ? optional($last->admin)->name : null;

            return ($last->frozen ? __('frozen') : __('unfrozen')) . ' - '
                . ($adminName ?: '#' . $last->admin_id) . ' - '
                . $last->created_at;
        });

        $grid->column('created_by', __('Creator'))->display(function ($creatorId) {
            $creator = $this->creator;
            return app(\Modules\AgencyApp\Admin\Presenters\CreatorPresenter::class)->showV2($creator);
        });
        // --- Actions ---
        $permission = $this->permission_name;
        $grid->actions(function ($actions) use ($permission) {
            $model = $actions->row;
            // The grid's generic delete stays off (the destroy route is excluded in routes.php): an agency is deleted only through
            // DeleteAgencyAction, which moves its members and records its dollars first (owner 11-13: deletion is back).
            $actions->disableDelete();
            if (Admin::user()->can('agencies.delete-agency') || Admin::user()->can('*')) {
                $actions->add(new \Modules\AgencyApp\Actions\DeleteAgencyAction($model->id));
            }

            if (Admin::user()->can('change-users-agency-switch-' . $permission) || Admin::user()->can('*')) {
                $actions->add(new ChangeUsersAgencyAction($model->id));
            }
        });

        // --- Misc ---
        $grid->disableExport();
        $grid->disableRowSelector();
        $this->extendGrid($grid);

        // --- Filters ---
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();
            $filter->equal('id', __('ID'));

            $filter->where(function ($query) {
                $query->whereHas('owner', function ($subQuery) {
                    $subQuery->where('uid', 'like', "%{$this->input}%");
                });
            }, __('UID'))->placeholder(__('search for host by UID'));
        });

        return $grid;
    }

    protected function balance_details($id)
    {
        $grid = new Grid(new Agency);

        $grid->model()->where('id', $id)->orderByDesc('id');
        $grid->id('ID');
        $grid->column('name', trans('name'));
        $grid->column('salary', trans('earnings'));
        $grid->column('img', trans('img'))->image('', 30);
        $grid->disableActions();
        $grid->disableCreateButton();
        $this->extendGrid($grid);

        return $grid;
    }

    /**
     * Make a show builder.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(Agency::findOrFail($id));

        $show->id('ID');
        $show->field('owner_id', __('owner_id'));
        $show->field('name', __('name'));
        $show->field('notice', __('notice'));
        $show->field('status', __('status'));
        $show->field('phone', __('phone'));
        $show->field('url', __('url'));
        $show->field('img', __('image'))->image('', 200);
        $show->field('contents', __('contents'));
        $this->extendShow($show);
        return $show;
    }
}
