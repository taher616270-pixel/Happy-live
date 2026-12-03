<?php

namespace Modules\Chat\Tests\Send;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Chat\Support\ChatUploads;
use Modules\Chat\Tests\Support\ChecksUploadOwnership;
use Modules\Chat\Tests\Support\OpensChatSwitches;
use Tests\TestCase;

final class ChatUploadOwnershipTest extends TestCase
{
    use ChecksUploadOwnership;
    use DatabaseTransactions;
    use OpensChatSwitches;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openChatSwitches();
        $this->withoutMiddleware([\App\Http\Middleware\CheckLatestToken::class, \App\Http\Middleware\UpdateLastSeen::class]);
    }

    public function test_a_one_to_one_message_names_only_a_file_the_sender_uploaded_for_that_kind(): void
    {
        [$me, $other, $peer] = [User::factory()->create(), User::factory()->create(), User::factory()->create()];

        $this->assertOnlyYourOwnUploadIsAccepted(
            function (User $by, array $body) use ($peer) {
                Sanctum::actingAs($by);

                return $this->postJson('api/Chat-Message', ['user_id' => $peer->id] + $body);
            },
            $me,
            $other,
            fn () => DB::table('chat_messages')->count(),
        );
    }

    public function test_a_delete_keeps_a_file_the_chat_did_not_make_and_one_another_message_still_uses(): void
    {
        [$me, $other] = [User::factory()->create(), User::factory()->create()];
        \Illuminate\Support\Facades\Storage::fake(\App\Helpers\Common::webDisk());
        $shared = $this->mint($me, 'shared.m4a', 'audio/mp4');
        $alone = $this->mint($me, 'alone.m4a', 'audio/mp4');
        $roomId = (int) DB::table('chat_rooms')->insertGetId(['user_id' => $me->id, 'user_id2' => $other->id, 'type' => 'friends', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('chat_messages')->insert(['chat_room_id' => $roomId, 'user_id' => $other->id, 'type' => 'voice', 'file' => $shared, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertADeleteTouchesOnlyUnusedUploads([$shared, $alone, 'private/b_secret_doc.pdf', 'uploads/x.php'], [$shared, 'private/b_secret_doc.pdf', 'uploads/x.php']);
        $this->assertContains($alone, ChatUploads::deletable([$alone], []), 'an upload nobody uses is removed');
    }
}
