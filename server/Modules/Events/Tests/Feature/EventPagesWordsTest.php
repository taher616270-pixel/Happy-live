<?php

namespace Modules\Events\Tests\Feature;

use App\Services\Rewards\GrantOrigin;
use App\Services\Rewards\GrantOutcome;
use App\Services\Rewards\RewardSpec;
use App\Services\Rewards\SkipReason;
use Modules\Events\Entities\Reward;
use Modules\Events\Support\EventPrizes;
use Modules\Rewards\Contracts\LocalizedRewardKind;
use App\Rewards\RewardKinds;
use App\Rewards\Rewards;
use Tests\TestCase;

/**
 * What the three event pages SAY and how they read, rendered from the views with made-up rows (no database): the countdown runs days first
 * from the reading side, the claim button is "استلام" (never the mistranslation "حصول"), a prize is named in the page's language with its unit
 * from the lang files, the CP reward page has a ribbon of the theme when the picture is missing, and the Arabic of one page is one register.
 */
class EventPagesWordsTest extends TestCase
{
    /** the pages and their words are read from the files, whether or not the add-ons are switched on in this checkout (the weekly ones need Gifts) */
    protected function setUp(): void
    {
        parent::setUp();
        foreach (["charge_king" => "EventChargeKing", "weekly_star" => "EventWeeklyStar", "event_weekly_cp" => "EventWeeklyCp"] as $namespace => $folder) {
            view()->addNamespace($namespace, base_path("Modules/{$folder}/Resources/views"));
        }
        view()->addNamespace("events", base_path("Modules/Events/Resources/views"));
        foreach (["Events", "EventChargeKing", "EventWeeklyStar", "EventWeeklyCp"] as $folder) {
            $this->app["translator"]->addJsonPath(base_path("Modules/{$folder}/Resources/lang"));
        }
        $this->app["translator"]->setLoaded([]);
    }

    private function chargeKing(string $lang): string
    {
        $tiers = collect([
            ['id' => 1, 'value' => 100000, 'state' => 'claimed'],
            ['id' => 2, 'value' => 500000, 'state' => 'claimable'],
            ['id' => 3, 'value' => 1000000, 'state' => 'locked'],
        ])->map(fn ($t) => $t + ['rewards' => collect([['type' => 'ware', 'image' => '', 'media' => '', 'label' => 'x', 'title' => 'x', 'days' => null, 'days_text' => null, 'days_badge' => null]])]);

        return view('charge_king::webview.chargeKingEvent', [
            'lang' => $lang, 'me' => (new \App\Models\User)->forceFill(['id' => 9, 'name' => 'QA']), 'total' => 600000,
            'tiers' => $tiers, 'token' => 'x', 'endsAtMs' => (time() + 86400 * 9) * 1000,
        ])->render();
    }

    /** the prizes of the three places as the controller hands them: the product's picture, name and days */
    private function cpPrizes(): array
    {
        return [
            1 => collect([['image' => 'https://img.test/frame.webp', 'name' => 'Gold frame', 'days' => 7, 'days_text' => '7 days', 'label' => 'Gold frame 7 days'], ['image' => '', 'name' => '100,000 Coins', 'days' => null, 'days_text' => null, 'label' => '100,000 Coins']]),
            2 => collect(),
            3 => collect(),
        ];
    }

    /** the weekly CP event page, with the prizes of the places in its rewards sheet */
    private function cpEvent(string $lang, array $profiles): string
    {
        return view('event_weekly_cp::webview.weeklyCpEvent', [
            'lang' => $lang, 'weeklyCp' => null, 'tabs' => ['daily' => collect(), 'weekly' => collect(), 'monthly' => collect()], 'profiles' => $profiles, 'my' => null,
            'prevRewards' => $this->cpPrizes(),
        ])->render();
    }

    private function cpRewards(string $lang): string
    {
        return $this->cpEvent($lang, []);
    }

    public function test_the_countdown_is_not_forced_left_to_right_so_the_days_come_first_for_an_arabic_reader(): void
    {
        $html = $this->chargeKing('ar');

        $this->assertStringContainsString('dir="rtl"', $html);
        $this->assertLessThan(strpos($html, 'id="cd-s"'), strpos($html, 'id="cd-d"'), 'days come before seconds in the markup');
        $this->assertDoesNotMatchRegularExpression('/\.cd-cells\s*\{[^}]*direction\s*:\s*ltr/', $html, 'a forced ltr row puts the days last for an RTL reader');
    }

