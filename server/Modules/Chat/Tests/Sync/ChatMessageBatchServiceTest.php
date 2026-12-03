<?php

namespace Modules\Chat\Tests\Sync;

use Tests\TestCase;
use Modules\Chat\Http\Services\ChatMessageBatchService;
use Modules\Chat\Entities\ChatMessage;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;

class ChatMessageBatchServiceTest extends TestCase
{
    use DatabaseTransactions;

    private ChatMessageBatchService $service;

    private array $userIds = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = app(ChatMessageBatchService::class);
    }

    private function makeRooms(int $count): array
    {
        $ids = [];
        for ($i = 0; $i < $count; $i++) {
            $ids[] = (int) DB::table('chat_rooms')->insertGetId([
                'user_id'    => $this->userId(0),
                'user_id2'   => $this->userId(1),
                'type'       => 'private',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $ids;
    }

    private function userId(int $slot): int
    {
        if (!isset($this->userIds[$slot])) {
            $this->userIds[$slot] = (int) DB::table('users')->insertGetId([
                'name'       => 'chat-qa-' . $slot . '-' . uniqid(),
                'uid'       => 'qa' . substr(bin2hex(random_bytes(6)), 0, 10),
                'status'     => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return $this->userIds[$slot];
    }

    public function test_mark_messages_as_received_in_batch()
    {
        $roomIds = $this->makeRooms(10);

        foreach ($roomIds as $roomId) {
            for ($j = 1; $j <= 20; $j++) {
                ChatMessage::create([
                    'chat_room_id' => $roomId,
                    'user_id' => $this->userId($j % 5),
                    'message' => "Test message $j",
                    'status' => 'sended',
                ]);
            }
        }

        $result = $this->service->markMessagesAsReceivedInBatch($roomIds, $this->userId(0));

        $this->assertTrue($result['success']);
        $this->assertEquals(10, $result['total_rooms']);
        $this->assertEquals(2, $result['batches_processed']);
        $this->assertGreaterThan(0, $result['total_messages_updated']);

        $updatedCount = ChatMessage::where('status', 'received')->count();
        $this->assertGreaterThan(0, $updatedCount);
    }

}
