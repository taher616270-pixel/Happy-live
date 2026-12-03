<?php

namespace Modules\Gifts\Support;

use Modules\Gifts\Entities\GiftLog;
use Illuminate\Database\Eloquent\Builder;

/**
 * The "gift-log" tab of a user profile (country, region and BD portals; the admin panel's own copy): the gifts the profile's subject
 * RECEIVED or SENT, and their diamond total. Same fault and same fix as ProfileChargeTab (#503): the list was
 * `GiftLog::when(gift_type == 'receiver', ...)->when(gift_type == 'sender', ...)`, so any other `gift_type` (`?gift_type=zzz`, empty, an
 * array) matched neither branch, no WHERE was applied, and the tab listed EVERY gift of the platform - with `agency_id` of a foreign agency
 * it listed that agency's gifts to anybody. Now only the two sides exist, anything else is the receiver side, and the query always carries
 * the subject's own id.
 *
 * `agency_id` only ever NARROWS the subject's own rows; it is read as a plain number, and anything else (empty, text, an array) is no
 * filter at all.
 */
final class ProfileGiftTab
{
    public const RECEIVER = 'receiver';
    public const SENDER = 'sender';

    private const SIDES = [self::RECEIVER, self::SENDER];

    /** the side the tab shows: `gift_type` when it is one of the two sides, the receiver otherwise */
    public static function side(): string
    {
        $value = request()->query('gift_type');

        return is_string($value) && in_array($value, self::SIDES, true) ? $value : self::RECEIVER;
    }

    /** the agency the tab is narrowed to: a whole number, or null for no filter */
    public static function agencyId(): ?int
    {
        $value = request()->query('agency_id');

        return is_string($value) && ctype_digit($value) && strlen($value) <= 18 ? (int) $value : null;
    }

    /** the subject's gifts: received (receiver_id) or sent (sender_id) - always one of the two */
    public static function query(int|string $subjectId, string $side): Builder
    {
        return GiftLog::query()->where(self::SENDER === $side ? 'sender_id' : 'receiver_id', $subjectId);
    }
}
