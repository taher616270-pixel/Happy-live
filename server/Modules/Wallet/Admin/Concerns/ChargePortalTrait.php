<?php

namespace Modules\Wallet\Admin\Concerns;

use Modules\Wallet\Entities\Charge;
use Encore\Admin\Layout\Content;
use Encore\Admin\Show;

/**
 * The Charge show/edit/update/destroy wrapper of the "coin-recharge" ledger the country and region portals expose at /charges. Used by
 * Modules\Wallet\Admin\Screens\PortalChargesController, which carries index()/form()/authorizeChargeForPortal().
 *
 * Two real gaps this trait closed (2026-09-03), kept so nobody removes the guard call thinking it is boilerplate:
 *
 *  1. Region's detail() never called an authorize check at all; Country's already did.
 *  2. Country registers the FULL Route::resource('/charges', ...) and neither controller overrode edit()/update()/destroy(), so they fell
 *     through to MainController's defaults (Permission::check() only, no per-record predicate): an account holding only the ordinary
 *     edit-/delete-coin-recharge permission could mutate or delete ANY Charge row on the platform. Same shape as the account-takeover
 *     class closed on BdController/AdminUserController (RegionCountryDedupTraitGuardTest, AdamAdminUserAccountTakeoverRegressionTest).
 *     Every record verb now asks authorizeChargeForPortal() - PortalScope::tenantTeam(), the charger tree - before it touches the row.
 */
trait ChargePortalTrait
{
    protected function detail($id)
    {
        $this->authorizeChargeForPortal($id);

        $show = new Show(Charge::findOrFail($id));

        $show->field('id', __('Id'));
        $show->field('charger_id', __('Charger id'));
        $show->field('charger_type', __('Charger type'));
        $show->field('user_charger_type', __('User charger type'));
        $show->field('user_id', __('User id'));
        $show->field('user_type', __('User type'));
        $show->field('amount', __('Amount'));
        $show->field('amount_type', __('Amount type'));
        $show->field('created_at', __('Created at'));
        $show->field('updated_at', __('Updated at'));
        $show->field('balance_before', __('Balance before'));
        $show->field('is_used_transferred', __('Is used transferred'));
        $show->field('usd', __('Usd'));
        $show->field('agency_id', __('Agency id'));

        return $show;
    }

    public function edit($id, Content $content)
    {
        $this->authorizeChargeForPortal($id);

        return parent::edit($id, $content
            ->title($this->title())
            ->description($this->description['edit'] ?? trans('admin.edit'))
            ->body($this->form()->edit($id)));
    }

    public function update($id)
    {
        $this->authorizeChargeForPortal($id);

        return parent::update($id);
    }

    public function destroy($id)
    {
        // the vendor gets the canonical batch, never the raw string.
        $id = \App\Support\BatchIds::normalize($id);

        $this->authorizeChargeForPortal($id);

        return parent::destroy($id);
    }

    abstract protected function authorizeChargeForPortal($id): void;
}
