<?php

namespace Modules\AgencyApp\Http\Controllers\Admin;

use Modules\AgencyApp\Actions\ShippingAgencyChargeAction;
use App\Admin\Controllers\MainController;
use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use Encore\Admin\Auth\Permission;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;
use Encore\Admin\Layout\Row;
use Encore\Admin\Widgets\Box;
use Illuminate\Http\Request;
use Modules\AgencyApp\Http\Controllers\Admin\Concerns\AppearChargerAgencyPortalTrait;

/**
 * The platform's charger-agencies screen. The grid, the form, the profile page and every guard are
 * AppearChargerAgencyPortalTrait's (the same copy the country and region portals run); what is left here is what only the platform's
 * screen has: the earnings-transfer box, its own agency and owner cells, the freeze-history and wallet-charge columns, a status
 * switch, and no country scope of its own beyond the owner's optional country filter.
 */
class AppearChargerAgencyController extends MainController
{
    use AppearChargerAgencyPortalTrait {
        AppearChargerAgencyPortalTrait::store as private storeThroughTheTrait;
    }

    public $permission_name = 'appear-charger-agency';

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        return $this->storeThroughTheTrait();
    }

    /** The platform's switches come with the edit permission the route already demands. */
    protected function chargerSwitchesNeedTheirOwnPermission(): bool
    {
        return false;
    }

    /** The platform's screen reads any agency by id (its list is narrowed only by the owner's optional country filter). */
    protected function constrainShippingAgenciesToPortal($query)
    {
        return $query;
    }

    protected function constrainShippingAgencyGrid($query)
    {
        $countryID = Common::filteredAreaIds();

        return $query->when($countryID, fn ($q) => $q->whereIn('country_id', $countryID));
    }

    protected function shippingAgencyGridRelations(): array
    {
        return [
            'owner.profile',
            'owner.country',
            'owner.senderLevel',
            'owner.receiverLevel',
            'creator',
            'country',
            'lastFreezeChange.admin',
        ];
    }

    protected function shippingAgencyExportLabel(): string
    {
        return __('agencyapp::admin.exportExcel');
    }

    protected function shippingAgencyStatusField(Form $form): void
    {
        $form->switch('status', __('status'));
    }

    protected function addShippingAgencyIdentityColumns(Grid $grid): void
    {
        $grid->column('name', __('Agency'))
            ->display(function ($name) {
                $path = @$this->img;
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

                $profileUrl = route('admin.shipping.agency.profile', ['id' => $this->id]);
                $name = e($name);

                return "
                    <a href='{$profileUrl}' style='text-decoration: none; color: inherit;'>
                        <div style='display: flex; align-items: center; gap: 10px;'>
                            {$image}
                            <div style='display: flex; flex-direction: column;'>
                                <span style='text-decoration: underline; cursor: pointer;'>{$name}</span>{$flagHtml}<br>
                                <span style='font-size: smaller;'>ID: {$this->id}</span>
                            </div>
                        </div>
                    </a>
                ";
            })->sortable();

        $grid->column('ownerName', __('Owner'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->owner);
        });
    }

    /**
     * voice-room/meow-live-backend#44: who last froze/unfroze this agency, and when - the toggle carries no such record on its own.
     */
    protected function addShippingAgencyColumnsAfterSwitches(Grid $grid): void
    {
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
    }

    /**
     * Owner top-up of the agency wallet — its own column, mirroring the region/country charge columns (a modal Action is rendered, not
     * a RowAction). The action re-checks '*' in handle(): _handle_action_ skips the permission middleware, so hiding the column is not
     * a gate.
     */
    protected function addShippingAgencyColumnsAfterCreator(Grid $grid): void
    {
        if (Admin::user()->can('*')) {
            $grid->column('wallet_actions', __('Charge'))
                ->display(function () {
                    return (new ShippingAgencyChargeAction())->setAgencyId($this->id)->render();
                })
                ->style('white-space: nowrap;');
        }
    }
}
