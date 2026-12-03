<?php

declare(strict_types=1);

namespace Modules\Events\Ports;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * PORT (features -> gifts): the gifts catalogue ("الهدايا") as the features that pick gifts for something (the events: the gifts a weekly
 * star / CP / period event counts) need it, so none of them names a gift class. The gifts feature binds the real one; a base without
 * it gets NullGiftCatalogue: no gift exists, the picker is not offered, nothing is related.
 *
 * What the gifts SENT add up to is the GiftLedger port; this one is the gifts themselves.
 */
interface GiftCatalogue
{
    /** is the gifts feature on this server (false = the screens that pick gifts should not offer the field) */
    public function installed(): bool;

    /**
     * The gifts an owner row picked through its own pivot table: `$owner->belongsToMany(Gift, $table, $ownerKey, $giftKey)`. Without the
     * gifts feature the relation never matches (on tables every server has), so `with('gifts')`, `$row->gifts` and `->sync()` are safe.
     */
    public function pivot(Model $owner, string $table, string $ownerKey, string $giftKey): BelongsToMany;

    /** the admin picker (a laravel-admin Selectable class) a form opens to choose gifts; null without the gifts feature */
    public function picker(): ?string;
}
