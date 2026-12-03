<?php

namespace Modules\Mall\Tests\Feature\Wear;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use Modules\Mall\Services\Wear\WearService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * #630: the writers of packs.is_used that were still outside WearService, the three with the most effect on a user.
 *
 *  - (the special ID use route tests moved to the SpecialId feature)
 *  - WareDedicateAction (a grant from the panel): the new pack's starting is_used is decided in WearService::grantAttributes
 */
class RemainingWritersThroughWearServiceTest extends RegressionTestCase
{
    use \Modules\Mall\Tests\Support\RequiresFeatures;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        Http::fake();
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    // ───────────── WareDedicateAction ─────────────

    /** @return array<string, array{0:int}> */
    public static function privilegeTypes(): array
    {
        return array_combine(array_map(fn ($t) => "type {$t}", WearService::SWITCHED_ON_AT_GRANT), array_map(fn ($t) => [$t], WearService::SWITCHED_ON_AT_GRANT));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('privilegeTypes')]
    public function test_a_privilege_granted_from_the_panel_starts_on_with_a_running_clock(int $type): void
    {
        $a = WearService::grantAttributes($type, 10);

        $this->assertSame(1, $a['is_used']);
        $this->assertSame(1, $a['using']);
        $this->assertEqualsWithDelta(time() + 10 * 86400, $a['expire'], 5);
    }

    /** @return array<string, array{0:int}> */
    public static function dressTypes(): array
    {
        return ['frame 4' => [4], 'bubble 5' => [5], 'entrance 6' => [6], 'profile frame 28' => [28], 'special id 25' => [25]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('dressTypes')]
    public function test_a_worn_item_granted_from_the_panel_starts_off_and_unopened(int $type): void
    {
        $this->assertSame(['is_used' => 0, 'using' => 0], WearService::grantAttributes($type, 10));
    }
}
