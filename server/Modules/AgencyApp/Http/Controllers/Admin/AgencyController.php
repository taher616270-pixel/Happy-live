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

/**
 * #348 (voice-room/meow-live-backend#233): first, safe slice of unifying this
 * controller onto AgencyPortalTrait (already shared by Bd/Country/Region).
 * Line-by-line comparison posted on #348 before any code moved.
 *
 * Adopted from the trait as byte-identical or safety-hardened, so dropped
 * here: index()/create()/show() (identical), handleDuplicateOwner()/
 * rateAgency()/response()/addFooter()/bdOptions()/ownerOptions() (identical -
 * the two Options methods took an unused $editing param here that did
 * nothing), giftLogByAgency() (trait adds a column whitelist this copy
 * lacked; every call site here already passes a literal, so behaviour is
 * unchanged and the SQL-identifier-injection shape closes for free).
 *
 * edit() is also dropped: it had ZERO scope check here (grid()/profile()
 * already filter by Common::filteredAreaIds() during a country/region
 * preview session - edit() did not), so a previewing admin could open any
 * agency's edit form by id regardless of the preview scope. The trait's
 * edit() adds authorizeAgency()/constrainAgenciesToPortal() - see
 * AdminAgencyPreviewScopeGuardTest for the before/after proof.
 *
 * Deliberately KEPT here, unchanged, because they are genuinely different
 * (not drift) - each is called out in the #348 comparison table:
 *  - profile(): serves Agency AND ShippingAgency, different tab set, no
 *    scope check yet (flagged as follow-up, not touched in this pass).
 *  - grid(): Common::filteredAreaIds() scope (conditional, preview-aware -
 *    Country/Region use a fixed always-on predicate), the is_frozen freeze
 *    switch (admin-only capability, no equivalent column in the trait's
 *    grid()), the UserPresenter owner card, and no disableView().
 *  - form()/addMainFields()/addSavingLogic()/addSavedLogic(): admin sees
 *    every Bd/user, so bdFieldRules()/ownerFieldRules() would have nothing
 *    to scope - kept as its own simpler form.
 *  - update()/store(): use AgencyObserver::$skipOwnershipTransfer instead of
 *    the trait's direct-transfer addSavedLogic() - the trait's own docblock
 *    already documents the admin panel as this exception.
 *  - acceptJoin()/adminAgency()/kickFromAgency()/rejectJoin()/
 *    balance_details(): admin-only capabilities, no equivalent anywhere else.
 */
class AgencyController extends MainController
{
    // the agencies split, card 9: this controller's parts are traits of it (same state, same instance), each in its own file. They win
    // over AgencyPortalTrait's methods of the same name exactly as this class's own methods did (the shared portal trait is untouched).
    use AgencyPortalTrait, AgencyGridBuilder, AgencyFormBuilder, AgencySaveRules, AgencyMembershipActions {
        AgencyGridBuilder::grid insteadof AgencyPortalTrait;
        AgencyFormBuilder::form insteadof AgencyPortalTrait;
        AgencyFormBuilder::addMainFields insteadof AgencyPortalTrait;
        AgencyFormBuilder::addPhoneFields insteadof AgencyPortalTrait;
        AgencySaveRules::addSavingLogic insteadof AgencyPortalTrait;
    }

    public $permission_name = 'agencies';
    public $hiddenColumns = [];

    //    public function __construct()
    //    {
    //        (new AppFeatureService)->validateStatusEnable("agencies");
    //    }

    // ------------------------------------------------------------- portal hooks
    // Required by AgencyPortalTrait's abstract contract. Some (bdSearchAjaxUrl,
    // ownerSearchAjaxUrl, assignAgencyCountryOnSave,
    // additionalCreateHiddenField) are not reached by anything admin still
    // calls today (form()/addSavingLogic() below are admin's own, unchanged) -
    // implemented faithfully anyway so a future admin-specific hook is one
    // less divergence to re-discover, not left throwing/stubbed.

