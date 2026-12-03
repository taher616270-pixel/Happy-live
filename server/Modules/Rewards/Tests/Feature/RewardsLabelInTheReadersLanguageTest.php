<?php

namespace Modules\Rewards\Tests\Feature;

use App\Services\Rewards\RewardGrant;
use App\Support\Rewards\RewardPickers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Rewards\RewardKinds;
use App\Rewards\Rewards;
use Modules\Rewards\Tests\Support\GizmoKind;
use Modules\Rewards\Tests\Support\LocalizedGizmoKind;
use Tests\TestCase;

/**
 * Rewards::label() takes the language of the page. A kind that can name its items in it (LocalizedRewardKind) is asked for that language; a kind that
 * cannot is asked as before, so no kind of another feature has to change the day this arrives. No language is the owner's own answer.
 */
class RewardsLabelInTheReadersLanguageTest extends TestCase
{
    use DatabaseTransactions;

    private function serve(object ...$kinds): void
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

    public function test_a_kind_that_speaks_the_language_is_asked_for_it(): void
    {
        $kind = new LocalizedGizmoKind();
        $this->serve($kind);

        $this->assertSame(['name' => 'Seven', 'image' => 'seven.png'], app(Rewards::class)->label('speaker', 7, 'en'));
        $this->assertSame(['en'], $kind->asked);
    }

    public function test_without_a_language_or_in_arabic_the_name_is_the_owners_own(): void
    {
        $kind = new LocalizedGizmoKind();
        $this->serve($kind);

        $this->assertSame('سبعة', app(Rewards::class)->label('speaker', 7)['name']);
        $this->assertSame('سبعة', app(Rewards::class)->label('speaker', 7, 'ar')['name']);
        $this->assertSame(['ar'], $kind->asked, 'no language never reaches labelsIn(), a language does');
    }

    public function test_a_kind_that_does_not_speak_languages_is_asked_as_before(): void
    {
        $this->serve(new GizmoKind('gizmo'));

        $this->assertSame(['name' => 'Seven', 'image' => null], app(Rewards::class)->label('gizmo', 7, 'en'));
        $this->assertNull(app(Rewards::class)->label('gizmo', 8, 'en'));
    }
}
