<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Screens;

use Modules\AgencyApp\Http\Controllers\Admin\Concerns\AppearChargerAgencyPortalTrait;
use App\Admin\Controllers\MainController;
use App\Models\User;
use App\Support\Scope\PortalScope;
use Encore\Admin\Form;

/**
 * The charger-agencies (shipping agencies) screen: one class for the country and region portals (#447 phase 2, step 3). What is
 * left of the two shells is the portal key; the differences are DATA:
 *
 *  - read-only for BOTH portals (owner 2026-11-05, Hesham's regions spec 1112 section 2: a charge agency is the platform admin's alone -
 *    created, edited, frozen and marked there; the country and the region list it and open it, nothing else; #344 had already made the
 *    region view-only);
 *  - which URL a row links to;
 *  - how a new agency's country is decided (a country manager's agencies are in its one country; a region picks, so the country
 *    follows the owner, inside the region's countries).
 *
 * Everything else is one copy and PortalScope: the list is PortalScope::constrain() for both, and the owner of a charger agency is a
 * USER OF THE PORTAL'S COUNTRIES for both (decision, #447 step 3: any user of the platform for a country manager). An agency is never
 * deleted (owner 2026-09-01): destroy() refuses, whatever route reaches it.
 *
 * The portal is a property of the CLASS, not read from the request or the signed-in account: the read-only flag and the country
 * rule must never depend on who is asking. A subclass that forgets it fails on first use instead of becoming writable.
 */
abstract class PortalShippingAgenciesController extends MainController
{
    use AppearChargerAgencyPortalTrait;

    public $permission_name = 'shipping-agency';

    /** 'country' or 'region' */
    protected string $portalKey;

    protected function shippingAgencyPortalIsReadOnly(): bool
    {
        return true;
    }

    /** both portals: no coin wallet, no sent / received totals, no export of a charge agency (owner 2026-11-05) */
    protected function shippingAgencyShowsMoney(): bool
    {
        return false;
    }

    /** both portals: a charge agency is created, and its mark granted, by the platform admin only */
    protected function shippingAgencyCreateAndGrantAreAdminOnly(): bool
    {
        return true;
    }

    protected function constrainShippingAgenciesToPortal($query)
    {
        return PortalScope::current()->constrain($query, 'country_id');
    }

    protected function portalShippingAgencyProfileUrl($id): string
    {
        return match ($this->portalKey) {
            'country' => route('country.shipping.agency.profile', ['id' => $id]),
            'region' => url("region/profile-shipping-agency/{$id}"),
        };
    }

    protected function portalUserShowUrl($id): string
    {
        return url("{$this->portalKey}/users/{$id}");
    }

    protected function shippingOwnerIsInPortalScope(int $userId): bool
    {
        return PortalScope::current()->constrain(User::query()->whereKey($userId))->exists();
    }

    /**
     * Where a saved charger agency lives. Called from inside the shared form's saving() callback, so it writes the value itself
     * (a saving() registered from here would never fire).
     *
     * Country: on create the account's own country from the scope, never the posted one (a forged value is a 403, a country-less
     * account is refused); on edit the STORED country - the row was authorized on the way in and a save never re-homes it.
     *
     * Region: the country follows the owner. The owner is looked up inside the region's countries (404 when there is none: whether a
     * user exists outside the region is not this portal's to disclose), and only where the owner can actually change - an edit that
     * keeps the owner, or posts none (the inline grid switches post ONE column and never app_owner_id), keeps the stored country.
     * isset($form->app_owner_id) is the bag prepare() built, not request(): the guard reads the very source the write does.
     */
    protected function assignShippingAgencyCountryOnSave(Form $form, $appOwnerId): void
    {
        if ($this->portalKey === 'country') {
            $form->country_id = $form->isCreating()
                ? PortalScope::current()->validatedAreaId($form->input('country_id'))
                : $form->model()->getOriginal('country_id');

            return;
        }

        $originalOwnerId = $form->model()->getOriginal('app_owner_id');
        $ownerSubmitted = isset($form->app_owner_id);

        if (!$form->isCreating() && (!$ownerSubmitted || (int) $appOwnerId === (int) $originalOwnerId)) {
            $form->model()->country_id = $form->model()->getOriginal('country_id');

            return;
        }

        $owner = PortalScope::current()->constrain(User::query())->find($appOwnerId);

        if (!$owner) {
            abort(404, __('agencyapp::dashboard.userNotFound'));
        }

        $form->model()->country_id = $owner->country_id;
    }

    /** Only the country portal's form carries the country (pinned above); the region's carries nothing. */
    protected function additionalCreateHiddenField(Form $form): void
    {
        if ($this->portalKey === 'country') {
            $form->hidden('country_id')->default(PortalScope::current()->pinnedAreaId());
        }
    }

    /** a portal never creates a charge agency: 403 whatever the request or the account's permissions (the route is not registered either) */
    public function store()
    {
        abort(403, __('you dont have permission'));
    }

    /**
     * A charger agency is a permanent entity too (owner 2026-09-01): never deleted, only left ownerless. The route is not registered;
     * this keeps the controller itself closed too, for whatever calls it directly. A foreign or malformed id answers 404 first.
     */
    public function destroy($id)
    {
        $id = \App\Support\BatchIds::normalize($id);

        $this->denyShippingAgencyPortalWriteWhenReadOnly();
        \App\Support\BatchIds::each($id, fn ($one) => $this->authorizeShippingAgency($one));

        abort(405, __('An agency is never deleted'));
    }
}
