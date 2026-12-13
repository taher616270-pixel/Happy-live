<?php

namespace Modules\AgencyApp\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;

use Modules\AgencyApp\Entities\Agency;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * The rest of the agency-request path, where the same two habits show up again.
 *
 * Ordering, in cancel_request_createAgency(): $agency->delete() committed on
 * its own and additional_infos was moved to "cancelled" after it. The gap is
 * not academic — delete() fires AgencyObserver::deleted(), which kicks every
 * member and detaches the owner, so there is a lot of work between the
 * soft-delete and the second write. If the second write does not happen the
 * agency is gone while its request row still reads status 0, and agencies
 * soft-deletes: the UNIQUE(app_owner_id, type) row stays, so the applicant's
 * next application 1062s. They cancelled and are now locked out.
 *
 * Dead guards, two of them, both comparing a timestamp against itself:
 *
 *     $time_after24 = Carbon::parse($agency->created_at)->addHours(24);
 *     if ($agency->created_at > $time_after24)          // never true
 *     if ($additional->created_at <= $time_after24)     // always true
 *
 * The 24-hour cancel window the message names has therefore never existed, in
 * either the enforcement or the flag the app reads to draw the button.
 *
 * And one more in AgencyService::create(): its "you already applied" check
 * asked findAgencyByOwnerId($userId, 0), which filters with `if ($status)` —
 * 0 is falsy, so the filter was dropped and the check matched every agency the
 * user owns, including a live accepted one.
 */
class AgencyRequestCancelIsAtomicAndTimeBoundTest extends RegressionTestCase
{
    /** @var array<int, string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['additional_infos', 'users_joined_agencies'] as $table) {
            if (!Schema::hasTable($table)) {
                $this->markTestSkipped("required table `{$table}` missing in the test DB.");
            }
        }

        Storage::fake(\App\Helpers\Common::webDisk());
    }

    private function authenticate(User $user): self
    {
        $this->tokens[$user->id] ??= $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer ' . $this->tokens[$user->id]);
    }

    private function applicant(): User
    {
        $user = User::factory()->create(['is_bd' => 0, 'agency_id' => null]);
        $user->forceFill(['uid' => $user->id])->save();

        return $user;
    }

    private function apply(User $user)
    {
        Mail::fake();

        // Arabic on purpose: the messages below are asserted verbatim, and they
        // follow X-localization since they stopped being Arabic literals (#135).
        return $this->authenticate($user)->withHeaders(['X-localization' => 'ar'])->post('/api/create-agency', [
            'name'       => 'QA Agency',
            'phone'      => '01000000000',
            'email'      => 'qa.agency.applicant@gmail.com',
            'apps'       => 'meow',
            'salary'     => 500,
            'host'       => 20,
            'country'    => 'Egypt',
            'face_image' => UploadedFile::fake()->image('face.jpg'),
            'back_image' => UploadedFile::fake()->image('back.jpg'),
        ]);
    }

    /** A live pending request, made the way the app makes one. */
    private function pendingRequest(): array
    {
        $user = $this->applicant();
        $this->apply($user)->assertStatus(200);

        return [$user, Agency::where('app_owner_id', $user->id)->firstOrFail()];
    }

    /** Push a request back in time, both rows the window is read from. */
    private function age(Agency $agency, int $hours): void
    {
        $when = now()->subHours($hours);

        DB::table('agencies')->where('id', $agency->id)->update(['created_at' => $when]);
        DB::table('additional_infos')->where('agency_id', $agency->id)->update(['created_at' => $when]);
    }

    // ------------------------------------------------------------ atomicity

    /**
     * The cancel is one unit of work. The failure injected here is inside
     * AgencyObserver::deleted(), which is where the real risk lives: the
     * soft-delete UPDATE has already run by the time that observer fires.
     */
    public function test_a_cancel_that_cannot_finish_leaves_the_request_untouched(): void
    {
        [$user, $agency] = $this->pendingRequest();

        $membership = \Mockery::mock(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class);
        $membership->shouldReceive('kickOfAllUsersFromAgency')->andThrow(new \RuntimeException('member cascade failed'));
        $this->app->instance(\Modules\AgencyApp\Support\Agencies\AgencyMembership::class, $membership);

        $this->authenticate($user)->post('/api/cancel-request-createAgency');

        $this->assertNull(
            DB::table('agencies')->where('id', $agency->id)->value('deleted_at'),
            'the agency was soft-deleted by a cancel that never reached the request row: '
            . 'agencies soft-deletes, so its UNIQUE(app_owner_id, type) row survives and the '
            . 'applicant can neither see the request nor make a new one.'
        );
        $this->assertSame(
            0,
            (int) DB::table('additional_infos')->where('agency_id', $agency->id)->value('status'),
            'the request row and the agency must move together'
        );
    }

