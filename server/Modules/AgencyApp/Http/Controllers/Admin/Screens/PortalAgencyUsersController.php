<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Screens;

use Modules\AgencyApp\Http\Controllers\Admin\Concerns\AgencyUserPortalTrait;
use App\Admin\Controllers\MainController;
use App\Models\User;
use App\Support\Scope\PortalScope;
use App\Support\StrictId;
use Modules\AgencyApp\Traits\ManagesPortalHostCrud;
use Encore\Admin\Form;
use Illuminate\Support\Facades\App;

/**
 * The hosts ("agency users") screen of the country and region portals: one class (#447 phase 2, wave C). What the two classes
 * differed in is four URLs, whether the screen is read-only (#344: a region manager only writes its own accounts, so hosts are
 * view-only for region) and how an operator sets a host's country - a country stamps its single one, a region picks one of its own.
 * Reads and the per-record guard are PortalScope for both: one predicate, so the grid and the single-record routes cannot diverge
 * (the 2026-09-02 cross-tenant write on this screen) and an account that reaches no country reaches no host - never the hosts whose
 * country_id is 0.
 *
 * The portal is a property of the CLASS, not read from the request or the signed-in account: the read-only flag and the country
 * rule must never depend on who is asking. A subclass that forgets it fails on first use instead of becoming writable.
 *
 * The two country rules are real per-portal write logic and stay as two strategies below (applyCountryStamp / applyCountryChoice);
 * they become one call when the write pinning of the portal scope plan (step 5) lands.
 */
abstract class PortalAgencyUsersController extends MainController
{
    use ManagesPortalHostCrud;
    use AgencyUserPortalTrait;

    /**
     * Title for current resource.
     *
     * @var string
     */
    protected $title;
    public $permission_name = 'host';

    /** 'country' or 'region' */
    protected string $portalKey;

    /** both portals: no coin column, no balance in the form's markup, no diamond field (Karam's crawl 11-12, A10 + A11) */
    protected function hostScreenShowsMoney(): bool
    {
        return false;
    }

    /** both portals: a host's stored e-mail and phone are on no show page and in no edit form (Karam's crawl 11-12) */
    protected function hostScreenShowsContact(): bool
    {
        return false;
    }

    protected function hostPortalIsReadOnly(): bool
    {
        return match ($this->portalKey) {
            'country' => false,
            'region' => true,
        };
    }

    /**
     * A portal manager may only act on hosts inside their own tenancy.
     *
     * The grid already scopes by this; without the same check on the single-record routes, update() resolved any User row on the
     * platform by raw id - and the form carries a writable password field, so that was an account takeover of any user from any
     * portal login. 404 rather than 403 so the existence of another tenancy's user is not disclosed.
     */
    protected function authorizeUser($id): void
    {
        PortalScope::current()->authorize('user', $id);

        // PortalScope says the user is inside the territory; this screen is only about hosts
        \App\Support\Ids::each($id, function ($one) {
            if (! User::where('id', $one)->where('is_host', 1)->exists()) {
                abort(404, __('User not found'));
            }
        });
    }

    protected function constrainHostsToPortal($query): void
    {
        PortalScope::current()->constrain($query, 'country_id');
    }

    protected function portalUserProfileUrl($id): string
    {
        return url("{$this->portalKey}/users/profile/{$id}");
    }

    protected function portalAgencyProfileUrl($id): string
    {
        return match ($this->portalKey) {
            'country' => route('country.agency.profile', ['id' => $id]),
            'region' => url("region/profile-agency/{$id}"),
        };
    }

    protected function portalSameDeviceUsersUrlPrefix(): string
    {
        return "/{$this->portalKey}/users/";
    }

    protected function applyHostCountryField(Form $form): void
    {
        match ($this->portalKey) {
            'country' => $this->applyCountryStamp($form),
            'region' => $this->applyCountryChoice($form),
        };
    }

    /** Country: the single country of the signed-in account, stamped on every save. */
    private function applyCountryStamp(Form $form): void
    {
        // the country is the scope's (an assistant works in its manager's country, none when the manager is gone - Ziad's R5), never the
        // account's own column, which an assistant keeps from the day it was made
        $form->hidden('country_id')->default(PortalScope::current()->pinnedAreaId());

        // ->default() only seeds the rendered HTML value attribute: Encore\Admin\Form\Field\Hidden is an empty Field subclass, and
        // Form::store()/update() write whatever the request carried. Without this the edit form let a manager rewrite an in-scope
        // host's country_id to any country at all, pushing the account out of their own tenancy and into an unrelated one - the row
        // then vanished from this grid and surfaced in a portal that never asked for it. See AdamAgencyUserCountryScopeRegressionTest.
        $form->saving(function (Form $form) {
            $country = PortalScope::current()->pinnedAreaId();
            if ($country === null) {
                abort(403, __('not allowed'));
            }
            $form->country_id = $country;
        });
    }

    /** The countries a region manager may put a host in: the ones of its own area, none for an empty region. */
    protected function regionHostCountries()
    {
        $scope = PortalScope::current();
        $countries = app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class)->enabled();

        return $scope->isUnrestricted() ? $countries : $countries->whereIn('id', $scope->areaIds())->values();
    }

    /** Region: one of the region's own countries, judged on the save and not just on the rendered options. */
    private function applyCountryChoice(Form $form): void
    {
        $form->select('country_id', trans('country'))->options(function () {
            $ops = [null => __('no country')];
            foreach ($this->regionHostCountries() as $country) {
                $ops[$country->id] = app(\Modules\Profile\PersonalData\Contracts\CountryCatalog::class)->nameOf($country);
            }

            return $ops;
        });

        // ->options() only builds the rendered <option> list; laravel-admin derives no Rule::in from it, and Form::update() writes
        // whatever the request carried (see AdamAgencyUserCountryScopeRegressionTest).
        $form->saving(function (Form $form) {
            $submitted = $form->country_id;

            // 'no country' stays allowed: it is a real option this select has always offered, so refusing it here would be a
            // behaviour change, not a fix. It is a one-way door - a host with a null country_id matches no portal's predicate, so
            // only a platform admin can put it back. Flagged, deliberately not changed here.
            if ($submitted === null || $submitted === '') {
                return;
            }

            // #422: judge, and store, the validated id - (int) "34.9" passed the test while MySQL stored the raw 34.9 as 35, a
            // country outside the region. Positive ids only: the [0] an empty region answers with is "reaches nobody", not a country.
            $validated = StrictId::parse($submitted);
            $inScope = array_values(array_filter(array_map('intval', PortalScope::current()->areaIds()), fn (int $id) => $id > 0));

            if ($validated === null || ! in_array($validated, $inScope, true)) {
                $form->country_id = $form->model()->getOriginal('country_id');
            } else {
                $form->country_id = $validated;
            }
        });
    }
}
