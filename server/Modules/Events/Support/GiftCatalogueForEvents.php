<?php

declare(strict_types=1);

namespace Modules\Events\Support;

use Modules\Events\Ports\GiftCatalogue as EventsGiftCatalogue;
use App\Support\FeatureCalls;
use Modules\Events\Ports\NullGiftCatalogue as NoGifts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * The events' view of the gifts catalogue (pick gifts for an event, relate them through the event's own pivot): answered by the
 * gifts feature through the gift_catalogue.* calls. Without the gifts feature nothing answers and this says
 * "no gift", the way NullGiftCatalogue of the events contract does.
 */
final class GiftCatalogueForEvents implements EventsGiftCatalogue
{
    public function installed(): bool
    {
        return FeatureCalls::call('gift_catalogue.installed', false);
    }

    public function pivot(Model $owner, string $table, string $ownerKey, string $giftKey): BelongsToMany
    {
        if (! FeatureCalls::call('gift_catalogue.installed', false)) {
            return (new NoGifts())->pivot($owner, $table, $ownerKey, $giftKey);
        }

        return $owner->belongsToMany(FeatureCalls::call('gift_catalogue.model_class', ''), $table, $ownerKey, $giftKey);
    }

    public function picker(): ?string
    {
        return FeatureCalls::call('gift_catalogue.installed', false) ? FeatureCalls::call('gift_catalogue.selectable_class', '') : null;
    }
}
