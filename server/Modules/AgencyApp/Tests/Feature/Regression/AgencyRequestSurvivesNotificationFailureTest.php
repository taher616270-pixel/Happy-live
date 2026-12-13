<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\AgencyApp\Repositories\AdditionalInfoRepository;
use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use App\Jobs\SendFirebaseNotificationsToAdmins;
use App\Models\AdminNotification;
use App\Models\NotificationTemplate;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\Notifier;

/**
 * POST /api/create-agency wrote the agency row first and mailed the staff
 * second, with the send wrapped against exactly one class:
 *
 *     } catch (\Illuminate\Database\QueryException $e) {
 *
 * Nothing the mail path actually fails with is a QueryException. A broken
 * blade (the one fixed in 1f4612c), a dead SMTP host, a missing `gmail`
 * config making the recipient null — every one of those escaped the catch and
 * came back to the app as a 500, *after* the agency had been committed.
 *
 * The applicant is then not merely confused, they are locked out: agencies
 * carries UNIQUE(app_owner_id, type) and AgencyService::create() opens with
 * "لقد قمت بتقديم طلب من قبل", so their retry is refused too. They are left
 * holding a request they were told had never happened, with a 24-hour cancel
 * window they do not know is running.
 *
 * Two things are pinned here:
 *   1. a notification failure cannot decide the request's outcome, and
 *   2. the agency row and its additional_infos row land together or not at all
 *      — AgencyObserver::created() moves the user into the agency on the first
 *      insert, and three file uploads sit between that insert and the second.
 *
 * 11-15: the staff are told on their bell (the event agencies.creation_request,
 * sent by Notifier::sendSafely), not by a mail to the `gmail` setting. The
 * failure the cases below force is the notifier's own.
 */
class AgencyRequestSurvivesNotificationFailureTest extends RegressionTestCase
{
    private const SUPERVISOR_CONF = 'docker/jobs-supervisor.conf';

    /** @var array<int, string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['additional_infos', 'users_joined_agencies'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in meow_qa_test.");
            }
        }

        // Common::upload() and LetterAvatarService both write to the web disk;
        // a fixture must not leave files in the real one.
        Storage::fake(\App\Helpers\Common::webDisk());

        // the staff event as the agencies declare it (feature:install / feature:upgrade plant it)
        NotificationTemplate::query()->where('key', 'agencies.creation_request')->get()->each->delete();
        $manifest = json_decode((string) file_get_contents(base_path('Modules/AgencyApp/feature.json')), true);
        [$defs, $problems] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'agencies');
        $this->assertSame([], $problems);
        NotificationTemplates::plant($defs, 'agencies');
    }

    /** the notifier dies on the send, the way a dead Redis or a broken template would */
    private function failTheNotifier(): void
    {
        $notifier = \Mockery::mock(Notifier::class);
        $notifier->shouldReceive('deliver')->andThrow(new \RuntimeException('the notification store is unreachable'));
        $this->app->instance(Notifier::class, $notifier);
    }

    private function applicant(): User
    {
        $user = $this->makeUser(['is_bd' => 0, 'agency_id' => null]);
        $user->forceFill(['uid' => $user->id])->save();

        return $user;
    }

