<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Screens;

use Modules\AgencyApp\Http\Controllers\Admin\Concerns\AgencyPortalTrait;
use App\Admin\Controllers\MainController;
use App\Models\User;
use App\Support\Scope\PortalScope;
use Encore\Admin\Form;
use Illuminate\Support\Facades\Cache;

/**
 * The host-agencies screen: one class for the country and region portals (#447 phase 2, step 3; the BD's panel arm went with the BD panel, B4).
 * What is left of the two shells is the portal key. What the two really differ in is DATA, kept here in one place:
 *
 *  - read-only (#344: a region manager only writes its own accounts, agencies are view-only for region);
 *  - which URL a row links to;
 *  - how a new agency's country is decided (a country manager's agencies are in its one country; a region picks, so the country
 *    follows the BD / the owner, inside the region's countries).
 *
 * Everything else is one copy and PortalScope: the list and the profile are PortalScope::constrain() for both; the BD of an agency
 * may be ANY BD (#338: a BD works in any country) for both; the owner of an agency is a USER OF THE PORTAL'S COUNTRIES for both
 * (decision, #447 step 3: it was any user of the platform for a country manager, and the picker listed every user's name and uid).
 * An agency is never deleted (owner 2026-09-01): destroy() refuses, whatever route reaches it.
 *
 * The portal is a property of the CLASS, not read from the request or the signed-in account: the read-only flag and the country
 * rule must never depend on who is asking. A subclass that forgets it fails on first use instead of becoming writable.
 */
abstract class PortalAgenciesController extends MainController
{
    use AgencyPortalTrait {
        AgencyPortalTrait::store as private storeThroughTheTrait;
    }

    public $permission_name = 'agency';

    public $hiddenColumns = [];

    protected $title = 'Agency';

    /** 'country' or 'region' */
    protected string $portalKey;

    protected function agencyPortalIsReadOnly(): bool
    {
        return match ($this->portalKey) {
            'country' => false,
            'region' => true,
        };
    }

    protected function constrainAgenciesToPortal($query, string $countryColumn = 'country_id')
    {
        return PortalScope::current()->constrain($query, $countryColumn);
    }

    protected function portalAgencyProfileUrl($id): string
    {
        return match ($this->portalKey) {
            'country' => route('country.agency.profile', ['id' => $id]),
            'region' => url("region/profile-agency/{$id}"),
        };
    }

    protected function portalUserProfileUrl($id): string
    {
        return match ($this->portalKey) {
            'country' => country_portal_url("users/profile/{$id}"),
            'region' => region_portal_url("users/profile/{$id}"),
        };
    }

    /** #338: any BD, in any country - the same picker for both portals. */
    protected function bdSearchAjaxUrl(): string
    {
        return '/api/search/users-bd2';
    }

    /** Free users of the account's own countries: the endpoint narrows by who is asking (see UserController::userAgency()). */
    protected function ownerSearchAjaxUrl(): string
    {
        return '/api/search/users3';
    }

    /** The owner is a user of the portal's countries; the stored owner stays acceptable (see ownerFieldRules()). */
    protected function ownerIsInPortalScope(int $userId): bool
    {
        return PortalScope::current()->constrain(User::query()->whereKey($userId))->exists();
    }

    /**
     * Where a saved agency lives.
     *
     * A country manager only ever creates agencies in their own country: the account's own country from the scope, never the
     * posted one (a forged value is a 403, a country-less account is refused).
     *
     * A region manager has no single country, and a BD may work in any country (#338), so the country is derived: the agency's BD's own
     * country when the region holds it, else the owner's when the region holds that, else the one the agency already has; nothing
     * to keep is a form error. The agency itself never leaves the region. (Unreachable while the screen is read-only, #344:
     * store()/update() abort first. Kept, and pinned by a test on the hook, so opening it later cannot reintroduce a country lock.)
     */
    protected function assignAgencyCountryOnSave(Form $form): void
    {
        if ($this->portalKey === 'country') {
            $form->country_id = PortalScope::current()->validatedAreaId($form->input('country_id'));

            return;
        }

        $bd = app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->find($form->bd_id);

        if (!$bd) {
            throw new \Exception(__('The selected BD no longer exists. Pick another BD.'));
        }

        $regionCountries = array_values(array_filter(array_map('intval', PortalScope::current()->areaIds()), fn (int $id) => $id > 0));

        if ($bd->country_id && in_array((int) $bd->country_id, $regionCountries, true)) {
            $form->model()->country_id = $bd->country_id;

            return;
        }

        $owner = User::select(['id', 'country_id'])
            ->find($form->input('app_owner_id') ?: $form->model()->app_owner_id);

        if ($owner?->country_id && in_array((int) $owner->country_id, $regionCountries, true)) {
            $form->model()->country_id = $owner->country_id;

            return;
        }

        if (!in_array((int) $form->model()->country_id, $regionCountries, true)) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'app_owner_id' => __('agencyapp::dashboard.userNotFound'),
            ]);
        }
    }

    /** Only the country portal's form carries the country (pinned above); the region's carries nothing. */
    protected function additionalCreateHiddenField($row): void
    {
        if ($this->portalKey === 'country') {
            $row->width(12)->hidden('country_id')->default(PortalScope::current()->pinnedAreaId());
        }
    }

    /**
     * A country manager without a country is refused before anything else (a 403, as it always was): its owner picker is empty by
     * the owner rule, which would otherwise answer with a validation message instead.
     */
    public function store()
    {
        if ($this->portalKey === 'country') {
            PortalScope::current()->validatedAreaId(null);
        }

        return $this->storeThroughTheTrait();
    }

    /**
     * An agency is a permanent entity (owner 2026-09-01): never deleted, only left ownerless. The route is not registered; this keeps
     * the controller itself closed too, for whatever calls it directly. The ids are still checked first, so a foreign or malformed one
     * answers what it always did (404).
     */
    public function destroy($id)
    {
        // #461: ids are judged as a canonical batch first (a malformed one is a 404), then the portal's write policy, then the scope
        $id = \App\Support\BatchIds::normalize($id);

        $this->denyAgencyPortalWriteWhenReadOnly();
        $this->authorizeAgency($id);

        abort(405, __('An agency is never deleted'));
    }

    /**
     * Kept out of AgencyPortalTrait on purpose: the test suite
     * (AgencyOwnershipHasOneSourceTest, AgencySaveInvalidatesProfileCacheTest)
     * greps each panel's own file for this method, so it stays duplicated
     * verbatim across every panel rather than living behind the trait.
     */
    protected function addSavedLogic(Form $form)
    {
        $form->saved(function (Form $form) {
            // Ownership bookkeeping deliberately does NOT live here. AgencyObserver
            // is the single source for it: on created() and on any update that
            // changes app_owner_id, it runs UserHandling::changeUserAgency, sets
            // is_host, swaps the host-agency-owner milestone and opens the owner's
            // join row. This panel used to repeat a weaker copy of that -- a raw
            // User::update plus the join row, no milestone, no salary close --
            // which ran in addition to the observer on every save. Four panels
            // carrying four partial copies of one rule is how they drifted apart
            // in the first place. The admin panel is the one documented
            // exception: it sets AgencyObserver::$skipOwnershipTransfer and does
            // the same work inside its own locked transaction.
            //
            // The agency profile page caches agency_<id> for ten minutes and that
            // payload carries app_owner_id and the eager-loaded owner, so the key
            // still has to be dropped here -- the observer does not know about it.
            Cache::forget('agency_' . $form->model()->id . '_v2');
        });
    }
}
