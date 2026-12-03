<?php

namespace Modules\Rewards\Tests\Feature;

use App\Models\User;
use App\Services\Rewards\RewardGrant;
use App\Services\Rewards\RewardSource;
use App\Services\Rewards\SkipReason;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Rewards\RewardKinds;
use App\Rewards\Rewards;
use Modules\Rewards\Tests\Support\GizmoKind;
use Tests\TestCase;

/**
 * Whether a prize of a kind lasts some days the admin gives is the KIND's word: `days` in its picker (RewardKind::selectable). Absent is
 * true. `false` is "my item carries its own duration": `pickers()` says so to the forms that ask, and the kind is asked and handed no day
 * count, whatever the paying feature's stored row still holds. No feature is named here: the kinds are fakes.
 */
class RewardsDaysOfAKindTest extends TestCase
{
    use DatabaseTransactions;

    /** a server that serves only the given kinds */
    private function serve(GizmoKind ...$kinds): void
    {
        $fresh = new RewardKinds();
        $this->app->instance(RewardKinds::class, $fresh);
        $this->app->instance(RewardPickers::class, new RewardPickers());
        $this->app->instance(RewardGrant::class, new RewardGrant());
        $this->app->forgetInstance(Rewards::class);
        foreach ($kinds as $kind) {
            $fresh->register($kind);
        }
    }

    public function test_a_kind_that_says_nothing_about_days_has_days(): void
    {
        $this->serve(new GizmoKind('gizmo'));

        $picker = app(Rewards::class)->pickers('ranking')['gizmo'];

        $this->assertTrue($picker['days'], 'the key is always there, as a bool');
        $this->assertSame('X\\Picker', $picker['selectable']);
        $this->assertSame('target9', $picker['field']);
        $this->assertSame('Label gizmo', $picker['label']);
    }

    public function test_a_kind_that_says_false_has_no_days_and_keeps_the_rest_of_its_picker(): void
    {
        $this->serve(new GizmoKind('deed', days: false));

        $picker = app(Rewards::class)->pickers('ranking')['deed'];

        $this->assertFalse($picker['days']);
        $this->assertSame('X\\Picker', $picker['selectable']);
        $this->assertSame('target9', $picker['field']);
        $this->assertSame('Label deed', $picker['label']);
        $this->assertArrayHasKey('deed', app(Rewards::class)->options('ranking'), 'a kind with no days is offered all the same');
    }

    /** @dataProvider notFalse */
    public function test_only_false_itself_turns_the_days_off(mixed $said): void
    {
        $this->serve(new GizmoKind('odd', days: $said));

        $this->assertTrue(app(Rewards::class)->pickers('ranking')['odd']['days'], 'a kind that said ' . var_export($said, true));
    }

    public static function notFalse(): array
    {
        return ['true' => [true], 'null' => [null], 'zero' => [0], 'zero as text' => ['0'], 'empty text' => [''], 'the word' => ['false'], 'empty list' => [[]]];
    }

    public function test_a_kind_with_no_days_is_asked_and_handed_none_whatever_the_payers_row_holds(): void
    {
        $deed = new GizmoKind('deed', days: false);
        $this->serve($deed);
        $rewards = app(Rewards::class);
        $user = User::factory()->create(['notification_id' => null]);
        $held = [null, 0, 1, 30, 28974, -1, -5];

        foreach ($held as $days) {
            $this->assertTrue($rewards->payable('ranking', 'deed', 7, $days), 'payable with ' . var_export($days, true) . ' (a negative count is days a kind with no days never sees)');
            $this->assertTrue($rewards->grant('ranking', $user, 'deed', 7, $days, RewardSource::stored('unit'))->isGranted(), 'granted with ' . var_export($days, true));
        }

        $this->assertSame(array_fill(0, count($held), null), array_column($deed->granted, 2), 'every payment reached the kind with the product default: it gives its item\'s own duration');
    }

    public function test_a_kind_that_has_days_is_still_handed_them_and_a_negative_count_is_still_nothing(): void
    {
        $plain = new GizmoKind('gizmo');
        $worn = new GizmoKind('worn', days: true);
        $this->serve($plain, $worn);
        $rewards = app(Rewards::class);
        $user = User::factory()->create(['notification_id' => null]);

        foreach (['gizmo' => $plain, 'worn' => $worn] as $key => $kind) {
            $this->assertTrue($rewards->grant('ranking', $user, $key, 7, 30, RewardSource::stored('unit'))->isGranted(), $key);
            $this->assertSame([30], array_column($kind->granted, 2), "{$key}: the days the payer gave reach the kind");
            $this->assertFalse($rewards->payable('ranking', $key, 7, -5), "{$key}: a negative count is not a day count");
            $this->assertSame(SkipReason::NoDuration, $rewards->grant('ranking', $user, $key, 7, -5, RewardSource::stored('unit'))->reason(), $key);
            $this->assertCount(1, $kind->granted, "{$key}: the refused payment reached no kind");
        }
    }
}
