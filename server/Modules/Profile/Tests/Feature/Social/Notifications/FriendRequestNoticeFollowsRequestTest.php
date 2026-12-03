<?php

declare(strict_types=1);

namespace Modules\Profile\Tests\Feature\Social\Notifications;

use App\Events\UnreadCounterIndividual;
use App\Models\User;
use App\Services\Notifications\NotificationTemplates;
use App\Services\Notifications\NotificationTypes;
use App\Support\OfficialMessageInbox;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Modules\Profile\Social\Entities\FriendRequest;
use Modules\Profile\Social\Services\FriendRequestNotices;
use Modules\Profile\Social\Services\FriendRequestService;
use Tests\TestCase;

/**
 * The bell's row of a friend request follows the request: answered from the friends page, declined, taken back by the sender, crossed or ended by a
 * block, the row of the receiver stops offering Accept / Decline at once (it says they are friends, or it is gone), and rows older than this are repaired.
 */
final class FriendRequestNoticeFollowsRequestTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        NotificationTypes::flush();
        $manifest = json_decode((string) file_get_contents(base_path('Modules/Profile/feature.json')), true);
        [$defs, $problems] = NotificationTemplates::parseSlot($manifest['slots']['notification_types'] ?? [], 'profile');
        $this->assertSame([], $problems);
        NotificationTemplates::plant($defs, 'profile');
    }

    /** @return array{0:User,1:User,2:int,3:int} asker, receiver, request id, the row of the receiver's bell */
    private function asked(): array
    {
        $asker = User::factory()->create(['name' => 'نور الهدى', 'lan' => 'ar']);
        $receiver = User::factory()->create(['name' => 'المستقبل', 'lan' => 'ar']);
        Sanctum::actingAs($asker);
        $this->postJson('/api/friend-requests', ['user_id' => $receiver->id])->assertOk();
        $id = (int) DB::table('f_profile__friend_requests')->where('sender_id', $asker->id)->where('receiver_id', $receiver->id)->value('id');

        return [$asker, $receiver, $id, $this->rowOf($receiver, FriendRequestNotices::KIND)];
    }

    private function rowOf(User $user, string $kind): int
    {
        return (int) DB::table('official_messages')->where('user_id', $user->id)->where('kind', $kind)->orderByDesc('id')->value('id');
    }

    private function data(int $rowId): array
    {
        return (array) json_decode((string) DB::table('official_messages')->where('id', $rowId)->value('data'), true);
    }

    public function test_the_row_waits_with_the_request_id_so_the_buttons_are_drawn(): void
    {
        [, , $id, $row] = $this->asked();

        $this->assertGreaterThan(0, $row);
        $this->assertSame($id, (int) $this->data($row)['request_id']);
    }

    public function test_accepting_from_the_friends_page_turns_the_row_into_friends_now_without_a_request_id(): void
    {
        [$asker, $receiver, $id, $row] = $this->asked();
        Event::fake([UnreadCounterIndividual::class]);

        Sanctum::actingAs($receiver);
        $this->postJson("/api/friend-requests/{$id}/accept")->assertOk();

        $stored = DB::table('official_messages')->where('id', $row)->first();
        $this->assertSame(FriendRequestNotices::ACCEPTED_KIND, $stored->kind);
        $this->assertSame('أصبحتما أنت و' . $asker->name . ' صديقين', $stored->content);
        $this->assertArrayNotHasKey('request_id', $this->data($row), 'no request id, no Accept / Decline in any version of the app');
        $this->assertSame($asker->id, (int) $this->data($row)['user_id'], 'a tap still opens his profile');
        Event::assertDispatched(UnreadCounterIndividual::class, fn ($e) => $e->type === 'official-messages' && ($e->extra['settled'] ?? false) === true
            && $e->extra['official_message_id'] === $row && (int) $e->user->id === (int) $receiver->id);
    }

    public function test_declining_takes_the_row_out_of_the_bell(): void
    {
        [, $receiver, $id, $row] = $this->asked();
        $this->assertTrue(OfficialMessageInbox::mark((int) $receiver->id, $row, false));
        $this->assertSame(1, DB::table('official_message_reads')->where('official_message_id', $row)->count());

        Sanctum::actingAs($receiver);
        $this->postJson("/api/friend-requests/{$id}/decline")->assertOk();

        $this->assertSame(0, DB::table('official_messages')->where('id', $row)->count());
        $this->assertSame(0, DB::table('official_message_reads')->where('official_message_id', $row)->count());
    }

    public function test_the_sender_taking_the_request_back_takes_the_row_out_of_the_receivers_bell(): void
    {
        [$asker, , $id, $row] = $this->asked();

        Sanctum::actingAs($asker);
        $this->postJson("/api/friend-requests/{$id}/cancel")->assertOk();

        $this->assertSame(0, DB::table('official_messages')->where('id', $row)->count());
    }

    public function test_asking_back_is_accepting_and_the_row_of_the_first_request_says_friends(): void
    {
        [$asker, $receiver, , $row] = $this->asked();

        Sanctum::actingAs($receiver);
        $this->postJson('/api/friend-requests', ['user_id' => $asker->id])->assertOk()->assertJsonPath('data.state', 'friends');

        $this->assertSame(FriendRequestNotices::ACCEPTED_KIND, DB::table('official_messages')->where('id', $row)->value('kind'));
    }

    public function test_both_rows_of_two_crossed_requests_say_friends_when_one_is_accepted(): void
    {
        [$asker, $receiver, $id, $row] = $this->asked();
        // the other one asked too, before the first was seen: his own request and his own row in the asker's bell
        DB::table('f_profile__friend_requests')->insert(['sender_id' => $receiver->id, 'receiver_id' => $asker->id, 'status' => FriendRequest::PENDING, 'created_at' => now(), 'updated_at' => now()]);
        $crossId = (int) DB::table('f_profile__friend_requests')->where('sender_id', $receiver->id)->where('receiver_id', $asker->id)->value('id');
        $crossRow = (int) DB::table('official_messages')->insertGetId([
            'user_id' => $asker->id, 'title' => 'x', 'content' => 'x', 'type' => 1, 'kind' => FriendRequestNotices::KIND, 'from_user_id' => $receiver->id,
            'data' => json_encode(['user_id' => $receiver->id, 'request_id' => $crossId]), 'created_at' => now(), 'updated_at' => now(),
        ]);

        Sanctum::actingAs($receiver);
        $this->postJson("/api/friend-requests/{$id}/accept")->assertOk();

        $this->assertSame(FriendRequestNotices::ACCEPTED_KIND, DB::table('official_messages')->where('id', $row)->value('kind'));
        $this->assertSame(FriendRequestNotices::ACCEPTED_KIND, DB::table('official_messages')->where('id', $crossRow)->value('kind'));
    }

    public function test_a_block_between_the_two_takes_the_waiting_row_out(): void
    {
        [$asker, $receiver, , $row] = $this->asked();

        app(FriendRequestService::class)->cancelBetween((int) $asker->id, (int) $receiver->id);

        $this->assertSame(0, DB::table('official_messages')->where('id', $row)->count());
    }

    public function test_an_answer_does_not_touch_the_row_of_somebody_elses_request(): void
    {
        [, $receiver, $id, $row] = $this->asked();
        [, , , $otherRow] = $this->asked();

        Sanctum::actingAs($receiver);
        $this->postJson("/api/friend-requests/{$id}/decline")->assertOk();

        $this->assertSame(0, DB::table('official_messages')->where('id', $row)->count());
        $this->assertSame(1, DB::table('official_messages')->where('id', $otherRow)->count());
        $this->assertArrayHasKey('request_id', $this->data($otherRow));
    }

    public function test_a_refused_answer_leaves_the_row_as_it_is(): void
    {
        [, , $id, $row] = $this->asked();
        $stranger = User::factory()->create();

        Sanctum::actingAs($stranger);
        $this->postJson("/api/friend-requests/{$id}/accept")->assertStatus(404);
        $this->postJson("/api/friend-requests/{$id}/decline")->assertStatus(404);

        $this->assertArrayHasKey('request_id', $this->data($row));
    }

    private function plantRow(User $user, string $kind, int $requestId): int
    {
        return (int) DB::table('official_messages')->insertGetId([
            'user_id' => $user->id, 'title' => 'x', 'content' => 'x', 'type' => 1, 'kind' => $kind,
            'data' => json_encode(['request_id' => $requestId]), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_a_row_of_another_kind_or_of_another_user_with_the_same_request_id_is_left_alone(): void
    {
        [, $receiver, $id, $row] = $this->asked();
        $stranger = User::factory()->create();
        $otherKind = $this->plantRow($receiver, 'something.else', $id);
        $otherUser = $this->plantRow($stranger, FriendRequestNotices::KIND, $id);

        Sanctum::actingAs($receiver);
        $this->postJson("/api/friend-requests/{$id}/decline")->assertOk();

        $this->assertSame(0, DB::table('official_messages')->where('id', $row)->count(), 'his own row of the request is gone');
        $this->assertSame('something.else', DB::table('official_messages')->where('id', $otherKind)->value('kind'));
        $this->assertSame(FriendRequestNotices::KIND, DB::table('official_messages')->where('id', $otherUser)->value('kind'));

        [$asker2, $receiver2, $id2] = $this->asked();
        $kindRow = $this->plantRow($receiver2, 'something.else', $id2);
        $userRow = $this->plantRow($stranger, FriendRequestNotices::KIND, $id2);
        Sanctum::actingAs($receiver2);
        $this->postJson("/api/friend-requests/{$id2}/accept")->assertOk();
        $this->assertSame('something.else', DB::table('official_messages')->where('id', $kindRow)->value('kind'), 'accepting leaves another kind as it is');
        $this->assertSame(FriendRequestNotices::KIND, DB::table('official_messages')->where('id', $userRow)->value('kind'), 'accepting leaves another user as he is');
        $this->assertArrayHasKey('request_id', $this->data($userRow));
    }

    public function test_a_failing_notice_is_logged_and_never_a_500_for_a_request_that_is_already_closed(): void
    {
        [$asker, $receiver, $id] = $this->asked();
        $this->app->instance(FriendRequestNotices::class, new class extends FriendRequestNotices {
            public function accepted(FriendRequest $request): void
            {
                throw new RuntimeException('bell is down');
            }

            public function gone(FriendRequest $request): void
            {
                throw new RuntimeException('bell is down');
            }
        });

        Sanctum::actingAs($receiver);
        $this->postJson("/api/friend-requests/{$id}/accept")->assertOk()->assertJsonPath('data.state', 'friends');
        $this->assertSame(1, (int) DB::table('f_profile__friend_requests')->where('id', $id)->value('status'));

        [$asker2, $receiver2, $id2] = $this->asked();
        Sanctum::actingAs($receiver2);
        $this->postJson("/api/friend-requests/{$id2}/decline")->assertOk();
        $this->assertSame(FriendRequest::DECLINED, (int) DB::table('f_profile__friend_requests')->where('id', $id2)->value('status'));

        [$asker3, $receiver3] = [User::factory()->create(), User::factory()->create()];
        Sanctum::actingAs($asker3);
        $this->postJson('/api/friend-requests', ['user_id' => $receiver3->id])->assertOk();
        app(FriendRequestService::class)->cancelBetween((int) $asker3->id, (int) $receiver3->id);
        $this->assertSame(FriendRequest::CANCELLED, (int) DB::table('f_profile__friend_requests')->where('sender_id', $asker3->id)->value('status'));
    }

    public function test_the_texts_of_the_migration_are_the_texts_of_the_lang_files(): void
    {
        $migration = require base_path('Modules/Profile/Database/Migrations/2026_11_08_120000_settle_the_friend_request_notices_already_answered.php');
        foreach ($migration::texts() as $lang => $texts) {
            foreach ($texts as $key => $text) {
                $this->assertSame(__('profile::notices.' . $key, [], $lang), strtr($text, [':name' => ':name']), "{$lang} {$key}");
            }
        }
    }

    public function test_rows_older_than_this_are_repaired_by_what_became_of_their_request(): void
    {
        $receiver = User::factory()->create(['lan' => 'ar']);
        $rows = [];
        foreach ([FriendRequest::ACCEPTED, FriendRequest::DECLINED, FriendRequest::CANCELLED, FriendRequest::PENDING] as $status) {
            $from = User::factory()->create(['name' => 'مرسل' . $status]);
            $requestId = (int) DB::table('f_profile__friend_requests')->insertGetId(['sender_id' => $from->id, 'receiver_id' => $receiver->id, 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
            $rows[$status] = (int) DB::table('official_messages')->insertGetId([
                'user_id' => $receiver->id, 'title' => 'x', 'content' => 'old', 'type' => 1, 'kind' => FriendRequestNotices::KIND, 'from_user_id' => $from->id,
                'data' => json_encode(['user_id' => $from->id, 'request_id' => $requestId]), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $before = DB::table('official_messages')->count();

        $migration = require base_path('Modules/Profile/Database/Migrations/2026_11_08_120000_settle_the_friend_request_notices_already_answered.php');
        $migration->up();
        $afterOnce = DB::table('official_messages')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all();
        $migration->up();
        $this->assertSame($afterOnce, DB::table('official_messages')->orderBy('id')->get()->map(fn ($r) => (array) $r)->all(), 'running it again changes nothing');

        $this->assertSame($before, DB::table('official_messages')->count(), 'nothing is deleted');
        $accepted = DB::table('official_messages')->where('id', $rows[FriendRequest::ACCEPTED])->first();
        $this->assertSame(FriendRequestNotices::ACCEPTED_KIND, $accepted->kind);
        $this->assertSame('أصبحتما أنت و' . 'مرسل' . FriendRequest::ACCEPTED . ' صديقين', $accepted->content);
        foreach ([FriendRequest::DECLINED, FriendRequest::CANCELLED] as $status) {
            $row = DB::table('official_messages')->where('id', $rows[$status])->first();
            $this->assertNull($row->kind);
            $this->assertSame('لم يعد طلب الصداقة من مرسل' . $status . ' متاحًا', $row->content);
            $this->assertArrayNotHasKey('request_id', $this->data($rows[$status]));
        }
        $this->assertArrayHasKey('request_id', $this->data($rows[FriendRequest::PENDING]), 'a request still waiting keeps its buttons');
    }
}