    /**
     * #348: the same predicate grid() already applies - own country during a
     * country/region preview session, no restriction otherwise
     * (Common::filteredAreaIds() returns [] for unrestricted staff, which
     * ->when() reads as "no restriction"). Union-of-guards: this is what
     * closes edit()'s missing scope check for free once edit() is inherited
     * from the trait instead of overridden here.
     */
    protected function constrainAgenciesToPortal($query, string $countryColumn = 'country_id')
    {
        $countryID = Common::filteredAreaIds();

        return $query->when($countryID, fn($q) => $q->whereIn($countryColumn, $countryID));
    }

    protected function portalAgencyProfileUrl($id): string
    {
        return route('admin.agency.profile', ['id' => $id]);
    }

    protected function portalUserProfileUrl($id): string
    {
        return route('admin.users.show', ['user' => $id]);
    }

    /** Admin's own bd_id field searches every Bd (users-bd2), same as Country/Bd. */
    protected function bdSearchAjaxUrl(): string
    {
        return '/api/search/users-bd2';
    }

    protected function ownerSearchAjaxUrl(): string
    {
        return '/api/search/users3';
    }

    /** Admin sees every Bd, so no scope predicate to enforce - the country still follows the bd's own. */
    protected function assignAgencyCountryOnSave(Form $form): void
    {
        $bd = app(\Modules\AgencyApp\Support\AgencyBdAnswers::class)->find($form->bd_id);

        if ($bd) {
            if (empty($bd->country_id)) {
                $owner = User::select(['id', 'country_id'])->find($form->input('app_owner_id') ?: $form->model()->app_owner_id);
                $form->model()->country_id = $owner?->country_id ?: null;
            } else {
                $form->model()->country_id = $bd->country_id;
            }
        }
    }

    /** Admin's create form carries no extra bookkeeping field. */
    protected function additionalCreateHiddenField($row): void
    {
    }

