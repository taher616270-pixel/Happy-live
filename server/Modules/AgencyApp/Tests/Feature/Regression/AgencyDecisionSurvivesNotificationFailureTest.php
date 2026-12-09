<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\AgencyApp\Repositories\UsersJoinedAgencyRepository;
use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Modules\AgencyApp\Notifications\AcceptAgency;
use Modules\AgencyApp\Notifications\RefuseAgency;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The same ordering fault b368334 fixed on the way IN, on the way OUT.
 *
 * POST /api/action-request-agency decides an agency application, and both of
 * its branches used to put a synchronous mail in the middle of the writes:
 *
 *   accept: updateStatus -> additional_infos -> is_host -> MAIL -> membership
 *   refuse: MAIL -> $agency->delete()
 *
 * AcceptAgency and RefuseAgency are plain Notifications (they import
 * ShouldQueue but do not implement it), so ->notify() hands them to the mail
 * channel inline. A dead SMTP host therefore throws from the middle of the
 * sequence, AgencyAppController catches it as Exception and answers the admin
 * 407 -- for a decision half of which is already committed, with no transaction
 * to take it back.
 *
 * Measured, on the path the app actually walks:
 *
 *   accept  agencies.status and additional_infos.status are both 1 and stay
 *           that way, the admin is answered 407, and the applicant gets
 *           NEITHER the mail nor the in-app message (official_messages = 0),
 *           because app(\Modules\AgencyApp\Services\AgencyNotifier::class)->acceptRequestAgency() is the last
 *           statement in the method, behind the mail. Re-deciding cannot
 *           repair it: the mailer is still dead and the agency is no longer
 *           pending.
 *   refuse   strictly worse -- the mail runs FIRST, so the agency is never
 *           deleted at all. The applicant stays pending forever and every
 *           retry meets the same dead mailer.
 *
 * The membership row behind the acceptance mail is the one thing that does NOT
 * go missing on that path: AgencyObserver::created() already wrote it when the
 * request was submitted, so exist() is true and the write is skipped anyway.
 * It is still asserted below, because it is the invariant the code is claiming
 * and it is only skipped by luck -- any owner without a live join row (an
 * imported agency, a row closed by a leave) falls into the branch that the
 * mail was standing in front of.
 *
 * What is pinned here:
 *   1. a decision is one unit of work,
 *   2. the notification comes after it is settled and cannot undo it, and
 *   3. the mail rides the queue a shipped worker actually consumes.
 */
class AgencyDecisionSurvivesNotificationFailureTest extends RegressionTestCase
{
    private const SUPERVISOR_CONF = 'docker/jobs-supervisor.conf';

    private const APPLICANT_GMAIL = 'qa.agency.applicant@gmail.com';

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

