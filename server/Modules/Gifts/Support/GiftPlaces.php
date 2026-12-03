<?php

declare(strict_types=1);

namespace Modules\Gifts\Support;

use App\Support\FeatureCalls;
use Modules\Gifts\Exceptions\GiftNotSendableException;

/**
 * The places a gift can be sent from, as the gifts feature knows them: a kind (a lower case word) and an id, nothing else. The gifts
 * never name a place. A place names itself: its provider registers one feature call per kind it owns,
 *
 *   FeatureCalls::register('gift_place.<kind>', '<owner>', fn (): array => [
 *       'id_column'  => 'a gift_logs column that holds the place id (omit when the ledger has none for it)',
 *       'attribution' => false,   // true when a gift there books the receiver's agency, both family ids, the unit price and the receiver's obtain
 *       'bucket'      => '<kind>' // the word the receivers' diamond ledger line carries (defaults to the kind)
 *       'batch_key_column' => null, // a gift_logs column that holds the batch key of the send (the unique (key, receiver) pair of a retried job)
 *       'ranking_section' => null, 'ranking_column' => null, // a ranking section the place owner is credited in, and the gift_logs column that names the owner
 *       // only a place that takes the general send (POST gifts/v2/send) declares these three; without send_check the place is not reachable from it:
 *       'send_check'  => fn (User $sender, int $placeId, int $toUid): ?User => ..., // the receiver when the sender may send there, null when the place is not found / not theirs / the receiver is not in it
 *       'send_record' => fn (User $sender, User $receiver, int $placeId, object $gift, int $number, string $sourceType): void => ..., // the place's own row, inside the send's transaction
 *       'send_notify' => fn (User $sender, User $receiver, int $placeId, object $gift, int $number): void => ..., // after the commit; a throw is logged, never reaches the sender
 *   ]);
 *
 * and a place that is not installed has no call, so a gift to it is refused before a coin moves. A call is read at send time, never
 * at boot, so no provider order matters.
 */
final class GiftPlaces
{
    public static function call(string $kind): string
    {
        return 'gift_place.' . $kind;
    }

    public static function isKind(string $kind): bool
    {
        return preg_match('/^[a-z][a-z0-9_]*$/D', $kind) === 1;
    }

    /** @throws GiftNotSendableException when no installed place owns the kind */
    public static function resolve(string $kind): GiftPlace
    {
        return self::find($kind) ?? throw new GiftNotSendableException(__('gifts::api.place_unknown'));
    }

    /** The place an installed (and open) feature registered for the kind, or null. */
    public static function find(string $kind): ?GiftPlace
    {
        $declared = self::isKind($kind) ? FeatureCalls::call(self::call($kind), null) : null;
        if (! is_array($declared)) {
            return null;
        }

        return new GiftPlace(
            kind: $kind,
            idColumn: isset($declared['id_column']) ? (string) $declared['id_column'] : null,
            recordsAttribution: (bool) ($declared['attribution'] ?? false),
            bucket: (string) ($declared['bucket'] ?? $kind),
            batchKeyColumn: isset($declared['batch_key_column']) ? (string) $declared['batch_key_column'] : null,
            rankingSection: isset($declared['ranking_section']) ? (string) $declared['ranking_section'] : null,
            rankingColumn: isset($declared['ranking_column']) ? (string) $declared['ranking_column'] : null,
            sendCheck: ($declared['send_check'] ?? null) instanceof \Closure ? $declared['send_check'] : null,
            sendRecord: ($declared['send_record'] ?? null) instanceof \Closure ? $declared['send_record'] : null,
            sendNotify: ($declared['send_notify'] ?? null) instanceof \Closure ? $declared['send_notify'] : null,
        );
    }
}
