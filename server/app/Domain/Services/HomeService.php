<?php

namespace App\Domain\Services;

class HomeService
{
    /**
     * The keys the installed features add to GET images ('images' of UserPayload; the context carries the type the app asked): a base
     * without them has none.
     *
     * @return array<string,mixed>
     */
    public function imageIndex($type = ''): array
    {
        return \App\Support\UserPayload::extras(null, 'images', null, ['type' => $type]);
    }
}
