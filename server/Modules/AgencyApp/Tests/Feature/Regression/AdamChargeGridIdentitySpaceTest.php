<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Modules\AgencyApp\Tests\AgencyRegressionTestCase;

use Modules\PaymentGateways\Admin\Controllers\ChargerControllers\ChargeController as ChargerChargeController;
use App\Models\Admin;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use ReflectionMethod;

/**
 * THE CHARGE GRIDS RESOLVED A users.id AGAINST admin_users.
 *
 * Code under test:
 *   Modules/PaymentGateways/Admin/Controllers/ChargerControllers/ChargeController.php::grid()
 *   app/Traits/HelperTraits/InfoTrait.php::getAdminShow()
 *
 * The agencies' own copy of the grid (AgencyApp Admin/AgencyControllers/ChargeController) had no route and is gone (11-15): every case
 * below now runs on the charger portal's grid, the one that is still drawn.
 *
 * Both grids branched like this:
 *
 *     if ($model->user_type == 'app') { \Modules\Wallet\Support\ActorShow::getUserShow($model->user_id); }
 *     else                            { \Modules\Wallet\Support\ActorShow::getAdminShow($model->user_id); }
 *
 * charges.user_type is never the string 'app'. Every writer in the tree spells
 * it something else -- UsersChargeAction writes 'user', ChargeAction2 and
 * ShippingAgencyCoinsEngine write 'agency', Bd\WalletController writes
 * whatever receiver type it was handed, and chargUsersSleemController writes
 * users.type_user, which is an INTEGER (0..3). On PHP 8 the numeric case does
 * not even loosely equal 'app'. So the else branch is the ONLY branch these
 * grids ever take, and getAdminShow() -- Admin::find(), i.e. admin_users.id --
 * was handed a users.id on every single row.
 *
 * users.id and admin_users.id are two independent auto-increments over the same
 * numeric range (1..104664 in our data), so the outcome is the same double
 * failure this bug produced in AuthorizesAgencyAccess and AdminRepository:
 *
 *   * COLLISION -> the money screen prints a PANEL account's e-mail, real
 *     name, avatar, ROLES and PERMISSIONS in the "who was charged" column, to
 *     an agency owner / charger operator who has no business seeing any of it,
 *     and attributes somebody else's top-up to them;
 *   * NO COLLISION -> the guard right above it, Admin::where('id', user_id)
 *     ->exists(), is false, so the modal renders nothing and the real charged
 *     user is never shown at all.
 *
 * The charger column has its own copy of the mistake, in the guard rather than
 * the lookup: BOTH columns test where('id', $model->user_id) -- the charger
 * branch checks the RECEIVER's id before deciding whether to render the SENDER.
 * charger_id itself is correct (it is Auth::id() under the admin guard, which
 * AuthenticateWeb pins to 'admin'), so the sender is simply suppressed on every
 * row whose receiver does not happen to collide.
 *
 * Locked here:
 *   1. a charged app user is never rendered as a colliding panel account;
 *   2. the charged app user IS rendered (the other half of the failure);
 *   3. same for the charger portal's copy of the grid;
 *   4. the charger column still renders the real panel charger;
 *   5. a genuine panel-space receiver (user_type admin) still renders;
 *   6. an agency receiver never borrows a colliding panel account.
 */
class AdamChargeGridIdentitySpaceTest extends AgencyRegressionTestCase
{
    private int $collidingId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->collidingId = 1000 + max(
            (int) DB::table('users')->max('id'),
            (int) DB::table('admin_users')->max('id')
        );

