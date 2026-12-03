<?php

declare(strict_types=1);

namespace App\Rewards;

use App\Support\FeatureSwitch;
use Closure;

/**
 * Where an item is used as a reward. Every feature that pays rewards registers ONE reporter from its provider
 * (`$this->callAfterResolving(RewardUsage::class, fn (RewardUsage $u) => $u->register('owner_slug', fn (string $kind, array $targets): array => [...]))`):
 * given a kind key and item ids, it answers the reward rows of that feature that use them, as
 * `[['target' => int|string, 'reward' => 'the reward as the admin knows it', 'url' => ?string], ...]`.
 * The owner of the item (the store, before a ware is deleted) asks Rewards, and Rewards asks everyone; none of them names another.
 */
final class RewardUsage
{
    /** @var array<string,Closure> */
    private array $reporters = [];

    public function register(string $owner, Closure $report): void
    {
        $this->reporters[$owner] = $report;
    }

    /**
     * Every reward that names these items, whether the feature that pays it is on or off. The owner of an item asks THIS before it deletes one: a reward of a
     * switched-off feature pays nothing now but pays again when the feature opens, so the item it names is not deleted (owner, 2026-11-04).
     *
     * @param  list<int|string>  $targets
     * @return list<array{target:int|string,reward:string,url:?string,feature:string}>
     */
    public function usedBy(string $kind, array $targets): array
    {
        return $this->collect($kind, $targets, true);
    }

    /**
     * Only the rewards of features that are on: what a screen lists as "paid now". A switched-off feature keeps its provider booted and its reporter registered,
     * but its rewards pay nothing. Never the answer for a delete (usedBy()).
     *
     * @param  list<int|string>  $targets
     * @return list<array{target:int|string,reward:string,url:?string,feature:string}>
     */
    public function usedByOpenOwners(string $kind, array $targets): array
    {
        return $this->collect($kind, $targets, false);
    }

    /** @return list<array{target:int|string,reward:string,url:?string,feature:string}> */
    private function collect(string $kind, array $targets, bool $includeClosed): array
    {
        $targets = array_values(array_unique($targets));
        if ($targets === []) {
            return [];
        }
        $rows = [];
        foreach ($this->reporters as $owner => $report) {
            if (! $includeClosed && ! FeatureSwitch::ownerOn((string) $owner)) {
                continue;
            }
            foreach ($report($kind, $targets) as $row) {
                $rows[] = ['target' => $row['target'], 'reward' => (string) $row['reward'], 'url' => $row['url'] ?? null, 'feature' => $owner];
            }
        }

        return $rows;
    }
}
