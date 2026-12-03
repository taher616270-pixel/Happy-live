<?php

namespace Modules\DailyPrize\Services;

use App\Rewards\RewardContext;
use App\Rewards\RewardItem;
use App\Rewards\Rewards;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\SkipReason;
use Modules\DailyPrize\Contracts\GrantsPrize;
use Modules\DailyPrize\Support\PrizeTypes;

class PrizeGranter implements GrantsPrize
{
    /** what the rows the prize writes say it came from (a VIP row says one thing, the others another: the values the app has always stored) */
    private const SOURCE = ['vip' => 'daily-gift'];

    private const DEFAULT_SOURCE = 'daily-gifts';

    public function grant(mixed $type, $user, mixed $target, mixed $expire): void
    {
        $type = (string) $type;
        if ($type === '') {
            return;
        }

        // coins are a whole amount as they always were (a text or a fraction is cut to its integer part; under 1 pays nothing); the other kinds keep their item and days
        $item = $type === 'coins'
            ? new RewardItem($type, (int) $target)
            : new RewardItem($type, is_scalar($target) ? (string) $target : '', is_numeric($expire) ? (int) $expire : null);

        $result = app(Rewards::class)->give(
            PrizeTypes::SURFACE,
            (int) $user->id,
            [$item],
            new RewardContext(origin: self::SOURCE[$type] ?? self::DEFAULT_SOURCE, notify: RewardContext::NOTIFY_NONE),
        );
        $this->refuseWhenNobodyPays($type, $result->outcomes()[0]);
    }

    /**
     * A prize whose feature is not on this server is nobody's to pay: refuse, so the claim fails and rolls back and the gift stays
     * claimable, instead of recording "received" for a prize nobody gave. A prize that points at a thing that no longer exists is
     * skipped as it always was.
     */
    private function refuseWhenNobodyPays(string $type, GrantOutcome $outcome): void
    {
        if ($outcome->reason() === SkipReason::FeatureClosed) {
            throw new PrizeKindClosed("The {$type} prize needs the feature that owns it to pay it.");
        }
    }
}