    public function test_the_claim_button_says_istilam_in_arabic_and_never_hosul(): void
    {
        $this->assertSame('استلام', __('charge_king_ui_claim', [], 'ar'));

        $html = $this->chargeKing('ar');
        $this->assertStringNotContainsString('حصول', $html);
        // only the claimable level carries the button; a claimed one and a locked one have none
        $this->assertSame(1, substr_count($html, '>استلام</button>'));
        $this->assertMatchesRegularExpression('/<button type="button" class="claim" onclick="claim\(2, this\)">استلام<\/button>/', $html);
    }

    public function test_the_arabic_charge_king_page_is_one_register_not_a_mix_with_egyptian(): void
    {
        $keys = array_filter(array_keys(json_decode(file_get_contents(base_path('Modules/EventChargeKing/Resources/lang/ar.json')), true)), fn ($k) => str_starts_with($k, 'charge_king_page_'));
        $this->assertNotEmpty($keys);
        foreach ($keys as $key) {
            $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])(مين|ده|دي|لسه|هيأخد|هياخد|بزرار|تقدر|لتشوف|الشهر ده)(?![\p{L}])/u', __($key, [], 'ar'), "{$key} is colloquial");
        }
    }

    public function test_the_cp_reward_page_lists_the_real_products_with_their_name_and_days_not_four_fixed_tiles(): void
    {
        $html = $this->cpRewards('en');

        $this->assertStringContainsString('<div class="nm">Gold frame</div>', $html);
        $this->assertStringContainsString('<div class="dd">7 days</div>', $html, 'the days of the product');
        $this->assertStringContainsString('src="https://img.test/frame.webp"', $html, 'the product picture');
        $this->assertStringContainsString('100,000 Coins', $html);
        $this->assertStringNotContainsString('cp_rewards', $html, 'no picture of the old fixed tiles');
        $this->assertStringNotContainsString('class="tile"', $html);
        $this->assertSame(2, substr_count($html, 'Not set yet'), 'the two places with no prize say so');
    }

    public function test_the_arabic_texts_of_the_events_call_the_coins_koynz_never_umla(): void
    {
        $texts = json_decode((string) file_get_contents(base_path('Modules/Events/Resources/lang/ar.json')), true, 512, JSON_THROW_ON_ERROR);
        $this->assertSame('الكوينز من أسبوع الـCP', $texts['wallet_reason_weekly_cp']);
        foreach ($texts as $key => $text) {
            $this->assertDoesNotMatchRegularExpression('/عملة|عملات|العملات/u', (string) $text, "ar.json «{$key}» says the coins in another word than «كوينز»");
        }
    }

    private function wares(string $arabic, ?string $english, bool $days = false): void
    {
        $kinds = new RewardKinds();
        $kinds->register(new class($arabic, $english, $days) implements LocalizedRewardKind {
            public function __construct(private string $name, private ?string $english, private bool $days)
            {
            }

            public function key(): string
            {
                return 'ware';
            }

            public function label(): string
            {
                return 'ware';
            }

            public function available(): bool
            {
                return true;
            }

            public function offeredAt(string $surface): bool
            {
                return true;
            }

            public function isAmount(): bool
            {
                return false;
            }

            public function selectable(): ?array
            {
                return $this->days ? ['selectable' => 'x', 'field' => 'target1'] : null;
            }

            public function check(RewardSpec $spec): ?SkipReason
            {
                return null;
            }

            public function grant(int $userId, RewardSpec $spec, GrantOrigin $origin): GrantOutcome
            {
                return GrantOutcome::granted();
            }

            public function labels(array $targets): array
            {
                return [$targets[0] => ['name' => $this->name, 'image' => null]];
            }

            public function labelsIn(array $targets, ?string $lang): array
            {
                $name = $lang !== null && strtolower($lang) !== 'ar' && (string) $this->english !== '' ? $this->english : $this->name;

                return [$targets[0] => ['name' => $name, 'image' => null]];
            }
        });
        $this->app->instance(Rewards::class, new Rewards($kinds));
    }

    private function ware(): Reward
    {
        return new Reward(['type' => 'ware', 'target' => 7, 'expire' => 30, 'level' => 1]);
    }

    public function test_a_product_prize_is_named_in_the_language_of_the_page(): void
    {
        $this->wares('إطار ذهبي', 'Gold frame');

        $this->assertSame('إطار ذهبي', EventPrizes::label($this->ware(), 'ar')['name']);
        $this->assertSame('Gold frame', EventPrizes::label($this->ware(), 'en')['name']);
        $this->assertSame('إطار ذهبي', EventPrizes::label($this->ware())['name'], 'no language asked: the owner\'s own name');
    }

    public function test_a_product_with_no_english_name_keeps_its_own_name_and_other_kinds_are_not_looked_up_as_products(): void
    {
        $this->wares('إطار ذهبي', null);
        $this->assertSame('إطار ذهبي', EventPrizes::label($this->ware(), 'en')['name']);

        $this->wares('شارة', 'Badge');
        $badge = new Reward(['type' => 'badge', 'target' => 7, 'expire' => null, 'level' => 1]);
        // 'badge' is served by nobody in this test: no label, and the product catalogue is never asked about badge 7
        $this->assertNull(EventPrizes::label($badge, 'en'));
    }
    public function test_a_picture_that_does_not_load_gives_way_to_the_first_letter_and_the_product_picture_hides(): void
    {
        $cabin = view('event_weekly_cp::webview._cabin', ['place' => 1, 'cx' => 600, 'cy' => 1400, 'labelW' => 114, 'points' => '9M', 'people' => [['id' => 1, 'name' => 'منى', 'avatar' => 'a.png'], ['id' => 2, 'name' => 'عمر', 'avatar' => '']]])->render();
        $this->assertStringContainsString('data-i="م" onerror="this.replaceWith(document.createTextNode(this.dataset.i))"', $cabin, 'the avatar becomes the letter');
        $this->assertSame(1, substr_count($cabin, 'this.replaceWith('), 'only the one user who has a picture gets the swap');

        $html = $this->cpEvent('ar', []);
        $this->assertMatchesRegularExpression('/<img src="https:\/\/img\.test\/frame\.webp"[^>]*onerror="this\.style\.display=\'none\'"/', $html, 'the product keeps its frame when the picture fails');
    }

    public function test_a_prize_with_days_is_listed_as_days_then_the_name_in_the_readers_language(): void
    {
        $this->wares('إطار ذهبي', 'Gold frame', true);

        $this->assertSame('30 يوم / إطار ذهبي', EventPrizes::listedName('charge_king', $this->ware(), 'ar'));
        $this->assertSame('30 days / Gold frame', EventPrizes::listedName('charge_king', $this->ware(), 'en'));
    }

    public function test_a_prize_with_no_days_of_its_own_is_listed_by_its_name_alone(): void
    {
        $this->wares('إطار ذهبي', 'Gold frame');

        $this->assertSame('إطار ذهبي', EventPrizes::listedName('charge_king', $this->ware(), 'ar'));
    }
    public function test_the_arabic_of_every_event_page_is_plain_arabic_and_the_rank_tag_is_a_key(): void
    {
        foreach (['EventChargeKing', 'EventWeeklyStar', 'EventWeeklyCp'] as $module) {
            $ar = json_decode(file_get_contents(base_path("Modules/{$module}/Resources/lang/ar.json")), true);
            foreach ($ar as $key => $text) {
                if (preg_match('/_page_|_rewards_/', $key)) {
                    $this->assertDoesNotMatchRegularExpression('/(?<![\p{L}])(مين|ده|دي|دلوقتي|لسه|إنتوا|إنت|بتزيد|علمت|هيأخد|هياخد|بيتم|كده|عشان)(?![\p{L}])/u', $text, "{$module} {$key}");
                }
            }
        }
        $this->assertSame('المركز :n', __('weekly_star_page_top', [], 'ar'));
        $this->assertSame('المركز :n', __('weekly_cp_rewards_top', [], 'ar'));
    }
}
