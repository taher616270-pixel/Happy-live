<?php

declare(strict_types=1);

namespace Modules\Mall\Support\NullPorts;

use Modules\Mall\Contracts\BagItems;

/** Without the bag there is nothing to eager-load. */
final class NullBagItems implements BagItems
{
    public function eager(string $path, string $shape): array
    {
        return [];
    }
}
