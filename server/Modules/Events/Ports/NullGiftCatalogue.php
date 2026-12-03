<?php

declare(strict_types=1);

namespace Modules\Events\Ports;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** No gifts feature on this server: no gift exists, so nothing is picked and nothing is related. */
final class NullGiftCatalogue implements GiftCatalogue
{
    public function installed(): bool
    {
        return false;
    }

    /** a relation that never matches, on the pivot table the caller owns and a table every server has (users) */
    public function pivot(Model $owner, string $table, string $ownerKey, string $giftKey): BelongsToMany
    {
        return $owner->belongsToMany(User::class, $table, $ownerKey, $giftKey)->whereRaw('0 = 1');
    }

    public function picker(): ?string
    {
        return null;
    }
}