    public function profile($id, req $request, Content $content)
    {
        if (request('tab') === 'salary') { // legacy-alias: the tab was renamed; an old bookmark lands on the earnings tab (a blank page otherwise)
            return redirect()->to(request()->fullUrlWithQuery(['tab' => 'earnings']));
        }
        if (! Admin::user()->can('*')) {
            Permission::check('show-' . $this->permission_name);
        }
        // a year or month that is not one is dropped with a word to the admin; the page reads the checked numbers (they key its caches)
        \Modules\AgencyApp\Support\TargetMonth::panelFilter($request);
        [$year, $month] = \Modules\AgencyApp\Support\TargetMonth::ofRequestOrNow();
        self::dropProfileFiltersThatAreNotOne($request);
        $uid = $request->input('uid');
        $start = $request->input('start_at');
        $end = $request->input('end_at');

        // #348: profile() had zero scope check, for either the Agency lookup
        // or its ShippingAgency fallback below - a previewing operator could
        // open any agency's profile by id regardless of the preview scope.
        // A lightweight existence gate BEFORE the cached lookup, not inside
        // it: this screen caches under a fixed "agency_{$id}_v2" key shared
        // by every portal (see AgencyPortalTrait's own profile()/
        // addSavedLogic()), so scoping inside the cached closure would leak
        // the first admin's cached result to a later, more-scoped preview
        // session that hits the same id. This check itself is never cached.
        $inScope = $this->constrainAgenciesToPortal(Agency::where('id', $id))->exists()
            || $this->constrainAgenciesToPortal(ShippingAgency::where('id', $id))->exists();

        if (!$inScope) {
            abort(404, 'Agency not found.');
        }

        $agency = Cache::remember("agency_{$id}_v2", 600, function () use ($id) {
            return Agency::query()
                ->with(['admins.user.profile', 'bd', 'owner:id,name,uid', 'owner.profile'])
                ->select('id', 'name', 'app_owner_id', 'phone', 'created_at', 'created_by', 'coins', 'bd_id', 'img')
                ->find($id);
        });

        if (!$agency) {
            $agency = Cache::remember("agency_{$id}_v2", 600, function () use ($id) {
                return ShippingAgency::query()
                    ->with(['admins.user.profile', 'owner:id,name,uid', 'owner.profile'])
                    ->select('id', 'name', 'app_owner_id', 'created_by', 'phone', 'coins', 'img')
                    ->find($id);
            });
        }

        if (!$agency) {
            abort(404, 'Agency not found.');
        }

        $adminUser = DB::table('admin_users')->where('id', $agency->created_by)->first() ?? $agency->owner;
        $pathAdmin = $adminUser?->avatar;
        $defaultImageAdmin = asset('images/businessman-icon.jpg');
        $imageUrlAdmin = getImagePath($pathAdmin);
        if (!isImageExists($imageUrlAdmin)) {
            $imageUrlAdmin = $defaultImageAdmin;
        }

        $imageUrl = $this->agencyProfileImage($agency);
        $agencyId = $agency->id ?? $id;

        // Null under the default monthly period, where the month IS the window
        // and the screen's own "August" heading is already true. Only a shorter
        // period makes a (month, year) report mean one window inside the month,
        // and then the heading has to say which one.
        $targetWindowLabel = AgencyTargetPeriod::windowLabel((int) $month, (int) $year);

        // Load ALL tab data at once for client-side tab switching (no page reload)
        ['members' => $members, 'charges' => $charges, 'targetEarnings' => $targetEarnings, 'agencyJoinRequests' => $agencyJoinRequests,
            'memberTargets' => $memberTargets, 'agencyTarget' => $agencyTarget, 'rate' => $rate, 'stars' => $stars, 'heroes' => $heroes]
            = $this->loadAgencyProfileTabs($agency, $id, $month, $year, ['members', 'charges', 'earnings', 'requests', 'targets'], $uid);

        $giftLog = \Modules\AgencyApp\Services\Agencies\HostGiftReads::board('receiver', (int) $id, withProfile: true);

        $sumTargets = \Modules\AgencyApp\Services\Agencies\HostGiftReads::sum((int) $agencyId, Boundaries::range(Boundaries::MONTH)[0], Boundaries::window(Boundaries::MONTH)[1]);

        // the gift tab's window: whole days, and only when both ends were given; the uid narrows to one sender or receiver
        $giftFrom = isset($start) && isset($end) ? Boundaries::startOfDate($start) : null;
        $giftTo = isset($start) && isset($end) ? Boundaries::window(Boundaries::DAY, Boundaries::startOfDate($end))[1] : null;
        $giftUid = isset($uid) ? $uid : null;
        $giftSLogs = \Modules\AgencyApp\Services\Agencies\HostGiftReads::logsPage((int) $id, $giftFrom, $giftTo, $giftUid, 10, 'gift_page');
        $diamonds = \Modules\AgencyApp\Services\Agencies\HostGiftReads::filteredTotal((int) $id, $giftFrom, $giftTo, $giftUid);
        $diamondsHosts = UserTargetEarning::where('user_agency_id', $id)->sum('achieved_diamond');
        $prefix = dashboardName();
        // what the member and target rows show beyond the user's own columns, for the whole page at once
        $memberRows = app(\Modules\AgencyApp\Services\Agencies\AgencyProfileMemberRows::class)->forMembers($members);
        $targetRows = app(\Modules\AgencyApp\Services\Agencies\AgencyProfileMemberRows::class)->forTargets($memberTargets, $month, $year);
        return $content
            ->title(__('agency profile'))
            ->view('agencyapp::agency_profile', compact(
                'memberRows',
                'targetRows',
                'adminUser',
                'imageUrlAdmin',
                'agency',
                'prefix',
                'members',
                'charges',
                'targetEarnings',
                'diamondsHosts',
                'agencyJoinRequests',
                'giftLog',
                'giftSLogs',
                'diamonds',
                'memberTargets',
                'targetWindowLabel',
                'agencyTarget',
                'rate',
                'stars',
                'heroes',
                'sumTargets',
                'imageUrl'
            ));
    }