        // The guard caches the user it resolved and the instance outlives a
        // single test request, so without this the admin's call is still
        // answered as the applicant who made the request -- a silent 403 that
        // looks exactly like a broken RBAC fixture.
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $this->tokens[$user->id]);
    }

    /**
     * The deciding admin, linked the way the rest of the system links these two
     * tables: `admin_users.app_id` holds the `users.id`.
     *
     * This fixture used to give the admin row the SAME id as the app user and
     * say the coupling belonged to the endpoint. It did not -- it was the
     * identity-space bug, and the fixture was reproducing it. Keeping the
     * matching id is harmless (the row still has to exist somewhere), but the
     * link that now decides the answer is `app_id`.
     */
    private function platformAdmin(): User
    {
        $user = User::factory()->create();
        $user->forceFill(['uid' => $user->id])->save();

        $this->assertFalse(
            DB::table('admin_users')->where('id', $user->id)->exists(),
            'fixture precondition: admin_users must be free at the new user id'
        );

        DB::table('admin_users')->insert([
            'id'         => $user->id,
            'app_id'     => (string) $user->id,
            'email'   => 'qa_agency_decider_' . uniqid(),
            'password'   => Hash::make('qa-agency-decider'),
            'name'       => 'QA Agency Decider',
            'type'       => 'admin',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('admin_role_users')->insert([
            'role_id'    => $this->adminRoleId('admin', ['type' => 'admin']),
            'user_id'    => $user->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $user;
    }

    /**
     * A real pending application, made the way the app makes one, so the
     * fixture carries everything the accept path reads: the additional_infos
     * row, its gmail, and the membership row AgencyObserver::created() writes.
     *
     * @return array{0: User, 1: Agency}
     */
    private function pendingRequest(): array
    {
        $applicant = User::factory()->create(['is_bd' => 0, 'agency_id' => null]);
        $applicant->forceFill(['uid' => $applicant->id])->save();

        Mail::fake();

        $this->authenticate($applicant)->post('/api/create-agency', [
            'name'       => 'QA Agency',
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

        return [$applicant->fresh(), $agency];
    }

    private function decide(User $admin, Agency $agency, int $status)
    {
        return $this->authenticate($admin)->post('/api/action-request-agency', [
            'agency_id' => $agency->id,
            'status'    => $status,
        ]);
    }

    /** Replaces the mailer with one that fails the way a dead SMTP host does. */
    private function breakTheMailer(): void
    {
        Mail::shouldReceive('mailer')->andThrow(new \RuntimeException('SMTP host is unreachable'));
    }

    private function liveMembershipRows(User $user, Agency $agency): int
    {
        return (int) DB::table('users_joined_agencies')
            ->where('user_id', $user->id)
            ->where('agency_id', $agency->id)
            ->whereNull('leave_date')
            ->count();
    }

    // ------------------------------------------------------------------ accept

    /**
     * The mail sits between the acceptance writes and everything that follows
     * them, so a mailer failure commits "accepted" and drops the rest -- and
     * the admin is handed a 407 for a decision that landed. The assertions run
     * state-first on purpose: the response code is the symptom, the rows are
     * the damage.
     */
    public function test_a_failing_acceptance_mail_does_not_strand_a_half_accepted_agency(): void
    {
        [$applicant, $agency] = $this->pendingRequest();
        $admin = $this->platformAdmin();

        $this->breakTheMailer();

        $response = $this->decide($admin, $agency, 1);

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
            'the applicant is never told their agency was accepted: CustomNotification::'
            . 'acceptRequestAgency() is the last statement in the method, behind the mail, '
            . 'so a dead mailer silently costs them the in-app message too.'
        );

        $response->assertStatus(200);
        $this->assertTrue(
            (bool) $response->json('success'),
            'The agency is already accepted by the time the mail runs. Answering the admin '
            . 'with an error makes them re-decide an application that is no longer pending.'
        );
    }

    /**
     * The other half of the accept path: the writes are one unit. The
     * membership row is written last, so anything failing there used to leave
     * agencies.status = 1 and additional_infos.status = 1 behind it.
     */
    public function test_the_acceptance_writes_land_together_or_not_at_all(): void
    {
        [$applicant, $agency] = $this->pendingRequest();
        $admin = $this->platformAdmin();

        Mail::fake();

        $repository = \Mockery::mock(UsersJoinedAgencyRepository::class);
        $repository->shouldReceive('exist')->andReturn(false);
        $repository->shouldReceive('create')->andThrow(new \RuntimeException('membership write failed'));
        $this->app->bind(UsersJoinedAgencyRepository::class, fn () => $repository);

        $this->decide($admin, $agency, 1);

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
    }

    /**
     * The send is off the response path and on a queue with a consumer. The
     * queue name is read out of the worker config that ships, so renaming it in
     * either place fails this rather than silently dropping the mail.
     */
    public function test_the_acceptance_mail_is_queued_where_a_worker_consumes_it(): void
    {
        [, $agency] = $this->pendingRequest();
        $admin = $this->platformAdmin();

        Mail::fake();
        Queue::fake();

        $this->decide($admin, $agency, 1)->assertStatus(200);

        $this->assertNotificationQueuedForAConsumer(AcceptAgency::class);
        Mail::assertNothingSent();
    }

    // ------------------------------------------------------------------ refuse

    /**
     * The worse of the two: refuse mails FIRST and deletes SECOND, so a mailer
     * failure means the agency is never deleted at all.
     * The applicant keeps a pending request, the admin is told the refusal
     * failed, and every retry hits the same dead mailer.
     */
    public function test_a_failing_refusal_mail_does_not_leave_the_refused_agency_standing(): void
    {
        [, $agency] = $this->pendingRequest();
        $admin = $this->platformAdmin();

        $this->breakTheMailer();

        $response = $this->decide($admin, $agency, 0);

        $this->assertNotNull(
            DB::table('agencies')->where('id', $agency->id)->value('deleted_at'),
            'the refusal did not happen: the mail threw before $agency->delete() was reached, '
            . 'so the application is still pending and the admin was told the refusal failed.'
        );

        $response->assertStatus(200);
        $this->assertTrue((bool) $response->json('success'));
    }

    /**
     * The refusal is one unit too. $agency->delete() soft-deletes the row and
     * THEN fires AgencyObserver::deleted(), which drops the agency's join
     * requests, detaches the owner and kicks every member. Without a
     * transaction the deleted_at is already committed when that cascade fails,
     * leaving members inside an agency that no longer exists.
     */
    public function test_a_refusal_that_cannot_finish_its_cascade_deletes_nothing(): void
    {
        [, $agency] = $this->pendingRequest();
        $admin = $this->platformAdmin();

        Mail::fake();

        $membership = \Mockery::mock(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class);
        $membership->shouldReceive('kickOfAllUsersFromAgency')->andThrow(new \RuntimeException('member cascade failed'));
        $this->app->instance(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class, $membership);

        $this->decide($admin, $agency, 0);

        $this->assertNull(
            DB::table('agencies')->where('id', $agency->id)->value('deleted_at'),
            'the agency was soft-deleted by a refusal whose member cascade never completed'
        );
    }

    public function test_the_refusal_mail_is_queued_where_a_worker_consumes_it(): void
    {
        [, $agency] = $this->pendingRequest();
        $admin = $this->platformAdmin();

        Mail::fake();
        Queue::fake();

        $this->decide($admin, $agency, 0)->assertStatus(200);

        $this->assertNotificationQueuedForAConsumer(RefuseAgency::class);
        Mail::assertNothingSent();
    }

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
