<?php

declare(strict_types=1);

namespace Modules\Events\Support;


/**
 * The lists the event prize forms (weekly star, PK, charge tiers, weekly CP) offer as the target of a prize, one place for all of them.
 */
final class PrizeChoices
{
    /**
     * The VIP tiers a prize can give, id => name, smallest id first. Empty without the VIP feature.
     *
     * @return array<int, string>
     */
    public static function vips(): array
    {
        $options = [];
        foreach (\App\Support\Rewards\PrizeKinds::of('vip')->all() as $tier) {
            $options[$tier['id']] = $tier['name'];
        }
        ksort($options);

        return $options;
    }
}
