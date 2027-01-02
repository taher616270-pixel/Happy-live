<?php

namespace Modules\Invitation\Providers;

use Modules\Wallet\Support\Recharge\RechargeCommission;
use Modules\Invitation\Admin\Actions\InviteSwitchAction;
use App\Admin\Support\HandleActionRegistry;
use App\Admin\Support\UserRowActions;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Modules\Invitation\Entities\UserCodeInvitation;
use Modules\Invitation\Entities\UserEarnInvitation;
use Modules\Invitation\Jobs\ApplyChargeInvitationCommissionJob;
use Modules\Invitation\Services\InvitationCommission;

/**
 * The invitation code, as a feature: its own routes and services. It talks to the base through what the base
 * offers (CoinCredit, CustomNotification, the user model) and is talked to through events, never by the base
 * naming its classes.
 *
 * The routes are mounted exactly like routes/api.php is (prefix api, the api group). Where the base still registers
 * the same URL, the base's registration is the later one and wins, so mounting this provider changes nothing until the
 * base deletes its eleven routes.
 */
class InvitationServiceProvider extends ServiceProvider
{
    /** the job's name before it moved into the module: still in queue payloads and failed_jobs rows of live servers */
    private const LEGACY_JOB = 'App\\Jobs\\ApplyChargeInvitationCommissionJob';

    public function register(): void
    {
        // kill switches / mode switches with a guarded writer of their own: the generic settings savers must not touch them
        \App\Services\Settings\SensitiveKeyGuard::protect('invite_code', ['stop_invite_code']);
        // the base tells "a charge was booked" through this port; without this feature it binds the Null one
        $this->app->bind(RechargeCommission::class, InvitationCommission::class);

        // jobs queued or failed before the class moved into the module carry the old name in their payload; they must still run
        // and still be replayed by queue:retry
        if (! class_exists(self::LEGACY_JOB, false)) {
            class_alias(ApplyChargeInvitationCommissionJob::class, self::LEGACY_JOB);
        }
    }

    public function boot(): void
    {
        \Modules\Invitation\Support\UserResourceParts::register();
        // the user lists of this feature: a role that holds delete-<something> still cannot delete an account through them (AdminRbacGuard)
        \App\Admin\Support\PanelSlots::register('user_account.path', 'parent_users', 'invite_code', ['path' => 'parent-users']);
        // the "show invite code" switch of the shared user form
        \App\Admin\Support\PanelSlots::register(\App\Admin\Support\UserFormFields::PLACE, 'invite_code', 'invite_code', ['apply' => [\Modules\Invitation\Admin\Support\InviteCodeFormField::class, 'apply'], 'screens' => ['shared-users', 'agency-users'], 'order' => 12]);
        // the setting that hides the invitation code in the apps (1 = stopped); the base's my-data and app-setting answers ask it
        \App\Support\FeatureCalls::register('invite_code.stopped', 'invite_code', fn () => getSettingCash('invite_code') ?? 0);
        // the feature's panel routes that are not registry screens (closures, legacy aliases), moved out of the base route files
        $this->loadRoutesFrom(module_path('Invitation', 'Routes/admin.php'));

        $this->loadViewsFrom(module_path('Invitation', 'Resources/views'), 'invitation');
        $this->loadTranslationsFrom(module_path('Invitation', 'Resources/lang'), 'invitation');
        self::registerFeatureRegistrations();
        // the invite on/off button of the user lists; the screen appends -<screen permission> (invite-switch-users ...).
        // Ignored by the slot until the base drops 'invite-switch' from UserRowActions::BASE_KEYS.
        UserRowActions::register('invite-switch', 'invitation', fn ($row, Request $r) => new InviteSwitchAction(), 'invite-switch', 20, null, ['users', 'hosts']);

        $unpaid = 'still in failed_jobs - the inviter commission on a committed charge may be unpaid; replay with queue:retry <uuid> (idempotent), never credit by hand';
        // the prune matches a failed job by the class's short name, so rows written under the old name are kept by this rule too
        \App\Support\FailedJobs\FailedJobRules::keep(ApplyChargeInvitationCommissionJob::class, $unpaid, 'invitation');

        // what the panel's shared executors may run for this feature (was a line in HandleActionPolicy's ACTIONS and DELETE_PERMISSIONS)
        HandleActionRegistry::register('invitation', [
            'actions' => [
                InviteSwitchAction::class => ['models' => [\App\Models\User::class], 'permissions' => ['invite-switch-users', 'invite-switch-hosts']],
            ],
            'deletePermissions' => [UserCodeInvitation::class => 'user-parent'],
        ]);

        // the user's invitation relations lived on the base User model; the names stay exactly as they were (callers spell them)
        User::resolveRelationUsing('codeInvitations', fn (User $u) => $u->belongsToMany(User::class, 'user_code_invitations', 'user_id', 'id')->withPivot('updated_at'));
        User::resolveRelationUsing('codeInvitationsEarn', fn (User $u) => $u->hasMany(UserEarnInvitation::class, 'parent_id'));
        User::resolveRelationUsing('userCodeInvite', fn (User $u) => $u->hasMany(UserCodeInvitation::class, 'user_id'));

        // the 7 migrations of the two invitation tables live in the module (moved from database/migrations with the
        // same names, so every database's Ran rows still hold); a switched-off module loads none of them
        $this->loadMigrationsFrom(module_path('Invitation', 'Database/Migrations'));

        if (! $this->app->routesAreCached()) {
            Route::prefix('api')
                ->middleware('api')
                ->group(module_path('Invitation', 'Routes/api.php'));
        }
    }

    /** what the base needs to know about this feature by name (its switch, its routes, its card): told to the base, not held by it */
    public static function registerFeatureRegistrations(): void
    {
        \App\Support\FeatureRegistrations::guard('invite_code', 'invite_code', ['api/explain-invitation', 'api/parent-statistic', 'api/parent-user', 'api/user-earn-from-invitation', 'api/create-code-invitation', 'api/add-code-invitation', 'api/invitations'], ['app_feature' => 'invite_code']);
    }
}
