<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use App\Models\Admin;
use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Modules\AgencyApp\Notifications\AcceptAgency;
use Modules\AgencyApp\Notifications\RefuseAgency;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The fault eb5d507 fixed in the API, in the two panel buttons that carry the
 * same decision.
 *
 * Modules\AgencyApp\Actions\AcceptAgencyAction and RefuseAgencyAction are reached
 * through laravel-admin's _handle_action_ endpoint from BOTH panels that decide
 * agency applications:
 *
 *   Modules/AgencyApp/Http/Controllers/web/RequestAgencyController.php:207,210
 *   Modules/AgencyApp/Http/Controllers/Admin/Screens/Portal/CountryPortalRequestAgencyController.php:232,233
 *
 * Both used to put a synchronous mail in the middle of their writes, with no
 * transaction around any of it:
 *
 *   accept: agencies.status -> additional_infos.status -> changeUserAgency
 *           -> MAIL -> app(\Modules\AgencyApp\Services\AgencyNotifier::class)->acceptRequestAgency()
 *   refuse: additional_infos.status = 2 -> MAIL -> agency->delete()
 *
 * AcceptAgency and RefuseAgency import ShouldQueue but do not implement it, so
 * ->notify() hands them to the mail channel inline. A dead SMTP host therefore
 * throws from the middle of the sequence, HandleController catches it as
 * Exception and answers the admin {"status":false} -- for a decision half of
 * which is already committed, with no transaction to take it back.
 *
 * Measured through the panel, before the fix:
 *
 *   refuse  additional_infos.status = 2 and agencies.deleted_at = NULL. The
 *           application is marked refused while the agency it belongs to is
 *           still standing, with the applicant still in it.
 *   accept  agencies.status = 1 and additional_infos.status = 1 are committed,
 *           the admin is answered {"status":false}, and official_messages stays
 *           at 0 -- the applicant is told nothing at all, because the in-app
 *           message is the last statement, behind the mail.
 *
 * Neither is recoverable from the panel, and that is the part the API version
 * did not have. The pending grid selects
 *
 *     agencies.status = 0 AND additional_infos.status = 0
 *
 * (RequestAgencyController::grid():98-101), so a half-decided row is no longer
 * drawn on the only screen that carries these two buttons. There is no retry:
 * the admin was told the decision failed, and the row is gone.
 *
 * What is pinned here:
 *   1. a decision is one unit of work,
 *   2. the notification comes after it is settled and cannot undo it,
 *   3. the mail rides the queue a shipped worker actually consumes, and
 *   4. neither panel can ever leave the two tables disagreeing.
 */
class AdminAgencyDecisionActionsSurviveNotificationFailureTest extends RegressionTestCase
{
    private const SUPERVISOR_CONF = 'docker/jobs-supervisor.conf';

    private const APPLICANT_GMAIL = 'qa.panel.applicant@gmail.com';

    private const ACCEPT = \Modules\AgencyApp\Actions\AcceptAgencyAction::class;

    private const REFUSE = \Modules\AgencyApp\Actions\RefuseAgencyAction::class;

    /** @var array<int, string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['additional_infos', 'users_joined_agencies', 'official_messages', 'admin_users'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        // Common::upload() and LetterAvatarService write to the web disk while
        // the fixture request is being created.
        Storage::fake(\App\Helpers\Common::webDisk());
    }

    // ---------------------------------------------------------------- fixtures

    private function authenticate(User $user): self
    {
        // One token per user for the whole test: a second one would trip the
        // single-device rule in CheckLatestToken.
        $this->tokens[$user->id] ??= $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $this->tokens[$user->id]);
    }

    /**
     * A real pending application, made the way the app makes one, so the fixture
     * carries everything the decision reads: the additional_infos row, its
     * gmail, and the membership row AgencyObserver::created() writes.
     *
     * @return array{0: User, 1: Agency}
     */
    private function pendingRequest(): array
    {
        $applicant = User::factory()->create(['is_bd' => 0, 'agency_id' => null]);
        $applicant->forceFill(['uid' => $applicant->id])->save();

        Mail::fake();

        $this->authenticate($applicant)->post('/api/create-agency', [
            'name'       => 'QA Panel Agency',
            'phone'      => '01000000000',
            'email'      => self::APPLICANT_GMAIL,
            'apps'       => 'meow',
            'salary'     => 500,
            'host'       => 20,
            'country'    => 'Egypt',
            'face_image' => UploadedFile::fake()->image('face.jpg'),
            'back_image' => UploadedFile::fake()->image('back.jpg'),
        ])->assertStatus(200);

        $agency = Agency::where('app_owner_id', $applicant->id)->firstOrFail();

        $this->assertSame(
            self::APPLICANT_GMAIL,
            DB::table('additional_infos')->where('agency_id', $agency->id)->value('gmail'),
            'the fixture must reach the mail branch of the decision'
        );

        $this->assertTrue(
            $this->isDrawnOnThePendingGrid($agency),
            'fixture precondition: a new application must be pending on the grid'
        );

        return [$applicant->fresh(), $agency];
    }

