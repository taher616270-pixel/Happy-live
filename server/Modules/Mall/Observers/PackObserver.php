<?php

declare(strict_types=1);

namespace Modules\Mall\Observers;

use Modules\Mall\Models\Pack;
use Modules\Mall\Support\IdentityLook;

/**
 * A pack the user wears as a frame shows next to his name wherever his identity is pushed: putting one on, taking it off, its end, its owner changing and its
 * deletion tell the identity push (IdentityLook::changed). Only writes through the model reach here; the ones around it say it themselves.
 */
final class PackObserver
{
    /** what decides which frame (if any) a user wears */
    private const DECIDES = ['is_used', 'expire', 'target_id', 'type', 'user_id', 'vip_user_id', 'deleted_at'];

    public function saved(Pack $pack): void
    {
        $isFrame = (int) $pack->type === IdentityLook::FRAME || (int) $pack->getOriginal('type') === IdentityLook::FRAME;
        // a frame that is not on, and was not on before this write, moves nothing
        $touchesWorn = (int) $pack->is_used === 1 || (int) $pack->getOriginal('is_used') === 1;
        if (! $isFrame || ! $touchesWorn) {
            return;
        }
        if (! $pack->wasRecentlyCreated && ! $pack->wasChanged(self::DECIDES)) {
            return;
        }

        IdentityLook::changed((int) $pack->user_id);
        if ($pack->wasChanged('user_id')) {
            IdentityLook::changed((int) $pack->getOriginal('user_id'));
        }
    }

    public function deleted(Pack $pack): void
    {
        if ((int) $pack->type === IdentityLook::FRAME && (int) $pack->is_used === 1) {
            IdentityLook::changed((int) $pack->user_id);
        }
    }

    public function restored(Pack $pack): void
    {
        if ((int) $pack->type === IdentityLook::FRAME && (int) $pack->is_used === 1) {
            IdentityLook::changed((int) $pack->user_id);
        }
    }
}
