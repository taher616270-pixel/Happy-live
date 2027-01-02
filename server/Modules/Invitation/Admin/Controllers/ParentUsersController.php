<?php

namespace Modules\Invitation\Admin\Controllers;

use App\Admin\Controllers\MainController;

use App\Admin\Presenters\UserPresenter;
use App\Helpers\Common;
use App\Models\User;
use App\Support\KnownRelations;
use Modules\Invitation\Entities\UserCodeInvitation;
use Encore\Admin\Facades\Admin;
use Encore\Admin\Grid;
use Encore\Admin\Layout\Content;

class ParentUsersController extends MainController
{
    public $permission_name = 'user-parent';

    public function index(Content $content)
    {
        if (request("name") == 'operations') {
            // the country is the Countries feature's relation on User: asked for only where it exists
            $user = User::with(KnownRelations::of(User::class, ['profile', 'country']))->find(request("useer_operation_id"));
        }

        $content->title(__('Invitation code'));

        // Show user profile card for operations page
        if (request("name") == 'operations' && isset($user) && $user) {
            $content->row($this->buildUserProfileCard($user));
        }

        $content->row(function ($row) {
            $row->column(12, $this->grid());
        });

        return parent::index($content);
    }

    private const GRIDS = ['parents', 'users', 'operations'];

    /**
     * Grid dispatch is driven by ?name=, so the value is attacker-controlled.
     * GRIDS is the ONLY thing that keeps it from reaching inherited methods.
     *
     * Do not relax this into method_exists(): that lets ?name=response,
     * ?name=title, ?name=getMiddleware and ?name=grid (unbounded self-recursion
     * until memory_limit is exhausted - kills an Octane worker) through.
     *
     * !! Most importantly it blocks ?name=store. HasResourceActions::store()
     * runs $this->form()->store(), and EnforceResourcePermission binds the
     * 'create-' check to the ROUTE action, not to the method. Reaching store()
     * from inside index() therefore bypasses the permission gate entirely.
     * Today that only fatals because this controller has no form(). The day
     * someone adds a form() here, this allowlist is the only thing standing
     * between a GET request and an unauthorised create. Keep it strict.
     *
     * Strict in_array(): exact match only, so casing differences (PHP method
     * names are case-insensitive) and non-string input (?name[]=) are rejected.
     * Laravel has already percent-decoded the value, so the comparison runs on
     * the decoded form.
     */
    protected function grid()
    {
        $name = request('name');
        if ($name === null || $name === '') {
            $name = 'parents';
        }

        // is_string() first: ?name[]=users arrives as an array, and an
        // array reaching $this->{...}() is a fatal, not a 404. Malformed
        // input is refused outright rather than quietly served the
        // default, so probing shows up as 404s instead of blending in.
        abort_unless(is_string($name) && in_array($name, self::GRIDS, true), 404);

        $grid = $this->{$name}();
        $grid->disableexport();
        $grid->disableActions();
        $grid->disableCreateButton();
        $grid->disableColumnSelector();
        return $grid;
    }



