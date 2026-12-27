<?php

namespace Modules\AgencyApp\Http\Controllers\Admin\Concerns;

use App\Helpers\Common;
use App\Models\User;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Form;
use Encore\Admin\Grid;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * The "hosts" screen shared by Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\RegionPortalAgencyUserController
 * and Modules\AgencyApp\Http\Controllers\Admin\Screens\Portal\CountryPortalAgencyUserController - the
 * Route::resource('users', ...) registered under the 'ag' prefix in each
 * portal's route file.
 *
 * Extracted 2026-09-03, closing the last of the 18 same-named Region/Country
 * controller pairs. Measured before extraction: 95.59% similar_text on file
 * content, and every one of grid()/form()/authorizeUser() >= 94% similar.
 * What actually differed was a country scope predicate, a URL prefix, and the
 * drift called out below - not the ~530 duplicated lines of grid and form
 * construction that are now here once.
 *
 * The "professional hosts" screen this trait also carried (indexProfessionals
 * / gridProfessional(), the host whose own country and whose agency's country
 * fell on opposite sides of the portal's tenancy) was removed 2026-09-29:
 * owner decision #338 retired the whole "professional" concept - a host's
 * agency is no longer expected to share its country.
 *
 * ManagesPortalHostCrud (index/show/edit/create/update + detail) already
 * carried the CRUD wrapper for this same screen; this trait carries the
 * builders it delegates to. authorizeUser() is on the class that uses both
 * (Screens\PortalAgencyUsersController): it is the scope check itself, and it
 * is the guard ManagesPortalHostCrud::show()/edit()/update() call.
 *
 * $title and $permission_name are NOT declared here on purpose. MainController
 * and Encore's AdminController already declare both with their own defaults,
 * and a trait redeclaring an inherited property with a different default is a
 * fatal "incompatible property" error raised when the class is LOADED - which
 * php -l cannot see and which takes the whole route table down with it. Same
 * note as ManagesPortalHostCrud, same reason.
 *
 * Three measured divergences were resolved rather than parameterised, because
 * each was drift with a demonstrably correct side:
 *
 *  1. The agency column was keyed 'agency' on Region and 'agency_id' on
 *     Country. 'agency' is the belongsTo RELATION, not a column, so it can
 *     never be sorted or ordered by; 'agency_id' is the real column. Region
 *     also never eager-loaded the relation its own display() closure
 *     dereferences ($this->agency), i.e. an N+1 over the whole page, while
 *     Country did. Unified on Country's side: 'agency_id', eager-loaded,
 *     sortable. The rendered markup is byte-identical either way - the
 *     display() closure ignores the column value entirely.
 *  2. Country marked id/name/agency_id sortable, Region did not. Adopted for
 *     both; it is additive and now safe (see 1).
 */
trait AgencyUserPortalTrait
{
    /**
     * The hosts' coins and diamonds on this screen: the platform's hosts screen only. A country or region portal answers false - no balance
     * column (whatever ?have_coins says), no balance in the edit form's markup and no diamond field (Karam's crawl 11-12, A10 + A11).
     */
    protected function hostScreenShowsMoney(): bool
    {
        return true;
    }

    /**
     * A host's e-mail and phone as they are stored: the platform's hosts screen only. A portal's show page names neither and its edit form
     * draws neither (their values were in the markup - Karam's crawl 11-12); a portal's create form still asks for them, empty.
     */
    protected function hostScreenShowsContact(): bool
    {
        return true;
    }

    /**
     * Make a grid builder.
     *
     * @return Grid
     */
    protected function grid()
    {
        $grid = new Grid(new User());
        $haveCoins = $this->hostScreenShowsMoney() && request()->have_coins == 1;

        // Captured here, before any display() closure is built: laravel-admin
        // rebinds $this inside those closures to the grid ROW model, so the
        // portal hooks below are unreachable from within them.
        $userProfileUrl   = fn ($id) => $this->portalUserProfileUrl($id);
        $agencyProfileUrl = fn ($id) => $this->portalAgencyProfileUrl($id);

        $hosts = $grid->model()->ofAgency()
            ->with(['profile', ...\App\Support\UserPayload::value(null, 'bag_eager', '', [], ['shape' => 'packs']), 'agency', 'userSetting'])
            ->where('is_host', 1)
            ->withCount('sameDeviceUsers');
        $this->constrainHostsToPortal($hosts);
        $grid->quickSearch();
        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->column(1 / 2, function ($filter) {
                $filter->equal('agency_id', __('agency'))->select(\Modules\AgencyApp\Support\AgencyFilterOptions::plain());

                $filter->column(1 / 2, function ($filter) {
                    $filter->where(function ($query) {
                        $input = $this->input;
                        $query->where('name', 'like', "%$input%")
                            ->orWhere('uid', 'like', "%$input%")->orWhereIn('users.id', app(\App\Contracts\DisplayId::class)->userIdsMatching((string) $input))->orWhere('email', 'like', "%$input%");
                    }, __('User'))->placeholder(__('Search by name , UID and email'));
                });
            });
        });
        $grid->column('id', __('Id'))->sortable();
        if ($haveCoins) {
            $grid->column('coin_balance', __('coins'))->display(function ($coin) {
                // the coin picture the admin set (the wallet's): no wallet, no picture
                $icon = \App\Support\FeatureCalls::call('wallet.coin_image_url', null);
                return \Modules\AgencyApp\Admin\Support\GridCells::amount(number_format($coin), $icon);
            });
        }

        $grid->column('name', __('Name'))
            ->display($this->hostNameColumnDisplay($userProfileUrl))
            ->sortable();

        $grid->column('agency_id', __('Agency'))
            ->display(function () use ($agencyProfileUrl) {
                if (request()->filled('_export_')) {
                    return $this?->agency?->name ?: __('No agency');
                }
                if (!$this->agency) {
                    return \Modules\AgencyApp\Admin\Support\GridCells::note(__('No agency'));
                }

                $imageUrl = Cache::remember("agency_image_url_{$this->agency_id}", 3600, function () {
                    $defaultImage = asset("images/icon-agency.jpg");
                    $url = getImagePath($this->agency->img) ?? $defaultImage;

                    return isImageExists($url) ? $url : $defaultImage;
                });

                return \Modules\AgencyApp\Admin\Support\GridCells::person($this->agency->name ?? '', 'ID: ' . $this->agency_id, $agencyProfileUrl($this->agency_id), $imageUrl);
            })->sortable();

        $grid->column('custom_button2', __('Number of Accounts'))->display(function () {
            $count = $this->same_device_users_count;
            return \Illuminate\Support\Facades\Blade::render('<x-panel.button variant="primary" size="sm" class="show-same-device-modal" :data-user-id="$id">{{ $count }}</x-panel.button>', ['id' => $this->id, 'count' => $count]);
        });

        $grid->disableCreateButton();
        $this->configureHostRowActions($grid);

        return $grid;
    }

    /**
     * Row actions + export toggle for the roster grid. Default: what
     * Region/Country have had since ManagesPortalHostCrud - export off, edit
     * and delete both closed (PermissionTypeSeeder never grants edit/delete
     * on 'host' to either portal, and users are never deleted regardless).
     * Override per controller for a different action surface - e.g. the
     * admin console's cross-tenant switches.
     */
    protected function configureHostRowActions($grid): void
    {
        $grid->disableExport();
        $grid->actions(
            function ($actions) {
                $actions->disableEdit();
                $actions->disableDelete();
            }
        );
    }

    /**
     * The `name` column's display closure. Default: the inline card
     * Region/Country have always rendered. Override per controller for a
     * different card renderer (e.g. the admin console's UserPresenter).
     */
    protected function hostNameColumnDisplay(callable $userProfileUrl): \Closure
    {
        return function ($name) use ($userProfileUrl) {
            if (request()->filled('_export_')) {
                return $this->name;
            }
            $path = \App\Support\Avatar::of($this);
            $defaultImage = asset("images/businessman-icon.jpg");
            $url = getImagePath($path) ?? $defaultImage;
            // the level frames are the levels feature's: without it the name has no frame (the call was a BadMethodCallException that
            // Encore drew in the place of the whole list, on every hosts screen of a server without the levels)
            $levels = \App\Support\UserExtensions::hasMethod('getImageReceiverOrSender');
            $receiver_img = $levels ? (@$this->getImageReceiverOrSender('receiver_id', 1)?->img ?? '') : '';
            $receiverImg = getImagePath($receiver_img) ?? $defaultImage;

            $sender_img = $levels ? (@$this->getImageReceiverOrSender('sender_id', 2)?->img ?? '') : '';
            $senderImg = getImagePath($sender_img) ?? $defaultImage;

            if (!isImageExists($url)) {
                $url = $defaultImage;
            }
            $showUrl = $userProfileUrl($this->id);

            return \Illuminate\Support\Facades\Blade::render(<<<'BLADE'
<a href="{{ $showUrl }}" class="pnl-ucell">
    <x-panel.avatar :src="$url" :name="$name" />
    <span>
        <bdi class="pnl-ucell__name">{{ $name }}</bdi>
        <span class="pnl-ucell__ids"><span>UID: {{ $uid }}</span></span>
        <span class="pnl-ucell__ids"><x-panel.avatar size="xs" :src="$receiverImg" /> {{ __('Receiver Level') }}</span>
        <span class="pnl-ucell__ids"><x-panel.avatar size="xs" :src="$senderImg" /> {{ __('Sender Level') }}</span>
    </span>
</a>
BLADE, ['showUrl' => \App\Admin\Support\SafeUrl::of($showUrl), 'url' => $url, 'name' => (string) $name, 'uid' => (string) @$this->uid, 'receiverImg' => $receiverImg, 'senderImg' => $senderImg]);
        };
    }

    protected function form()
    {
        $form = new Form(new User());
        $this->disableFormTools($form);
        $form->disableEditingCheck();

        $form->display('id', __('id'));
        if (!$form->isEditing()) {
            $form->text('uid', __('uid'))->creationRules([
                'required',
                Rule::unique('users', 'uid'),
                function ($attribute, $value, $fail) {
                    if (DB::table('wares')->where('value', $value)->exists()) {
                        return $fail(__('You cannot use this special ID'));
                    }
                }
            ])
                ->updateRules([
                    'required',
                    Rule::unique('users', 'uid')->ignore(request()->route('id')),
                    // نفس الشيء هنا مع التحقق من عدم وجود القيمة في جدول wares
                    function ($attribute, $value, $fail) {
                        if (DB::table('wares')->where('value', $value)->exists()) {
                            return $fail(__('القيمة موجودة بالفعل في جدول wares.'));
                        }
                    }
                ]);
        }



        $form->text('name', __('Name'));
        if ($form->isEditing()) {
            // `coin_balance` is read-only on this screen, and that is enforced where the
            // write happens rather than where the input is drawn. Encore writes
            // any DECLARED field whose column turns up in the request body
            // (Form::prepareUpdate), and a disable()d input is markup, not a
            // guard: a hand-built PUT carrying coin_balance=999999 set the balance to
            // 999999 - no lock, no delta, no ledger row - and User::boot() lit
            // the new_gift badge on the way past. Measured in
            // Modules/AgencyApp/Tests/Feature/Admin/AdminFormDiWriteTest.php.
            //
            // ignore() strips the name in Form::prepare(), ahead of every
            // saving() hook, so neither a crafted body nor any interleaving can
            // put an absolute balance in the UPDATE. Editing only: a create has
            // no row to race and no balance to erase. Coins are corrected from
            // the Users Setting screen, which applies a delta the database
            // evaluates against the row it finds.
            $form->ignore('coin_balance');
            // no oldCoinBalance any more: it was a copy of the balance in the page's markup that nothing read (UserHostingSurface takes
            // both phantom attributes off the model on every save, whatever the form posts)
        }
        // a create already drew `uid` above, with its own rules: a second input of the same name was posted too (#703)
        if ($form->isEditing()) {
            $form->text('uid', __('uid'))->updateRules(['required', "unique:users,uid,{{id}}"]);
        }

        $form->image('profile.avatar', __('image'));

        $form->image('profile.image_id', __('image Id'));
        $state = [
            'on' => ['value' => 1, 'text' => 'open', 'color' => 'primary'],
            'off' => ['value' => 0, 'text' => 'close', 'color' => 'default'],
        ];

        $form->switch('charge_status', __("charge status"))->states($state);
        $form->switch('earnings_transfer_enabled', __("earnings_transfer_enabled"))->states($state);
        $this->applyHostCountryField($form);
        // the features' own fields of this form (the games' "can play" switch ...)
        app(\App\Admin\Support\UserFormFields::class)->apply($form, 'agency-users');


        // no coin field at all, on a create as on an edit: coins enter a balance only through the charging path at the one coin price, with
        // their ledger line (a create used to take `coin_balance` from the form and mint coins with no ledger row - Karam, 11-12); a posted
        // value is dropped by the ignore() below, whoever sends it
        $form->ignore('coin_balance');
        // nor a diamonds field, on any screen (owner 11-13: the administrator adds coins only): user_diamond added the typed number to the
        // host's diamonds of the month - the target, then the pay in dollars - with no ledger line, and its hidden copy guarded nothing (the
        // browser posts it). A posted one is dropped here, whoever sends it
        $form->ignore(['user_diamond', 'oldDiamondValue', 'oldDiamoundValue']);
        // the level columns are the levels feature's: a field of a column the base does not have made every save a 500 (Unknown column) -
        // drawn only where the column is there (UserColumns, as report_user)
        $column = fn (string $name): bool => \App\Support\UserColumns::has($name);
        if (Admin::user()->can('edit-user-balance-fields')) {
            foreach (['total_sender_level' => __('Sender Level'), 'total_received_level' => __('Received Level')] as $level => $label) {
                if ($column($level)) {
                    $form->number($level, $label)->default(0);
                }
            }
            // the charge level is the charge-level feature's: no field (and no write of an attribute nobody defines) without it
            if (\App\Support\FeatureCalls::has('levels_charge.users_level')) {
                $form->number('total_charge_level', __('agencyapp::admin.charge_level'))->default(0);
            }
        }
        $contact = $this->hostScreenShowsContact() || ! $form->isEditing();
        if ($contact) {
            $form->email('email', __('Email'))->attribute('onfocus', "this.removeAttribute('readonly');")->attribute('readonly');
        }
        $form->password('password', __('Password'))->attribute('onfocus', "this.removeAttribute('readonly');")->attribute('readonly')->creationRules('required');
        // the phone is the login-by-phone feature's column: a base without it has none, and a required phone refused every save there
        if ($contact && $column('phone')) {
            $form->text('phone', __('phone'))->creationRules(['required', "unique:users,phone,{{id}}"])->updateRules(['required', "unique:users,phone,{{id}}"]);
        }
        if (! $contact) {
            $form->ignore(['email', 'phone']);
        }
        $form->switch('status', __('block status'))->options(\Modules\AgencyApp\Support\SwitchStates::passStop());
        // the user's roles, read only (owner 11-14): each changes on its own screen, and users.type_user is a label written by UserRoles::sync
        \Modules\AgencyApp\Admin\Support\AgencyUserFormFields::rolesReadOnly($form);


        return $form;
    }

    // ------------------------------------------------------------- portal hooks

    /**
     * Confine a host query to the portal's tenancy: the countries PortalScope
     * answers for the signed-in account (its own country for a country account,
     * the area's for a region, nothing for an account that reaches none).
     *
     * It must stay the same scope authorizeUser() judges a single record by, or
     * the grid and the single-record routes diverge - which is exactly how the
     * 2026-09-02 cross-tenant write on this screen happened.
     *
     * Spelled out in prose rather than code on purpose: the literal predicates
     * are what RegionCountryDedupTraitGuardTest forbids from this file, and a
     * guard with a comment for a false positive is a guard people learn to
     * ignore.
     */
    abstract protected function constrainHostsToPortal($query): void;

    abstract protected function portalUserProfileUrl($id): string;

    abstract protected function portalAgencyProfileUrl($id): string;

    /** URL prefix the same-device-users modal fetches from, trailing slash included. */
    abstract protected function portalSameDeviceUsersUrlPrefix(): string;

    /**
     * How this portal lets an operator set a host's country: Region picks from
     * the region's countries, Country stamps its single one. Whichever it is,
     * it must constrain the SAVE and not just the rendered options - see
     * AdamAgencyUserCountryScopeRegressionTest.
     */
    abstract protected function applyHostCountryField(Form $form): void;
}
