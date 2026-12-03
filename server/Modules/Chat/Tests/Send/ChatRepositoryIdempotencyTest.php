<?php

namespace Modules\Chat\Tests\Send;

use Illuminate\Database\QueryException;
use Modules\Chat\Http\Repositories\ChatRepository;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class ChatRepositoryIdempotencyTest extends TestCase
{
    private function discriminator(): ReflectionMethod
    {
        $method = new ReflectionMethod(ChatRepository::class, 'isClientKeyDuplicate');
        $method->setAccessible(true);

        return $method;
    }

    private function makeQueryException(string $sqlState, ?int $driverCode, string $message): QueryException
    {
        $previous = new \PDOException($message, 0);
        $previous->errorInfo = [$sqlState, $driverCode, $message];

        return new QueryException(
            'mysql',
            'insert into `chat_messages` ...',
            [],
            $previous
        );
    }

    public function test_duplicate_on_uq_msg_room_client_is_recovered(): void
    {
        $repo = new ChatRepository();
        $e = $this->makeQueryException(
            '23000',
            1062,
            "Integrity constraint violation: 1062 Duplicate entry '5-abc' for key 'uq_msg_room_client'"
        );

        $result = $this->discriminator()->invoke($repo, $e, [
            'chat_room_id' => 5,
            'client_key' => 'abc',
        ]);

        $this->assertTrue($result, 'A 1062/23000 collision on uq_msg_room_client must be treated as an idempotent retry.');
    }

    public function test_collision_on_a_different_unique_index_is_rethrown(): void
    {
        $repo = new ChatRepository();
        $e = $this->makeQueryException(
            '23000',
            1062,
            "Integrity constraint violation: 1062 Duplicate entry '5-42' for key 'uq_msg_room_seq'"
        );

        $result = $this->discriminator()->invoke($repo, $e, [
            'chat_room_id' => 5,
            'client_key' => 'abc',
        ]);

        $this->assertFalse($result, 'A collision on uq_msg_room_seq must NOT be swallowed as an idempotent retry.');
    }

}
