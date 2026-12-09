<?php

namespace Modules\AgencyApp\Tests\Concerns;

use Illuminate\Support\Arr;
use Modules\AgencyApp\Tests\Feature\ApiContract\EarningNamesAliasContractTest;

/**
 * The two assertions of the phase-4 name contract, over the pair tables that live in EarningNamesAliasContractTest (ALIASED / RENAMED).
 * ALIASED: old and new key both present, same value. RENAMED: new key present, old key gone.
 */
trait AssertsEarningNamePairs
{
    protected function assertAliased(string $label, array $payload): void
    {
        [$old, $new] = EarningNamesAliasContractTest::ALIASED[$label];

        $this->assertTrue(Arr::has($payload, $old), "{$label}: the OLD key `{$old}` must stay on the wire (installed apps read it). Keys: " . implode(',', array_keys($payload)));
        $this->assertTrue(Arr::has($payload, $new), "{$label}: the NEW key `{$new}` must be next to it. Keys: " . implode(',', array_keys($payload)));
        $this->assertSame(
            json_encode(Arr::get($payload, $old)),
            json_encode(Arr::get($payload, $new)),
            "{$label}: `{$old}` and `{$new}` carry the same value, always"
        );
    }

    protected function assertRenamed(string $label, array $payload): void
    {
        [$old, $new] = EarningNamesAliasContractTest::RENAMED[$label];

        $this->assertTrue(Arr::has($payload, $new), "{$label}: the new key `{$new}` is present. Keys: " . implode(',', array_keys($payload)));
        $this->assertFalse(Arr::has($payload, $old), "{$label}: nothing reads `{$old}` outside the backend, so it is gone, not kept as clutter");
    }
}
