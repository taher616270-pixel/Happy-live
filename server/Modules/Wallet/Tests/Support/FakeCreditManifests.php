<?php

namespace Modules\Wallet\Tests\Support;

use App\Support\FeatureSwitch;

/** the feature.json `wallet_credit_types` of a few features, as the tests need them (the real manifests are the features' own) */
trait FakeCreditManifests
{
    /** @param array<string,list<string>> $extra slug => credit types; $charge slug => charge types */
    protected function fakeCreditManifests(array $extra = [], array $charge = []): void
    {
        $lists = array_merge([
            'events' => ['weekly_cp'], 'cp' => ['cp', 'cps'], 'daily_prize' => ['daily_gift'],
            'some_other_feature' => [], 'levels' => [], 'ranking_rewards' => [],
        ], $extra);
        foreach (array_keys($charge) as $slug) {
            $lists[$slug] ??= [];
        }
        // the fake features are first-party (signed) for the owner rule
        $catalogue = new \App\Features\FirstPartyCatalogue(array_map(fn (): array => ['module' => null, 'sha256' => null], $lists));
        $prop = new \ReflectionProperty(\App\Features\FirstPartyCatalogue::class, 'default');
        $prop->setValue(null, $catalogue);
        $objects = fn (array $types): array => array_map(fn (string $t): array => ['type' => $t], $types);
        $manifests = [];
        foreach ($lists as $slug => $types) {
            $manifests[$slug] = ['slots' => ['wallet_credit_types' => $objects($types), 'wallet_charge_types' => $objects($charge[$slug] ?? [])]];
        }
        FeatureSwitch::useManifests(fn (): array => $manifests);
    }

    protected function forgetFakeCreditManifests(): void
    {
        FeatureSwitch::useManifests(null);
        \App\Features\FirstPartyCatalogue::forget();
    }
}