    /**
     * A panel admin. AuthenticateWeb::PORTALS owns the /admin panel for
     * admin_users.type = 'employee' only, so any other type is force-logged-out
     * of it before the action is ever reached.
     */
    private function panelAdmin(string $type = 'employee', string $role = 'administrator', ?int $countryId = null): Admin
    {
        $id = DB::table('admin_users')->insertGetId([
            'email'   => 'qa_agency_decider_' . uniqid(),
            'password'   => bcrypt('qa-agency-decider'),
            'name'       => 'QA Agency Decider',
            'type'       => $type,
            'country_id' => $countryId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId($role, ['name' => ucfirst($role), 'type' => 'admin']),
            'user_id'    => $id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Admin::find($id);
    }

    /**
     * Press the row button the way the grid does: laravel-admin posts the action
     * class, the row key and the action form to _handle_action_, and the handler
     * trusts the id in the body.
     */
    private function press(Admin $admin, string $action, Agency $agency, string $panel = 'admin')
    {
        $this->app['auth']->forgetGuards();

        return $this->actingAs($admin, 'admin')
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
            ->post('/' . $panel . '/_handle_action_', [
                '_action' => str_replace('\\', '_', $action),
                '_model'  => str_replace('\\', '_', Agency::class),
                '_key'    => $agency->id,
                'id'      => $agency->id,
            ]);
    }

    /** Replaces the mailer with one that fails the way a dead SMTP host does. */
    private function breakTheMailer(): void
    {
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('SMTP host is unreachable'));
    }

    /**
     * The exact predicate RequestAgencyController::grid() selects on, in both
     * panels. It is what makes a half-decision unrecoverable rather than merely
     * wrong: once either column moves, the row is no longer drawn on the only
     * screen that carries the accept and refuse buttons.
     */
    private function isDrawnOnThePendingGrid(Agency $agency): bool
    {
        return DB::table('agencies')
            ->join('additional_infos', 'additional_infos.agency_id', '=', 'agencies.id')
            ->where('agencies.id', $agency->id)
            ->whereNull('agencies.deleted_at')
            ->where('agencies.status', 0)
            ->where('additional_infos.status', 0)
            ->exists();
    }

    private function liveMembershipRows(User $user, Agency $agency): int
    {
        return (int) DB::table('users_joined_agencies')
            ->where('user_id', $user->id)
            ->where('agency_id', $agency->id)
            ->whereNull('leave_date')
            ->count();
    }

    // ------------------------------------------------------------------ refuse

    /**
     * The worse of the two: the refusal mailed BEFORE deleting, so a mailer
     * failure marked the request refused and left the agency standing.
     */
    public function test_a_failing_refusal_mail_does_not_leave_the_refused_agency_standing(): void
    {
        [, $agency] = $this->pendingRequest();
        $admin = $this->panelAdmin();

        $this->breakTheMailer();

        $response = $this->press($admin, self::REFUSE, $agency);

        $this->assertNotNull(
            DB::table('agencies')->where('id', $agency->id)->value('deleted_at'),
            'the refusal did not happen: the mail threw before the delete was reached, so '
            . 'additional_infos.status is 2 while the agency is still alive with its members in it.'
        );

        $response->assertStatus(200);
        $this->assertTrue(
            (bool) $response->json('status'),
            'The refusal is already committed by the time the mail runs. Answering the admin with '
            . 'an error makes them re-decide an application that is no longer on their grid.'
        );
    }

    /**
     * The refusal is one unit. delete() soft-deletes the row and THEN fires
     * AgencyObserver::deleted(), which drops the agency's join requests,
     * detaches the owner and kicks every member. Without a transaction the
     * deleted_at -- and the additional_infos.status = 2 written before it -- are
     * already committed when that cascade fails.
     */
    public function test_a_refusal_that_cannot_finish_its_cascade_changes_nothing(): void
    {
        [, $agency] = $this->pendingRequest();
        $admin = $this->panelAdmin();

        Mail::fake();

        $membership = \Mockery::mock(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class);
        $membership->shouldReceive('kickOfAllUsersFromAgency')->andThrow(new \RuntimeException('member cascade failed'));
        $this->app->instance(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class, $membership);

        $this->press($admin, self::REFUSE, $agency);

        $this->assertNull(
            DB::table('agencies')->where('id', $agency->id)->value('deleted_at'),
            'the agency was soft-deleted by a refusal whose member cascade never completed'
        );
        $this->assertTrue(
            $this->isDrawnOnThePendingGrid($agency),
            'a refusal that did not finish moved additional_infos.status to 2, which takes the row '
            . 'off the pending grid -- the admin can no longer reach the buttons to try again.'
        );
    }

    /**
     * The send is off the response path and on a queue with a consumer. The
     * queue name is read out of the worker config that ships, so renaming it in
     * either place fails this rather than silently dropping the mail.
     */
    public function test_the_refusal_mail_is_queued_where_a_worker_consumes_it(): void
    {
        [, $agency] = $this->pendingRequest();
        $admin = $this->panelAdmin();

        Mail::fake();
        Queue::fake();

        $this->press($admin, self::REFUSE, $agency)->assertStatus(200);

        $this->assertNotificationQueuedForAConsumer(RefuseAgency::class);
        Mail::assertNothingSent();
    }

    // ------------------------------------------------------------------ accept

    /**
     * The mail sat between the acceptance writes and the in-app message, so a
     * mailer failure committed "accepted", told the applicant nothing, and
     * handed the admin an error for a decision that had landed.
     */
    public function test_a_failing_acceptance_mail_does_not_strand_a_half_accepted_agency(): void
    {
        [$applicant, $agency] = $this->pendingRequest();
        $admin = $this->panelAdmin();

        $this->breakTheMailer();

        $response = $this->press($admin, self::ACCEPT, $agency);

        $this->assertSame(
            1,
            (int) DB::table('agencies')->where('id', $agency->id)->value('status'),
            'the acceptance itself is committed before the mail is attempted'
        );
        $this->assertSame(
            1,
            $this->liveMembershipRows($applicant, $agency),
            'an accepted owner must be a live member of their own agency'
        );
        $this->assertSame(
            1,
            (int) DB::table('official_messages')->where('user_id', $applicant->id)->count(),
            'the applicant is never told their agency was accepted: '
            . 'app(\Modules\AgencyApp\Services\AgencyNotifier::class)->acceptRequestAgency() is the last statement in the action, '
            . 'behind the mail, so a dead mailer silently costs them the in-app message too.'
        );

        $response->assertStatus(200);
        $this->assertTrue(
            (bool) $response->json('status'),
            'The agency is already accepted by the time the mail runs. Answering the admin with an '
            . 'error makes them re-decide an application that is no longer on their grid.'
        );
    }

    /**
     * The other half of the accept path: the writes are one unit.
     * changeUserAgency() runs last, so anything failing there used to leave
     * agencies.status = 1 and additional_infos.status = 1 behind it -- accepted
     * on both screens, with the owner never moved into the agency.
     */
    public function test_the_acceptance_writes_land_together_or_not_at_all(): void
    {
        [, $agency] = $this->pendingRequest();
        $admin = $this->panelAdmin();

        Mail::fake();

        $membership = \Mockery::mock(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class);
        $membership->shouldReceive('changeUserAgency')->andThrow(new \RuntimeException('membership write failed'));
        $this->app->instance(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class, $membership);

        $this->press($admin, self::ACCEPT, $agency);

        $this->assertSame(
            0,
            (int) DB::table('agencies')->where('id', $agency->id)->value('status'),
            'the agency was left accepted by a decision that did not finish'
        );
        $this->assertSame(
            0,
            (int) DB::table('additional_infos')->where('agency_id', $agency->id)->value('status'),
            'the request row was left accepted by a decision that did not finish'
        );
        $this->assertTrue(
            $this->isDrawnOnThePendingGrid($agency),
            'an acceptance that did not finish took the row off the pending grid, so the admin can '
            . 'no longer reach the buttons to try again'
        );
    }

    public function test_the_acceptance_mail_is_queued_where_a_worker_consumes_it(): void
    {
        [, $agency] = $this->pendingRequest();
        $admin = $this->panelAdmin();

        Mail::fake();
        Queue::fake();

        $this->press($admin, self::ACCEPT, $agency)->assertStatus(200);

        $this->assertNotificationQueuedForAConsumer(AcceptAgency::class);
        Mail::assertNothingSent();
    }

    // ---------------------------------------------------------- country portal

    // the country portal decided agency applications until owner 11-12 (cc172cd8cf, agencies 1.7.21): it decides none now, so its
    // atomicity case left with it (ACountryDecidesNoAgencyApplicationTest holds that it runs no decision)

    // ------------------------------------------------------------------ helper

    private function assertNotificationQueuedForAConsumer(string $notification): void
    {
        $consumed = $this->consumedQueues();

        Queue::assertPushed(
            SendQueuedNotifications::class,
            function (SendQueuedNotifications $job) use ($notification, $consumed) {
                if (!$job->notification instanceof $notification) {
                    return false;
                }

                $this->assertContains(
                    $job->queue,
                    $consumed,
                    "{$notification} was queued on '{$job->queue}', which no worker in "
                    . self::SUPERVISOR_CONF . ' consumes -- the applicant would never be mailed.'
                );

                return true;
            }
        );
    }

    /**
     * Every queue name a worker in the shipped supervisor config consumes.
     *
     * @return string[]
     */
    private function consumedQueues(): array
    {
        $conf = file_get_contents(base_path(self::SUPERVISOR_CONF));

        $this->assertNotFalse($conf, self::SUPERVISOR_CONF . ' is the production worker config; it must exist.');

        preg_match_all('/queue:work[^\r\n]*?--queue=([^\s]+)/', $conf, $matches);

        $this->assertNotEmpty($matches[1], 'No queue:work workers found in ' . self::SUPERVISOR_CONF . '.');

        $queues = [];
        foreach ($matches[1] as $list) {
            foreach (explode(',', $list) as $queue) {
                $queues[] = trim($queue);
            }
        }

        return array_values(array_unique($queues));
    }
}
