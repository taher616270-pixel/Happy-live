<?php

declare(strict_types=1);

namespace Modules\Gifts\Support;

/** What a place declared about itself (see {@see GiftPlaces}). */
final class GiftPlace
{
    public function __construct(
        public readonly string $kind,
        public readonly ?string $idColumn,
        public readonly bool $recordsAttribution,
        public readonly string $bucket,
        public readonly ?string $batchKeyColumn,
        public readonly ?string $rankingSection = null,
        public readonly ?string $rankingColumn = null,
        /** @var (\Closure(\App\Models\User, int, int): ?\App\Models\User)|null who may be sent a gift at this place id by this sender (the receiver), null = not found */
        public readonly ?\Closure $sendCheck = null,
        /** @var (\Closure(\App\Models\User, \App\Models\User, int, object, int, string): void)|null the place's own row, inside the send's transaction */
        public readonly ?\Closure $sendRecord = null,
        /** @var (\Closure(\App\Models\User, \App\Models\User, int, object, int): void)|null after the commit */
        public readonly ?\Closure $sendNotify = null,
    ) {
    }
}
