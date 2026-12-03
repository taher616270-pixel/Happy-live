<?php

declare(strict_types=1);

namespace Modules\Chat\Contracts;

/**
 * PORT (chat): what the base asks the chat about a user's conversations. Plain data in, plain data out.
 */
interface ChatInbox
{
    /** Messages in the user's conversations that the other side sent and the user has not seen. */
    public function unreadCount(int $userId): int;

    /**
     * @param  list<int>  $userIds
     * @return array<int,int>  user id => unread count, one entry per id asked
     */
    public function unreadCountMany(array $userIds): array;

    /** Messages this user sent that reached the other side but were not seen yet (status `received`). */
    public function receivedCount(int $userId): int;

    /** The user is online: everything waiting for him in his conversations becomes "received". Safe to repeat. */
    public function markDelivered(int $userId): void;

    /**
     * Put a card (a message of a feature's own `$type`, its content the JSON of `$payload`) from $senderId into the direct conversation
     * with $receiverId, creating the conversation when there is none. Runs inside the caller's transaction: the realtime push waits for
     * its commit. Returns the message id, or null when the base has no chat (the caller's own row stays; the card just is not shown).
     *
     * @param  array<string, mixed>  $payload
     */
    public function sendCard(int $senderId, int $receiverId, string $type, array $payload): ?int;

    /**
     * The payload of card $messageId when it exists and is a card of $type, else null.
     *
     * @return array<string, mixed>|null
     */
    public function card(int $messageId, string $type): ?array;

    /** @param  array<string, mixed>  $payload  replaces the content of the card $messageId */
    public function updateCard(int $messageId, array $payload): void;
}