    /**
     * One token per user for the whole test: minting a second one would trip
     * the single-device rule in CheckLatestToken, and a retry from the app is
     * the same device anyway.
     */
    private function authenticate(User $user): self
    {
        $this->tokens[$user->id] ??= $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $this->tokens[$user->id]);
    }

    /** The minimum payload createAgency()'s validator accepts. */
    private function payload(): array
    {
        return [
            'name'       => 'QA Agency',
            'phone'      => '01000000000',
            'apps'       => 'meow',
            'salary'     => 500,
            'host'       => 20,
            'country'    => 'Egypt',
            'face_image' => UploadedFile::fake()->image('face.jpg'),
            'back_image' => UploadedFile::fake()->image('back.jpg'),
        ];
    }

    private function submit(User $user)
    {
        return $this->authenticate($user)->post('/api/create-agency', $this->payload());
    }

    private function agenciesOwnedBy(User $user): int
    {
        return (int) DB::table('agencies')->where('app_owner_id', $user->id)->count();
    }

    /**
     * The claim, end to end: the staff notice blows up with something that is
     * not a QueryException, and the applicant is still told their request went in.
     */
    public function test_a_failing_notification_does_not_turn_a_created_agency_into_an_error(): void
    {
        $user = $this->applicant();

        $this->failTheNotifier();

        $response = $this->submit($user);

        $response->assertStatus(200);
        $this->assertTrue(
            (bool) $response->json('success'),
            'The agency row is committed before the staff are told. A notification that '
            . 'fails must not be reported to the app as a failed request.'
        );

        $agency = Agency::where('app_owner_id', $user->id)->first();
        $this->assertNotNull($agency, 'the request the user was told about must actually exist');
        $this->assertSame(
            1,
            (int) DB::table('additional_infos')->where('agency_id', $agency->id)->count(),
            'the agency and its request row must both be there'
        );
    }

    /**
     * The lock-out, which is what the user actually lives with: agencies carries
     * UNIQUE(app_owner_id, type) and create() refuses a second application, so
     * a "failed" first attempt cannot be retried away. Exactly one agency
     * exists either way — this is deliberately asserted, because "the user ends
     * up with two agencies" is the intuitive reading of the symptom and it is
     * not what the schema allows.
     */
    public function test_the_applicant_is_not_left_locked_out_after_a_notification_failure(): void
    {
        $user = $this->applicant();

        $this->failTheNotifier();

        $this->submit($user)->assertStatus(200);

        $retry = $this->submit($user);

        $this->assertSame(
            1,
            $this->agenciesOwnedBy($user),
            'a retry must never produce a second agency for the same owner'
        );
        $this->assertSame(
            407,
            $retry->status(),
            'the retry is refused because the first attempt DID land — which is only fair '
            . 'to the user if the first attempt reported success.'
        );
    }

    /**
     * The staff bell gets the request (its row names the applicant and the agency and opens the requests screen on it), and the
     * browser push is off the response path, on a queue that actually has a consumer. Same check as AdminChargeNotificationQueueTest:
     * the queue name is read out of the worker config that ships, not hard-coded here.
     */
    public function test_the_staff_bell_gets_the_request_and_its_push_is_queued_where_a_worker_consumes_it(): void
    {
        $user = $this->applicant();
        $user->forceFill(['name' => 'QA Applicant'])->save();
        $before = (int) AdminNotification::query()->max('id');

        Queue::fake();

        $this->submit($user)->assertStatus(200);

        $agency = Agency::where('app_owner_id', $user->id)->firstOrFail();
        $rows = AdminNotification::query()->where('id', '>', $before)->where('type', 'agencies_creation_requests')->get();
        $this->assertCount(1, $rows, 'one bell row for the staff');
        $this->assertSame('QA Applicant asked to open the agency QA Agency', $rows[0]->message);
        $this->assertSame('agency_request', $rows[0]->data['preview_url'] ?? null);
        $this->assertSame($agency->id, (int) ($rows[0]->data['agency_id'] ?? 0));

        $consumed = $this->consumedQueues();
        Queue::assertPushed(SendFirebaseNotificationsToAdmins::class, function ($job) use ($consumed) {
            $this->assertContains(
                $job->queue,
                $consumed,
                "The staff push was queued on '{$job->queue}', which no worker in " . self::SUPERVISOR_CONF . ' consumes.'
            );

            return true;
        });
    }

    /**
     * The other half of the same ordering problem. AgencyService::create()
     * inserts the agency (which fires AgencyObserver::created(): the user is
     * moved into the agency and given the owner milestone), then uploads the
     * two ID images, then inserts additional_infos. Anything failing in between
     * left a live agency with no request behind it — and the UNIQUE index on
     * (app_owner_id, type) then blocked the applicant permanently.
     */
    public function test_the_agency_is_not_left_behind_when_the_request_row_cannot_be_written(): void
    {
        $user = $this->applicant();

        $repository = \Mockery::mock(AdditionalInfoRepository::class);
        $repository->shouldReceive('create')->andThrow(new \RuntimeException('additional_infos write failed'));
        $this->app->bind(AdditionalInfoRepository::class, fn () => $repository);

        $this->submit($user);

        $this->assertSame(
            0,
            $this->agenciesOwnedBy($user),
            'the agency row survived a failure that happened before its request row was written: '
            . 'the applicant now owns an agency they never successfully applied for, and the '
            . 'UNIQUE(app_owner_id, type) row stops them from applying again.'
        );
        $this->assertSame(
            0,
            (int) DB::table('users_joined_agencies')->where('user_id', $user->id)->count(),
            'AgencyObserver::created() membership bookkeeping must roll back with the agency'
        );
        $this->assertNull(
            $user->fresh()->agency_id,
            'the applicant must not be left sitting inside an agency that was never created'
        );
    }

    /**
     * Same catch, different leak. Every message this endpoint returns is shown
     * to the applicant, so AgencyService's own Arabic messages belong there —
     * but a QueryException's message is the entire failed INSERT. It is not
     * hypothetical: agencies soft-deletes, so cancelling a request leaves the
     * row and its uq_agencies_app_owner_id_type entry behind, and the next
     * application 1062s. The applicant was handed the statement, the column
     * list and the index name.
     */
    public function test_a_database_failure_does_not_hand_the_applicant_the_sql(): void
    {
        $user = $this->applicant();

        $this->submit($user)->assertStatus(200);

        // Exactly what the app does today: cancel inside the window, re-apply.
        $this->authenticate($user)->post('/api/cancel-request-createAgency')->assertStatus(200);

        $message = (string) $this->submit($user)->json('message');

        foreach (['SQLSTATE', 'insert into', 'app_owner_id', 'uq_agencies'] as $leak) {
            $this->assertStringNotContainsString(
                $leak,
                $message,
                "The API answered the applicant with the raw query: '{$message}'."
            );
        }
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
