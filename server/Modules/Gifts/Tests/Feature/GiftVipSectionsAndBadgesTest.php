<?php

namespace Modules\Gifts\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Gifts\Entities\Gift;
use Modules\Gifts\Entities\GiftCategory;
use Modules\Gifts\Services\GiftPayment;
use Modules\Gifts\Support\Gifts\GiftBadges;
use Tests\TestCase;

/**
 * Owner 2026-11-16: no VIP or CP section in the gifts box; a gift asks for a vip level on itself in any section; an event puts a badge
 * with its name on a gift in any section; a refused vip send says (translated) which level it needs.
 */
class GiftVipSectionsAndBadgesTest extends TestCase
{
    use DatabaseTransactions;

    private const MIGRATION = __DIR__ . '/../../Database/Migrations/2026_11_16_100000_move_the_vip_and_cp_gift_categories_into_a_plain_one.php';

    private array $callsBefore = [];

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        // the sections of the seeded database are out of the way: the test names the order itself (rolled back with the test)
        DB::table('gift_categories')->update(['type' => 'lucky_gift']);
        $this->callsBefore = $this->calls();
    }

    protected function tearDown(): void
    {
        // FeatureCalls has no unregister: the badge sources a test registered must not reach the next test of the process
        $property = new \ReflectionProperty(FeatureCalls::class, 'calls');
        $property->setValue(null, $this->callsBefore);
        parent::tearDown();
    }

    private function calls(): array
    {
        return (new \ReflectionProperty(FeatureCalls::class, 'calls'))->getValue();
    }

    private function category(string $type, int $sort = 1): GiftCategory
    {
        return GiftCategory::create(['type' => $type, 'title' => ['en' => 'QA-' . $type . '-' . uniqid()], 'sort' => $sort]);
    }

    private function gift(array $o = []): Gift
    {
        $id = DB::table('gifts')->insertGetId($o + ['name' => 'QA-VB-' . uniqid(), 'price' => 10, 'type' => 1, 'enable' => 1, 'vip_level' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return Gift::findOrFail($id);
    }

    private function migrate(): void
    {
        (require self::MIGRATION)->up();
    }

    // the sections

    public function test_the_gifts_of_the_vip_and_cp_sections_move_into_the_first_plain_one_with_their_level_kept_and_the_two_sections_go(): void
    {
        $plain = $this->category('normal', 5);
        $later = $this->category('normal', 9);
        $vip = $this->category('vip', 1);
        $cp = $this->category('cp', 2);
        $a = $this->gift(['gift_category_id' => $vip->id, 'type' => 9, 'vip_level' => 3]);
        $b = $this->gift(['gift_category_id' => $cp->id, 'type' => 10]);
        $stays = $this->gift(['gift_category_id' => $later->id, 'type' => 2]);

        $this->migrate();

        $this->assertSame($plain->id, (int) DB::table('gifts')->where('id', $a->id)->value('gift_category_id'));
        $this->assertSame($plain->id, (int) DB::table('gifts')->where('id', $b->id)->value('gift_category_id'));
        $this->assertSame(1, (int) DB::table('gifts')->where('id', $a->id)->value('type'));
        $this->assertSame(1, (int) DB::table('gifts')->where('id', $b->id)->value('type'));
        $this->assertSame(3, (int) DB::table('gifts')->where('id', $a->id)->value('vip_level'), 'the level a gift asks for stays');
        $this->assertSame($later->id, (int) DB::table('gifts')->where('id', $stays->id)->value('gift_category_id'));
        $this->assertSame(2, (int) DB::table('gifts')->where('id', $stays->id)->value('type'));
        $this->assertSame(0, DB::table('gift_categories')->whereIn('type', ['vip', 'cp'])->count());
        $this->assertSame(2, DB::table('f_gifts__vip_cp_categories_backup_20261116')->count());
        $this->assertSame(2, DB::table('f_gifts__vip_cp_gifts_backup_20261116')->count());
    }

    public function test_a_database_with_no_plain_section_keeps_the_first_of_the_two_as_a_plain_one(): void
    {
        $vip = $this->category('vip', 1);
        $cp = $this->category('cp', 2);
        $a = $this->gift(['gift_category_id' => $vip->id, 'type' => 9]);
        $b = $this->gift(['gift_category_id' => $cp->id, 'type' => 10]);

        $this->migrate();

        $this->assertSame('normal', DB::table('gift_categories')->where('id', $vip->id)->value('type'));
        $this->assertFalse(DB::table('gift_categories')->where('id', $cp->id)->exists());
        $this->assertSame($vip->id, (int) DB::table('gifts')->where('id', $b->id)->value('gift_category_id'));
        $this->assertSame(1, (int) DB::table('gifts')->where('id', $a->id)->value('type'));
    }

    public function test_the_migration_runs_twice_without_harm_and_down_puts_both_sections_and_the_gifts_back(): void
    {
        $plain = $this->category('normal', 5);
        $vip = $this->category('vip', 1);
        $a = $this->gift(['gift_category_id' => $vip->id, 'type' => 9, 'vip_level' => 4]);

        $this->migrate();
        $this->migrate();
        (require self::MIGRATION)->down();

        $this->assertSame('vip', DB::table('gift_categories')->where('id', $vip->id)->value('type'));
        $this->assertSame($vip->id, (int) DB::table('gifts')->where('id', $a->id)->value('gift_category_id'));
        $this->assertSame(9, (int) DB::table('gifts')->where('id', $a->id)->value('type'));
        $this->assertSame(4, (int) DB::table('gifts')->where('id', $a->id)->value('vip_level'));
        $this->assertTrue(DB::table('gift_categories')->where('id', $plain->id)->exists());
    }

    public function test_the_category_form_offers_no_vip_or_cp_kind_and_a_gift_of_a_plain_section_may_carry_a_level(): void
    {
        $this->assertSame(['lucky_gift' => 6], Gift::TYPE_BY_CATEGORY_TYPE);
        $source = file_get_contents(__DIR__ . '/../../Http/Controllers/Web/GiftCategoryController.php');
        $this->assertStringNotContainsString("'vip'", $source);
        $this->assertStringNotContainsString("'cp'", $source);

        $plain = $this->category('normal');
        $gift = Gift::factory()->create(['gift_category_id' => $plain->id, 'price' => 10, 'type' => 1, 'enable' => 1, 'vip_level' => 2]);
        $this->assertSame(2, (int) $gift->fresh()->vip_level);
        Sanctum::actingAs(User::factory()->create());
        $row = collect($this->getJson('api/gifts/v2?type=' . $plain->id)->assertOk()->json('data'))->firstWhere('id', $gift->id);
        $this->assertSame(2, $row['vip_level'], 'a gift of a plain section is sent with the level it asks for');
    }

    // the refusal

    public function test_a_send_below_the_level_is_refused_with_the_level_in_the_language_of_the_sender(): void
    {
        $user = User::factory()->create();
        $gift = $this->gift(['vip_level' => 3]);

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            try {
                app(GiftPayment::class)->assertVipAllowed($user, $gift, 'coin', 1);
                $this->fail('a sender with no vip must not send a vip 3 gift');
            } catch (\Modules\Gifts\Exceptions\GiftNotSendableException $e) {
                $this->assertSame(__('gifts::api.gift_needs_vip', ['level' => 3]), $e->getMessage());
                $this->assertStringContainsString('3', $e->getMessage());
                $this->assertStringNotContainsString('gift_needs_vip', $e->getMessage());
            }
        }
        $this->assertStringContainsString('VIP 3', __('gifts::api.gift_needs_vip', ['level' => 3], 'en'));
        $this->assertNotSame(__('gifts::api.gift_needs_vip', ['level' => 3], 'en'), __('gifts::api.gift_needs_vip', ['level' => 3], 'ar'));
    }

    // the badges

    public function test_a_badge_source_is_asked_once_for_the_whole_page_and_its_answer_is_cleaned(): void
    {
        $calls = 0;
        GiftBadges::register('gifts', 'qa_week', function (array $ids, ?int $userId) use (&$calls) {
            $calls++;

            return [
                $ids[0] => [
                    ['text' => '  CP week  ', 'color' => '#ff5a8a', 'icon' => 'https://x.test/i.png'],
                    ['text' => 'two', 'color' => 'red', 'icon' => 'javascript:1'],
                    ['text' => 'three'],
                ],
                $ids[1] => [['text' => '']],
                999999 => [['text' => 'not on the page']],
            ];
        });

        $out = GiftBadges::forGifts([11, 12, 11], 5);

        $this->assertSame(1, $calls, 'one question for the page, not one per gift');
        $this->assertSame([11], array_keys($out), 'only the gifts of the page that carry a badge');
        $this->assertCount(GiftBadges::MAX_PER_GIFT, $out[11]);
        $this->assertSame(['text' => 'CP week', 'color' => '#FF5A8A', 'icon' => 'https://x.test/i.png'], $out[11][0]);
        $this->assertSame(['text' => 'two', 'color' => null, 'icon' => null], $out[11][1]);
    }

    public function test_a_badge_source_that_throws_is_skipped_and_the_others_still_answer(): void
    {
        GiftBadges::register('gifts', 'qa_boom', fn () => throw new \RuntimeException('x'));
        GiftBadges::register('gifts', 'qa_fine', fn (array $ids) => [$ids[0] => [['text' => 'Event']]]);

        $out = GiftBadges::forGifts([21], null);

        $this->assertSame('Event', $out[21][0]['text']);
    }

    public function test_the_catalogue_carries_the_badges_of_a_gift_in_any_section_and_none_for_the_others(): void
    {
        $section = $this->category('normal');
        $badged = $this->gift(['gift_category_id' => $section->id]);
        $plain = $this->gift(['gift_category_id' => $section->id]);
        GiftBadges::register('gifts', 'qa_catalogue', fn (array $ids) => in_array($badged->id, $ids, true) ? [$badged->id => [['text' => 'Spring event', 'color' => '#00AA55']]] : []);
        Sanctum::actingAs(User::factory()->create());

        $rows = collect($this->getJson('api/gifts/v2?type=' . $section->id)->assertOk()->json('data'))->keyBy('id');

        $this->assertSame([['text' => 'Spring event', 'color' => '#00AA55', 'icon' => null]], $rows[$badged->id]['badges']);
        $this->assertSame([], $rows[$plain->id]['badges']);
    }

    public function test_a_badge_may_name_its_event_and_a_bad_name_is_dropped_not_the_badge(): void
    {
        GiftBadges::register('gifts', 'qa_event', fn (array $ids) => [$ids[0] => [
            ['text' => 'Week', 'event' => 'weekly_cp'],
            ['text' => 'Upper', 'event' => 'Weekly-CP'],
        ], $ids[1] => [
            ['text' => 'Number', 'event' => 7],
            ['text' => 'Long', 'event' => str_repeat('a', 40)],
        ]]);

        $out = GiftBadges::forGifts([31, 32], null);

        $this->assertSame(['text' => 'Week', 'color' => null, 'icon' => null, 'event' => 'weekly_cp'], $out[31][0]);
        $this->assertSame(['text' => 'Upper', 'color' => null, 'icon' => null], $out[31][1], 'a name that is not lower case words with _ is dropped, the badge stays');
        $this->assertSame(['text' => 'Number', 'color' => null, 'icon' => null], $out[32][0]);
        $this->assertSame(['text' => 'Long', 'color' => null, 'icon' => null], $out[32][1]);
    }

    public function test_the_event_of_a_badge_reaches_the_catalogue_answer(): void
    {
        $section = $this->category('normal');
        $badged = $this->gift(['gift_category_id' => $section->id]);
        GiftBadges::register('gifts', 'qa_event_catalogue', fn (array $ids) => [$badged->id => [['text' => 'Week', 'event' => 'weekly_cp']]]);
        Sanctum::actingAs(User::factory()->create());

        $rows = collect($this->getJson('api/gifts/v2?type=' . $section->id)->assertOk()->json('data'))->keyBy('id');

        $this->assertSame('weekly_cp', $rows[$badged->id]['badges'][0]['event']);
    }

    public function test_the_text_of_a_badge_is_plain_text_and_the_icon_is_https_only(): void
    {
        GiftBadges::register('gifts', 'qa_plain', fn (array $ids) => [$ids[0] => [
            ['text' => '<b>Week</b><script>x()</script>', 'icon' => 'http://x.test/i.png'],
            ['text' => "Line\x01one\ntwo\x7F", 'icon' => 'https://x.test/i.png'],
        ], $ids[1] => [
            ['text' => '<img src=x onerror=1>'],
            ['text' => "\x01\x02"],
        ]]);

        $out = GiftBadges::forGifts([41, 42], null);

        $this->assertSame('Weekx()', $out[41][0]['text'], 'the tags are gone');
        $this->assertNull($out[41][0]['icon'], 'http is not https');
        $this->assertSame('Line one two', $out[41][1]['text'], 'control characters are a space, not a character');
        $this->assertSame('https://x.test/i.png', $out[41][1]['icon']);
        $this->assertArrayNotHasKey(42, $out, 'a badge with no text left is not a badge');
    }

    public function test_the_bag_answers_the_badges_of_its_gifts_too(): void
    {
        $section = $this->category('normal');
        $user = User::factory()->create();
        $inBag = $this->gift(['gift_category_id' => $section->id]);
        \Modules\Gifts\Entities\UserGift::create(['user_id' => $user->id, 'gift_id' => $inBag->id, 'quantity' => 3, 'expire' => 0]);
        GiftBadges::register('gifts', 'qa_bag', fn (array $ids) => in_array($inBag->id, $ids, true) ? [$inBag->id => [['text' => 'Bag event', 'event' => 'weekly_cp']]] : []);
        Sanctum::actingAs($user);

        $rows = collect($this->getJson('api/gifts/v2?type=-1')->assertOk()->json('data'))->keyBy('id');

        $this->assertSame('Bag event', $rows[$inBag->id]['badges'][0]['text']);
        $this->assertSame('weekly_cp', $rows[$inBag->id]['badges'][0]['event']);
    }

    public function test_a_gift_in_the_bag_is_sent_without_the_vip_level_but_only_as_many_units_as_the_bag_holds(): void
    {
        $user = User::factory()->create();
        $gift = $this->gift(['vip_level' => 5]);
        \Modules\Gifts\Entities\UserGift::create(['user_id' => $user->id, 'gift_id' => $gift->id, 'quantity' => 2, 'expire' => 0]);
        $payment = new GiftPayment(new \Modules\Gifts\Services\UpdateUserWhenSendGift());

        $payment->assertVipAllowed($user, $gift, 'bag', 2);
        $this->addToAssertionCount(1);

        foreach ([['bag', 3], ['coins', 1]] as [$type, $units]) {
            try {
                $payment->assertVipAllowed($user, $gift, $type, $units);
                $this->fail("{$type} x {$units} must ask for the vip level");
            } catch (\Modules\Gifts\Exceptions\GiftNotSendableException $e) {
                $this->assertSame(__('gifts::api.gift_needs_vip', ['level' => 5]), $e->getMessage());
            }
        }
    }
}