    public function test_a_cancel_inside_the_window_still_cancels_both_rows(): void
    {
        [$user, $agency] = $this->pendingRequest();

        $this->authenticate($user)
            ->post('/api/cancel-request-createAgency')
            ->assertStatus(200);

        $this->assertNotNull(
            DB::table('agencies')->where('id', $agency->id)->value('deleted_at'),
            'a cancel inside the window must still work'
        );
        $this->assertSame(
            3,
            (int) DB::table('additional_infos')->where('agency_id', $agency->id)->value('status'),
            'the request row must be marked cancelled with it'
        );
    }

    // ----------------------------------------------------------- the window

    /**
     * Owner, 2026-09-07: a pending request can be cancelled at any age.
     *
     * The code used to carry a 24-hour window whose condition compared
     * created_at against created_at + 24h - false for every row that ever
     * existed - so it was never enforced. Repairing it would have started
     * restricting people who had never been restricted, and left anyone whose
     * agency simply never answered unable to cancel AND unable to apply
     * elsewhere. The guard and its message were removed instead.
     */
    public function test_a_request_of_any_age_can_still_be_cancelled(): void
    {
        [$user, $agency] = $this->pendingRequest();
        $this->age($agency, 48);

        $response = $this->authenticate($user)->post('/api/cancel-request-createAgency');

        $this->assertTrue(
            (bool) $response->json('success'),
            'a two-day-old pending request was refused - the removed 24-hour window is back'
        );
        $this->assertNotNull(
            DB::table('agencies')->where('id', $agency->id)->value('deleted_at'),
            'the cancel reported success but the agency row is still live'
        );
    }

    /**
     * The flag the app draws the button from has to agree with the endpoint: a
     * button offered for a request the endpoint would refuse is worse than no
     * button, and so is a request the endpoint accepts with no button to reach it.
     */
    public function test_the_cancel_button_is_offered_for_a_request_of_any_age(): void
    {
        [$user, $agency] = $this->pendingRequest();
        $this->age($agency, 48);

        $response = $this->authenticate($user)->get('/api/agency-request-info');

        $this->assertTrue(
            (bool) $response->json('data.can_cancel_request'),
            'agency-request-info withheld a cancel button the endpoint would have accepted'
        );
    }

    public function test_the_cancel_button_is_offered_inside_the_window(): void
    {
        [$user] = $this->pendingRequest();

        $response = $this->authenticate($user)->get('/api/agency-request-info');

        $this->assertTrue(
            (bool) $response->json('data.can_cancel_request'),
            'a fresh request must still be cancellable'
        );
    }

    // ------------------------------------------------- the dropped 0 filter

    /**
     * AgencyService::create() asked findAgencyByOwnerId($userId, 0) for a
     * PENDING request, and AgencyRepository filters with `if ($status)`. Zero
     * is falsy, so the filter was never applied and the pending branch answered
     * every owner — including one whose agency is live and accepted — with
     * "you already applied and nobody has acted on it".
     */
    public function test_an_owner_whose_agency_is_live_is_told_they_own_one(): void
    {
        [$user, $agency] = $this->pendingRequest();

        DB::table('agencies')->where('id', $agency->id)->update(['status' => 1]);

        $message = (string) $this->apply($user)->json('message');

        $this->assertSame(
            __('agencyapp::api.already_own_agency', [], 'ar'), // the module's Arabic text moved on (agencies 1.8.33, 11-23): the key, not a copy of its words
            $message,
            'the owner of a live agency was pointed at a pending request that does not exist'
        );
    }

    public function test_an_owner_with_a_pending_request_is_still_told_it_is_pending(): void
    {
        [$user] = $this->pendingRequest();

        $this->assertSame(
            __('agencyapp::api.agency_request_pending', [], 'ar'),
            (string) $this->apply($user)->json('message'),
            'the pending branch must survive the reordering'
        );
    }
}
