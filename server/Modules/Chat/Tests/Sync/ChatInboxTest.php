<?php

namespace Modules\Chat\Tests\Sync;

use Modules\Chat\Contracts\ChatInbox;
use Modules\Profile\Social\Events\UserFollowed;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Chat\Http\Services\ChatInboxService;
use Tests\TestCase;

final class ChatInboxTest extends TestCase
{
    use \Modules\Chat\Tests\Support\OpensChatSwitches;
    use DatabaseTransactions;

    private const CONSUMERS = [
        'Modules/SwitchAccount/Http/Controllers/SwitchAccountController.php',
        'Modules/SwitchAccount/Transformers/AccountResource.php',
        'app/Services/UserCounterServices.php',
        'Modules/Profile/Social/Jobs/FollowJob.php',
        'app/Jobs/UpdateUserLastSeenJob.php',
        'app/Domain/Repositories/UserRepository.php',
        'app/Http/Resources/Api/V1/UserResource.php',
        'app/Http/Resources/Api/V2/UserResource.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('SET FOREIGN_KEY_CHECKS=0');
        Cache::flush();
    }

    protected function tearDown(): void
    {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
        parent::tearDown();
    }

    private function room(int $a, int $b, string $type = 'unknown'): int
    {
        return DB::table('chat_rooms')->insertGetId(['user_id' => $a, 'user_id2' => $b, 'type' => $type, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function message(int $room, int $from, string $status): int
    {
        return DB::table('chat_messages')->insertGetId(['chat_room_id' => $room, 'user_id' => $from, 'message' => 'm', 'type' => 'text', 'status' => $status, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_unread_and_received_counts_are_the_old_queries(): void
    {
        $room = $this->room(9001, 9002);
        $this->message($room, 9002, 'sended');
        $this->message($room, 9002, 'received');
        $this->message($room, 9002, 'seen');
        $this->message($room, 9001, 'received');
        $inbox = $this->app->make(ChatInbox::class);

        $this->assertSame(2, $inbox->unreadCount(9001));
        $this->assertSame([9001 => 2, 9002 => 1], $inbox->unreadCountMany([9001, 9002]));
        $this->assertSame(1, $inbox->receivedCount(9001));
        $this->assertSame(1, $inbox->receivedCount(9002));
    }

    public function test_mark_delivered_turns_what_waits_for_the_user_into_received(): void
    {
        $room = $this->room(9003, 9004);
        $waiting = $this->message($room, 9004, 'sended');
        $own = $this->message($room, 9003, 'sended');

        $this->app->make(ChatInbox::class)->markDelivered(9003);

        $this->assertSame('received', DB::table('chat_messages')->where('id', $waiting)->value('status'));
        $this->assertSame('sended', DB::table('chat_messages')->where('id', $own)->value('status'));
    }

    public function test_friending_turns_the_conversation_into_friends_whichever_side_opened_it(): void
    {
        $mine = $this->room(9010, 9011, 'unknown');
        $theirs = $this->room(9013, 9012, 'unknown');
        $other = $this->room(9010, 9014, 'unknown');

        event('social.friended', [9010, 9011]);
        event('social.friended', [9012, 9013]);

        $this->assertSame('friends', DB::table('chat_rooms')->where('id', $mine)->value('type'));
        $this->assertSame('friends', DB::table('chat_rooms')->where('id', $theirs)->value('type'));
        $this->assertSame('unknown', DB::table('chat_rooms')->where('id', $other)->value('type'));
    }
}
