<?php

namespace Modules\Wallet\Admin\Concerns;

use Modules\Wallet\Entities\Charge;
use Encore\Admin\Show;
use Illuminate\Http\Request;

/**
 * The dead-path/thin-guard boilerplate shared by the region portal's and the
 * country portal's wallet controllers - the "sub-team wallet" screen each portal exposes.
 *
 * index()/grid()/form()/charge()/authorizeXForPortal-equivalent methods stay
 * on each controller on purpose - not just by convention, but because
 * neither portal's routes file registers a Route::resource() for this
 * controller (only the explicit `wallet/charge` POST and, on Country,
 * `earnings/transfer` POST): index()/grid()/detail()/form() are unreachable
 * dead code in BOTH portals today. Leaving them per-controller avoids
 * quietly resurrecting a shared query/UI surface for a screen that isn't
 * live, and grid()'s query carries the same kind of region-vs-country scope
 * predicate ChargeController's does. charge()'s `$types` dispatch map is the
 * actual security-relevant surface (which money-movement targets this
 * portal exposes) and stays put for the same reason grid() does.
 *
 * transfer() and chargeToAgency() ARE extracted: both were byte-identical in
 * behavior between the two portals (transfer() is a dead-path guard that
 * returns before ever touching the deleted BDSallary model; chargeToAgency()
 * always throws the same exception) - only in-code comments differed
 * ("region"/"Area manager" vs "country"/"Country manager"), which this
 * trait's docblocks generalize.
 */
trait WalletPortalTrait
{
    /**
     * Make a show builder. Dead code in both portals - see class docblock.
     *
     * @param mixed $id
     * @return Show
     */
    protected function detail($id)
    {
        $show = new Show(Charge::find($id));

        $this->extendShow($show);
        return $show;
    }

    /**
     * FIX-4 (BLOCKED - financial intent unresolved; no behavior change
     * applied): this method (and its BD twin) references App\Models\BDSallary,
     * which was DELETED (commit 77cda71d99 "rm old") together with its table
     * `bd_sallaries` (dropped in Modules/UsersWallet migration
     * 2025_12_07_090852), superseded by the new UsersWallet system - so the
     * code below the early return throws a fatal "Class not found" on any
     * real call. The correct balance source for a region/country manager is
     * ALSO unclear: index() now reads the entity coin wallet
     * (EntityWalletService::balanceFor, regions.coins/countries.coins -
     * 2026-08-31 fix), which has no dollar dimension at all, so a dollar
     * "amount" here has nothing to transfer from. Rewiring this moves real
     * money, so per the money-review policy it must not be guessed. Requires
     * a product decision before any rewrite + DB::transaction/lockForUpdate/
     * atomic-decrement hardening.
     *
     * Dead-path guard: blocked cleanly at the entry point so the missing
     * BDSallary class cannot throw a fatal at runtime.
     */
    public function transfer(Request $request)
    {
        admin_toastr(__('This operation is currently unavailable.'), 'error');
        return back();
    }

    /**
     * Hierarchy guard (fail-closed, no money move): funding a shipping
     * agency with coins is handled EXCLUSIVELY by the country -> charge agency
     * sale (ShippingAgencyCoinsEngine). A region/country manager ->
     * shipping agency transfer is a direct jump that skips that layer, so it
     * is blocked here at the entry point before any balance is read or
     * written. Guard, not deletion.
     *
     * @throws \Exception
     */
    public function chargeToAgency(array $data)
    {
        throw new \Exception(__('Charging a shipping agency is handled exclusively by the shipping super admin layer.'));
    }
}
