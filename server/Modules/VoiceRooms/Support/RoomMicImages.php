<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Support;

use Modules\VoiceRooms\Contracts\RoomSeatSource;

/**
 * The `mic_images` key of a room's payload: the pictures of the seat the room wears ({open, close}), or null when it has none of its own (the app then
 * draws the general ones from app-check and the rooms' settings, as before). One place for both room resources.
 *
 * A list of rooms is read once: RoomResource::collection() calls [preload] with the ids of its page, and each card then takes its answer from what was
 * read for the request (the request's own attribute bag, so a long-lived worker never carries one request's answers into the next).
 */
final class RoomMicImages
{
    private const MEMO = 'room_mic_images';

    /** @return array{open: string, close: string}|null */
    public static function of(int $roomId): ?array
    {
        $memo = request()->attributes->get(self::MEMO);
        if (is_array($memo) && array_key_exists($roomId, $memo)) {
            return $memo[$roomId];
        }

        return self::shape(app(RoomSeatSource::class)->current($roomId));
    }

    /** Read the seats of a page of rooms in one go: every id asked for is answered (null for a room with no seat of its own). @param iterable<mixed> $roomIds */
    public static function preload(iterable $roomIds): void
    {
        $ids = [];
        foreach ($roomIds as $id) {
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }
        if ($ids === []) {
            return;
        }
        $answers = app(RoomSeatSource::class)->currentMany(array_values($ids));
        $memo = request()->attributes->get(self::MEMO);
        $memo = is_array($memo) ? $memo : [];
        foreach ($ids as $id) {
            $memo[$id] = self::shape(is_array($answers) ? ($answers[$id] ?? null) : null);
        }
        request()->attributes->set(self::MEMO, $memo);
    }

    /** @return array{open: string, close: string}|null */
    private static function shape(mixed $seat): ?array
    {
        if (! is_array($seat) || ! is_string($seat['open'] ?? null) || ! is_string($seat['close'] ?? null) || $seat['open'] === '' || $seat['close'] === '') {
            return null;
        }

        return ['open' => $seat['open'], 'close' => $seat['close']];
    }
}
