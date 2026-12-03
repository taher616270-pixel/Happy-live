<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Gifts;

use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Event;
use Modules\VoiceRooms\Gifts\Events\RoomGiftCredited;
use Modules\VoiceRooms\Gifts\Services\RoomDiamondStatistics;
use Modules\VoiceRooms\Gifts\Services\RoomGiftLedger;
use Modules\VoiceRooms\Gifts\Support\RoomGiftContext;
use Modules\VoiceRooms\Gifts\Support\RoomRank;

/**
 * Everything the rooms do for the gifts, in one place the rooms' provider calls: the rooms are a place gifts are sent at (RoomGiftContext
 * registers the two kinds), they hear the gifts' general events, they add their tab to the Gift Summary page and their two tabs to the
 * wallet's diamond statistics, and they answer the room questions other features ask by name.
 */
final class RoomGifts
{
    /**
     * A gift was written to the ledger and committed. Room Rank counts what is IN the ledger: the send is added once, by its batch key (a retried
     * send or a re-delivered event does not count twice, and a send that rolled back never gets here), by what its rows carry, which is the
     * price per receiver times the receivers. A normal send ships the new figure inside its own gift frame; a lucky gift is booked after the
     * fact (its job writes the ledger row when the round settles), so no gift frame carries it, and the room is told the new figure here.
     */
    public static function onGiftSent(object $sent): void
    {
        if ($sent->kind !== RoomGiftContext::KIND_AUDIO) {
            return;
        }

        RoomRank::applySent($sent->batchKey, (int) $sent->placeId, $sent->total * count($sent->receiverIds));

        if (\Illuminate\Support\Str::isUuid($sent->batchKey)) {
            return;
        }

        \Modules\VoiceRooms\Support\RoomData::sendToStream('SendCustomCommand', $sent->placeId, $sent->senderId, json_encode([
            'messageContent' => [
                'message' => 'showGifts',
                'send_id' => $sent->senderId,
                'room_rank' => numToString(RoomRank::value((int) $sent->placeId)),
            ],
        ], JSON_UNESCAPED_UNICODE));
    }

    public static function register(): void
    {
        RoomGiftContext::register();
        \Modules\VoiceRooms\Gifts\Services\GiftFrameOutbox::register();

        // a coin gift booked at a room or a live is the room-level event the room add-ons (boom, PK, target) hear; the gifts name no room
        Event::listen('Modules\Gifts\Events\GiftCredited', function (object $credited): void {
            if (in_array($credited->kind, [RoomGiftContext::KIND_AUDIO, RoomGiftContext::KIND_LIVE], true)) {
                event(new RoomGiftCredited($credited->placeId, $credited->total));
            }
        });

        // a gift written to the ledger, after the commit that wrote it
        Event::listen('Modules\\Gifts\\Events\\GiftSent', [self::class, 'onGiftSent']);

        RoomDiamondStatistics::register();

        // the room a gift was sent in, as a column of the gift log table of a profile
        if (class_exists('Modules\\Gifts\\Support\\GiftLogColumns')) {
            \Modules\Gifts\Support\GiftLogColumns::register('room', [
                'label' => fn (): string => __('room'),
                'relation' => 'room',
                'with' => 'room:id,room_name,room_cover',
                'cell' => function (object $log, \Closure $cell, string $context, string $portalPrefix) {
                    $room = $log->room;
                    if (empty($room)) {
                        return '';
                    }
                    $img = getImagePath($room->room_cover) ?: asset('images/background_room.jpg');
                    if (! isImageExists($img)) {
                        $img = asset('images/background_room.jpg');
                    }
                    $href = $context === 'portal' ? url($portalPrefix . '/users/profile/' . ($room->uid ?? 0)) : url('admin/rooms/' . $room->id);

                    return $cell($href, $img, (string) ($room->room_name ?? '-'), 'Type: ' . ($room->type ?? '-'));
                },
            ]);
        }

        FeatureCalls::register('rooms.gift_totals', 'rooms', fn (array $roomIds, $from, $to): array => RoomGiftLedger::totals($roomIds, $from, $to));
    }

    /** After every provider has booted: the rooms tab of the Gift Summary page (the page draws no room of its own). */
    public static function afterBoot(): void
    {
        $tab = FeatureCalls::call('rooms.gift_summary_tab', null);
        if (! is_array($tab) || ! class_exists('Modules\Gifts\Support\GiftSummaryTabs')) {
            return;
        }
        $entity = $tab['entity'];
        unset($tab['entity']);
        $tab['card'] = function ($row) use ($entity): string {
            $parts = $entity($row);

            return $parts === null ? '' : \Modules\Gifts\Support\GiftSummaryTabs::entityDisplay(...$parts);
        };
        \Modules\Gifts\Support\GiftSummaryTabs::register('rooms', 'rooms', $tab);
    }
}
