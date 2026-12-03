<?php

declare(strict_types=1);

namespace App\Rewards;

use App\Services\Rewards\GrantOutcome;

/** What {@see Rewards::give()} did: one outcome per item, in the order the items came. */
final class RewardResult
{
    /**
     * @param  list<GrantOutcome>  $outcomes
     * @param  list<RewardItem>  $items
     */
    public function __construct(private readonly array $outcomes, private readonly array $items)
    {
    }

    /** @return list<GrantOutcome> */
    public function outcomes(): array
    {
        return $this->outcomes;
    }

    /** @return list<RewardItem> the items that were given by this call (not the ones a repeated call found already given) */
    public function granted(): array
    {
        return array_values(array_filter($this->items, fn (RewardItem $i, int $n) => $this->outcomes[$n]->isGranted(), ARRAY_FILTER_USE_BOTH));
    }

    /** true when at least one item was not given and was not just a repeat of a payment already made */
    public function anySkipped(): bool
    {
        foreach ($this->outcomes as $o) {
            if (! $o->isGranted() && $o->reason() !== \App\Services\Rewards\SkipReason::Duplicate) {
                return true;
            }
        }

        return false;
    }
}