        // The grids read Auth::id() with no explicit guard. In a real panel
        // request AuthenticateWeb pins auth.defaults.guard to 'admin'; the
        // fixture has to reproduce that or Auth::id() is null and the grid
        // filters to nothing.
        config(['auth.defaults.guard' => 'admin']);
    }

    private function makeAdminRow(?int $forceId, string $label, bool $withRole = true): int
    {
        $row = [
            'email'   => $label,
            'password'   => Hash::make('adam-charge-grid-pwd'),
            'name'       => $label . ' Display Name',
            'app_id'     => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];

        if ($forceId !== null) {
            $row['id'] = $forceId;
            DB::table('admin_users')->insert($row);
            $adminId = $forceId;
        } else {
            $adminId = (int) DB::table('admin_users')->insertGetId($row);
        }

        if ($withRole) {
            DB::table('admin_role_users')->insert([
                'user_id'    => $adminId,
                'role_id'    => $this->adminRoleId('adam-charge-grid-' . uniqid()),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $adminId;
    }

    private function makeAppUser(int $forceId, string $name): int
    {
        DB::table('users')->insert([
            'id'         => $forceId,
            'name'       => $name,
            'uid'       => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10),
            'status'     => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $forceId;
    }

    private function insertCharge(array $overrides): int
    {
        return (int) DB::table('charges')->insertGetId(array_merge([
            'charger_type'   => 'dash',
            'user_type'      => 'user',
            'amount'         => 500,
            'usd'            => 5,
            'agency_id'      => null,
            'balance_before' => 0,
            'created_at'     => now(),
            'updated_at'     => now(),
        ], $overrides));
    }

    /** Render the real grid() of the real controller, as the given panel actor. */
    private function renderGrid(Admin $actor, string $controllerClass): string
    {
        Auth::guard('admin')->login($actor);
        \Encore\Admin\Facades\Admin::guard()->login($actor);

        $controller = new $controllerClass();
        $method = new ReflectionMethod($controller, 'grid');
        $method->setAccessible(true);

        return (string) $method->invoke($controller)->render();
    }

    /**
     * THE DISCLOSURE.
     *
     * A top-up to an ordinary app user, shown in the agency owner's Charges
     * grid. The app user's id happens to equal some panel account's id.
     */
    public function test_the_charged_app_user_is_not_rendered_as_a_colliding_panel_account(): void
    {
        $panelEmail = 'qa_panel_leak_' . uniqid();
        $this->makeAdminRow($this->collidingId, $panelEmail);
        $this->makeAppUser($this->collidingId, 'QA Charged App User');

        $chargerId = $this->makeAdminRow(null, 'qa_charger_' . uniqid());
        $this->insertCharge([
            'charger_id' => $chargerId,
            'user_id'    => $this->collidingId,
            'user_type'  => 'user',
        ]);

        $html = $this->renderGrid(Admin::findOrFail($chargerId), ChargerChargeController::class);

        $this->assertStringNotContainsString(
            $panelEmail,
            $html,
            'the charges grid printed panel account admin_users.id ' . $this->collidingId
            . ' (e-mail, roles, permissions) as the charged user, because users.id '
            . $this->collidingId . ' collides with it'
        );
    }

    /** THE OTHER HALF: the real charged user must actually appear. */
    public function test_the_charged_app_user_is_actually_rendered(): void
    {
        $this->makeAppUser($this->collidingId, 'QA Charged App User Visible');

        $chargerId = $this->makeAdminRow(null, 'qa_charger_' . uniqid());
        $this->insertCharge([
            'charger_id' => $chargerId,
            'user_id'    => $this->collidingId,
            'user_type'  => 'user',
        ]);

        $html = $this->renderGrid(Admin::findOrFail($chargerId), ChargerChargeController::class);

        $this->assertStringContainsString(
            'QA Charged App User Visible',
            $html,
            'the charged app user was not rendered at all - the grid looked their users.id '
            . 'up in admin_users, found nothing, and showed an empty modal on a money screen'
        );
    }

    /** The charger portal carries its own copy of the same grid. */
    public function test_the_charger_portal_grid_has_the_same_two_failures(): void
    {
        $panelEmail = 'qa_panel_leak_' . uniqid();
        $this->makeAdminRow($this->collidingId, $panelEmail);
        $this->makeAppUser($this->collidingId, 'QA Charger Portal Receiver');

        $chargerId = $this->makeAdminRow(null, 'qa_charger_' . uniqid());
        $this->insertCharge([
            'charger_id' => $chargerId,
            'user_id'    => $this->collidingId,
            'user_type'  => 'user',
        ]);

        $html = $this->renderGrid(Admin::findOrFail($chargerId), ChargerChargeController::class);

        $this->assertStringNotContainsString(
            $panelEmail,
            $html,
            'the charger portal grid printed a colliding panel account as the charged user'
        );
        $this->assertStringContainsString(
            'QA Charger Portal Receiver',
            $html,
            'the charger portal grid did not render the charged app user'
        );
    }

    /**
     * CONTROL: charger_id genuinely IS an admin_users.id, and the operator's
     * own identity must keep rendering. It did not: the charger branch tested
     * the RECEIVER's id for existence in admin_users before rendering the
     * SENDER, so a receiver with no colliding panel row blanked the column.
     */
    public function test_the_charger_column_still_renders_the_real_panel_charger(): void
    {
        // A receiver whose users.id deliberately does NOT collide with any
        // admin_users row - the ordinary case.
        $receiverId = $this->makeAppUser($this->collidingId, 'QA Non Colliding Receiver');

        $chargerEmail = 'qa_real_charger_' . uniqid();
        $chargerId = $this->makeAdminRow(null, $chargerEmail);

        $this->insertCharge([
            'charger_id' => $chargerId,
            'user_id'    => $receiverId,
            'user_type'  => 'user',
        ]);

        $html = $this->renderGrid(Admin::findOrFail($chargerId), ChargerChargeController::class);

        $this->assertStringContainsString(
            $chargerEmail,
            $html,
            'the real panel charger was not rendered - the charger column decided on '
            . 'model->user_id instead of model->charger_id'
        );
    }

    /**
     * CONTROL: a receiver that genuinely lives in the panel space must still
     * resolve there. If the fix simply routed everything to users, this goes
     * red.
     */
    public function test_a_panel_space_receiver_still_renders_from_admin_users(): void
    {
        $receiverEmail = 'qa_panel_receiver_' . uniqid();
        $receiverId = $this->makeAdminRow(null, $receiverEmail);

        $chargerId = $this->makeAdminRow(null, 'qa_charger_' . uniqid());
        $this->insertCharge([
            'charger_id' => $chargerId,
            'user_id'    => $receiverId,
            'user_type'  => 'admin',
        ]);

        $html = $this->renderGrid(Admin::findOrFail($chargerId), ChargerChargeController::class);

        $this->assertStringContainsString(
            $receiverEmail,
            $html,
            'a genuine panel-space receiver (user_type=admin) stopped rendering'
        );
    }

    /**
     * An agency receiver: user_id is an agencies.id. It must never be resolved
     * against admin_users either.
     */
    public function test_an_agency_receiver_does_not_borrow_a_colliding_panel_account(): void
    {
        $panelEmail = 'qa_panel_leak_' . uniqid();
        $this->makeAdminRow($this->collidingId, $panelEmail);

        $agencyId = $this->insertAgency(['name' => 'QA Charge Grid Agency']);
        DB::table('agencies')->where('id', $agencyId)->update(['id' => $this->collidingId]);

        $chargerId = $this->makeAdminRow(null, 'qa_charger_' . uniqid());
        $this->insertCharge([
            'charger_id' => $chargerId,
            'user_id'    => $this->collidingId,
            'user_type'  => 'agency',
        ]);

        $html = $this->renderGrid(Admin::findOrFail($chargerId), ChargerChargeController::class);

        $this->assertStringNotContainsString(
            $panelEmail,
            $html,
            'an agency receiver was rendered as a colliding panel account'
        );
    }
}