    protected function parents()
    {
        $grid = new Grid(new User());
        $countryID = Common::filteredAreaIds();
        $grid->model()->with(KnownRelations::of(User::class, ['profile', 'country']))->withCount('userCodeInvite')
            ->withSum('userCodeInvite as earn_sum', 'user_percentage')
            ->when($countryID, function ($query) use ($countryID) {
            $query->where(function ($q) use ($countryID) {
                $q->whereIn('country_id', $countryID);
            });
        })->orderByDesc('created_at')
            // an inviter is a user with a row of his own in user_code_invitations (user_id); codeInvitations joins that row's own id to a user's id,
            // so an inviter whose first row has no user of the same number was missing from the list
            ->has('userCodeInvite');

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();

            $filter->column('1/2', function ($filter) {
                $filter->where(function ($query) {
                    // The number the operator typed is what the base shows for a person (the ID; with the public-number add-on its number
                    // too). users.uid is that add-on's column: on a server without it a lookup on the column alone finds nobody.
                    $query->searchByUid($this->input);
                }, __('User'))->placeholder(__('Search by ID'));
            });
        });

        $grid->column('name', __('user'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this);
        });

        $grid->column('user_count', __("user_count"))->display(function () {
            $count = $this->user_code_invite_count;
            return \Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="accent"><i class="fa fa-users"></i> {{ $count }}</x-panel.badge>', ['count' => $count]);
        });

        $grid->column('earn', __("user_earn"))->display(function () {
            $earn = number_format($this->earn_sum ?? 0, 2);
            return \Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="success">🪙 {{ $earn }}</x-panel.badge>', ['earn' => $earn]);
        });

        $grid->column('created_at', __('created'))->sortable()->diffForHumans();

        $grid->column('action', __('action'))->display(function () {
            return \Illuminate\Support\Facades\Blade::render('<x-panel.button size="sm" variant="secondary" icon="fa fa-eye" :href="$href">{{ __(\'users\') }}</x-panel.button>', ['href' => '?name=users&ids=' . $this->id]);
        });

        return $grid;
    }

    protected function users()
    {
        $userId = request("ids");

        $grid = new Grid(new UserCodeInvitation());

        $grid->filter(function (Grid\Filter $filter) {
            $filter->expand();
            $filter->disableIdFilter();

            $filter->column('1/2', function ($filter) {
                $filter->where(function ($query) {
                    $input = $this->input;
                    $query->whereHas('invited', fn ($q) => $q->searchByUid($input));
                }, __('User'))->placeholder(__('Search by ID'));
            });
        });

        $grid->model()->with([
            'invited',
            'invited.profile',
            ...KnownRelations::onRelated(UserCodeInvitation::class, 'invited', ['country'], 'invited.'),
        ])->orderByDesc('created_at')
            ->where("user_id", $userId);

        $grid->column('invited', __('name'))->display(function () {
            return app(UserPresenter::class)->adminUserCard($this->invited);
        });

        $grid->column('user_percentage', __("user_earn"))->display(function ($val) {
            $earn = number_format($val, 2);
            return \Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="success">🪙 {{ $earn }}</x-panel.badge>', ['earn' => $earn]);
        });

        $grid->column('created_at', __('created'))->sortable()->diffForHumans();

        $grid->column('action', __('action'))->display(function () {
            return \Illuminate\Support\Facades\Blade::render('<x-panel.button size="sm" variant="secondary" icon="fa fa-list" :href="$href">{{ __(\'Operation log\') }}</x-panel.button>', ['href' => '?name=operations&useer_operation_id=' . $this->invited_id]);
        });

        return $grid;
    }

    /**
     * Build a centered profile card for the invited user
     */
    protected function buildUserProfileCard(User $user): string
    {
        $defaultImage = asset('images/businessman-icon.jpg');
        $path = \App\Support\Avatar::of($user);
        $url = getImagePath($path) ?? $defaultImage;
        if (!isImageExists($url)) {
            $url = $defaultImage;
        }

        $name = (string) preg_replace('/[\x00-\x1F\x7F]/u', '', $user->name ?? '');
        $userId = $user->id;

        $countryName = '';
        if (!empty($user->country?->flag)) {
            $countryName = (string) $user->country->transName();
        }

        $totalCharge = number_format(UserCodeInvitation::where('invited_id', $userId)->sum('invited_charge'), 2);
        $totalEarn = number_format(UserCodeInvitation::where('invited_id', $userId)->sum('user_percentage'), 2);
        $opsCount = UserCodeInvitation::where('invited_id', $userId)->count();

        $profileUrl = url((Admin::user()->type ?? '') === 'country'
            ? "country/users/profile/{$userId}"
            : "admin/users/{$userId}");

        return \Illuminate\Support\Facades\Blade::render(<<<'BLADE'
<x-panel.profile-header :title="$name" :avatar="$url"
    :number="$userId" :identity="$identity" :meta="[['fa fa-flag', $country]]"
    :stats="[[__('Operations'), $ops], [__('Total Charge'), $charge], [__('Parent Earn'), $earn]]">
    <x-slot:actions><x-panel.button variant="primary" icon="fa fa-user" :href="$profile">{{ __('View Profile') }}</x-panel.button></x-slot:actions>
</x-panel.profile-header>
BLADE, [
            'name' => $name, 'url' => $url, 'country' => $countryName, 'userId' => $userId, 'profile' => $profileUrl,
            // his ID, and under it what an add-on says about him in its own words (the public number): the kit draws both, in English, the way every profile head does
            'identity' => \App\Admin\Support\ProfileFacts::identity($user, 'profile'),
            'ops' => $opsCount, 'charge' => $totalCharge, 'earn' => $totalEarn,
        ]);
    }

    protected function operations()
    {
        $userId = request("useer_operation_id");

        $grid = new Grid(new UserCodeInvitation());
        $grid->model()->orderByDesc('created_at')
            ->where("invited_id", $userId);

        $grid->column('id', __('ID'))->display(function ($val) {
            return \Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="neutral">#{{ $val }}</x-panel.badge>', ['val' => $val]);
        });

        $grid->column('invited_charge', __("user_charge"))->display(function ($val) {
            $charge = number_format($val, 2);
            return \Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="warning">🪙 {{ $charge }}</x-panel.badge>', ['charge' => $charge]);
        });

        $grid->column('user_percentage', __("parent_earn"))->display(function ($val) {
            $earn = number_format($val, 2);
            return \Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="success">🪙 {{ $earn }}</x-panel.badge>', ['earn' => $earn]);
        });

        $grid->column('created_at', __('created'))->sortable()->display(function ($val) {
            $diff = \Carbon\Carbon::parse($val)->diffForHumans();
            return \Illuminate\Support\Facades\Blade::render('<x-panel.badge tone="neutral"><i class="fa fa-clock-o"></i> {{ $diff }}</x-panel.badge>', ['diff' => $diff]);
        });

        return $grid;
    }
}
