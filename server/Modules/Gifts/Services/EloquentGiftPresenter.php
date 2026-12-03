<?php

namespace Modules\Gifts\Services;

use Modules\Gifts\Support\Gifts\GiftPresenter;
use Modules\Gifts\Http\Resources\GiftCategoryResource;
use Modules\Gifts\Http\Resources\ReceiverGiftLogForKickedResource;
use Modules\Gifts\Http\Resources\ReceiverGiftLogResource;
use Modules\Gifts\Http\Resources\SenderGiftLogResource;

/** the gifts' answer to Modules\Gifts\Support\Gifts\GiftPresenter: the same API resources the feature always used, resolved to arrays */
class EloquentGiftPresenter implements GiftPresenter
{
    public function senders(iterable $logs): iterable
    {
        return SenderGiftLogResource::collection($logs);
    }

    public function receivers(iterable $logs): iterable
    {
        return ReceiverGiftLogResource::collection($logs);
    }

    public function receiversKicked(iterable $logs): iterable
    {
        return ReceiverGiftLogForKickedResource::collection($logs);
    }

    public function categories(iterable $categories): iterable
    {
        return GiftCategoryResource::collection($categories);
    }
}