    // monthBoard() / rateAgency() come from AgencyPortalTrait (one copy: the gifts feature picks the column of a board, never the caller).

    /** the holder of the suspension switch (agencies.suspend-agency) or the platform admin */
    private static function holdsSuspendSwitch(): bool
    {
        $user = Admin::user();

        return $user !== null && ($user->isAdministrator() || $user->can('*') || $user->can('agencies.suspend-agency'));
    }

    /** The only columns the agencies grid edits inline (the frozen switch). */
    private const INLINE_EDITABLE_COLUMNS = ['is_frozen'];

    public function update($id)
    {
        // _edit_inline/_editable come from the client. The saving hooks skip
        // the ownership logic for them, yet the form still writes every posted
        // field and the observer's transfer is suppressed below - so an inline
        // edit may carry the switch column and nothing else.
        if ($this->isInlineEdit() && !$this->inlineEditTouchesOnlyGridColumns()) {
            return response()->json([
                'status'  => false,
                'message' => __('validation.prohibited', ['attribute' => 'inline edit']),
            ], 422);
        }
        // the suspension switch posts is_frozen alone: only its permission's holder may (the full form ignores the field for anyone else)
        if ($this->isInlineEdit() && !self::holdsSuspendSwitch()) {
            return response()->json(['status' => false, 'message' => __('admin.deny')], 403);
        }

        // Ownership changes are handled inside the form's saving()/saved()
        // callbacks (old-owner full detach + new-owner assignment + join
        // records). Run the whole save in ONE transaction and lock the agency
        // row so a concurrent edit cannot interleave a second transfer on the
        // same agency. Earnings are never moved here: gift_logs carry their own
        // agency_id, so accumulated earnings stay with the agency, not the person.
        // This controller owns the full transfer (detach + assign + join rows +
        // milestone), so suppress AgencyObserver::updated()'s duplicate transfer
        // branch for this request only; always reset it in finally.
        AgencyObserver::$skipOwnershipTransfer = true;
        try {
            return DB::transaction(function () use ($id) {
                Agency::where('id', $id)->lockForUpdate()->first();

                return parent::update($id);
            });
        } catch (\Illuminate\Database\QueryException $e) {
            // A concurrent transfer that lost the race on the UNIQUE index
            // (agencies.app_owner_id) surfaces as MySQL error 1062. The
            // exception propagates out of the transaction closure, so all
            // writes in this attempt (new-owner assignment, old-owner detach)
            // are rolled back before we turn it into a readable form error.
            return $this->handleDuplicateOwner($e);
        } finally {
            AgencyObserver::$skipOwnershipTransfer = false;
        }
    }

    public function store()
    {
        Permission::check('create-' . $this->permission_name);

        // The grid has no inline create, and the flags turn off the saving
        // hook that assigns the owner, the BD and the country.
        if ($this->isInlineEdit()) {
            return response()->json([
                'status'  => false,
                'message' => __('validation.prohibited', ['attribute' => 'inline edit']),
            ], 422);
        }

        // Creating an agency also assigns app_owner_id, so the same UNIQUE
        // constraint can fire on INSERT. Wrap the create in a transaction so
        // the new-owner detach in saving() and the agency insert are atomic,
        // and convert a duplicate-owner 1062 into a form error.
        // Note: on create the observer's created() event grants the milestone
        // and is NOT suppressed; the flag only guards updated()'s transfer
        // branch, which never fires on insert.
        AgencyObserver::$skipOwnershipTransfer = true;
        try {
            return DB::transaction(function () {
                return parent::store();
            });
        } catch (\Illuminate\Database\QueryException $e) {
            return $this->handleDuplicateOwner($e);
        } finally {
            AgencyObserver::$skipOwnershipTransfer = false;
        }
    }

}
