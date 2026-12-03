<?php

namespace Modules\Events\Tests\Feature;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Events\Entities\Reward;
use Modules\Events\Support\EventPrizes;
use Tests\TestCase;

/**
 * The admin form posts the field of every prize kind (the cascade groups are hidden with CSS, not disabled), so the kinds the admin did not
 * pick arrive as ''. An empty submission must not blank the target a row already has, and a real pick must be written. The posted field is the
 * one EventPrizes names for the kind (HoldsPrizeTarget: `$value !== null && $value !== ''`).
 */
class RewardTargetKeepsItsTargetTest extends TestCase
{
    use DatabaseTransactions;

    private function field(): string
    {
        return EventPrizes::field(Reward::SURFACE, 'achievement');
    }

    public function test_an_empty_submission_never_overwrites_a_target_and_a_real_pick_is_written(): void
    {
        $row = Reward::create(['weekly_star_id' => null, 'type' => 'achievement', 'level' => 1, 'target' => '7']);
        $this->assertSame('7', (string) $row->getRawOriginal('target'));

        request()->merge([$this->field() => '']);
        $row->update(['level' => 2]);
        $this->assertSame('7', (string) $row->fresh()->getRawOriginal('target'), 'an empty submission blanked a target that was already set');

        request()->merge([$this->field() => '9']);
        $row->update(['level' => 3]);
        $this->assertSame('9', (string) $row->fresh()->getRawOriginal('target'), 'a real pick was not written');
    }

    public function test_a_row_cannot_be_created_with_an_empty_target(): void
    {
        request()->merge([$this->field() => '']);

        // rewards.target is NOT NULL with no default: the insert fails loudly instead of producing a target='' row
        $this->expectException(QueryException::class);
        $this->expectExceptionMessageMatches('/target/i');

        Reward::create(['weekly_star_id' => null, 'type' => 'achievement', 'level' => 1]);
    }
}
