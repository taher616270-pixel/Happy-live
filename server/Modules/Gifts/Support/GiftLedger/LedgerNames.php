<?php

declare(strict_types=1);

namespace Modules\Gifts\Support\GiftLedger;

/**
 * The names of the ledger (gift_logs) that predate the gifts and are kept as they are in the table: the owner column a place fills for the
 * rows it books, and the word the events feature uses for that side of a board. The gifts name them here and nowhere else; renaming the
 * column is a data migration of its own (deferred), and then this file is the one place that changes.
 */
final class LedgerNames
{
    /** the gift_logs column that holds the owner of the place a gift was sent at (0 where the place has no owner) */
    public const OWNER_COLUMN = 'roomowner_id';

    /** the gift_logs column that holds the id of the place a gift was sent at (its name is from the days of the first place; renaming the column is deferred) */
    public const PLACE_COLUMN = 'room_id';

    /** the gift_logs column a place books its batch key under (the key that makes a retried send book once; the name is the first place's) */
    public const BATCH_KEY_COLUMN = 'room_boom_key';

    /** the gift_logs column that holds what the owner of the place was credited for a row */
    public const OWNER_OBTAIN_COLUMN = 'roomowner_obtain';

    /** how the events feature names the owners' side of its boards */
    public const OWNER_SIDE = 'place_owner';

    /**
     * The word the owners' side was called before it got a general name. Still accepted by the ledger while the callers that spell it (the PK
     * event pages and winners command, the events' GiftBoards) are changed; delete it with the last of them.
     */
    public const LEGACY_OWNER_SIDE = 'roomowner';
}
