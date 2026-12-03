<?php

namespace Modules\DailyPrize\Tests\Feature\Localization;

use App\Http\Middleware\Localization;
use App\Models\Language;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\DailyPrize\Tests\Support\RequiresFeatures;
use Modules\DailyPrize\Entities\DailyGift;
use Modules\DailyPrize\Transformers\DailyGiftResource;
use ReflectionClass;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#581: the weekly sign-in prize names were built
 * from literals (' days', 'coins') and from the bare `name`
 * column, which is the ARABIC column. An English reader saw Arabic text.
 *
 * The vip/badge lines (LocalizedText over `name`) are NOT a fix today: o_vips and
 * badges have a single `name` column, so they return it unchanged. They are ready
 * for the day a `name_en` column exists; the in-memory rows below carry one only
 * to prove that wiring. What fixes today's output is the translated words.
 *
 * Built the way the endpoint builds it: the real Localization middleware, then
 * DailyGiftResource over in-memory gifts. The VIP tier and the store item a gift points at are real rows, named through the reward port
 * (the daily prize names neither feature's class).
 */
class DailyGiftPayloadSpeaksTheReadersLanguageTest extends TestCase
{
    use DatabaseTransactions, FillsRows, RequiresFeatures;

    private const ARABIC = '/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFC}]/u';

    protected function setUp(): void
    {
        parent::setUp();

        $registry = [];
        foreach (['en', 'ar'] as $code) {
            $registry[$code] = ['name' => $code, 'native_name' => $code, 'direction' => 'LTR',
                'is_enabled' => true, 'is_default' => $code === 'en'];
        }
        Language::flushRegistry();
        $key = (new ReflectionClass(Language::class))->getReflectionConstant('REGISTRY_CACHE_KEY')->getValue();
        Cache::forever($key, $registry);
    }

    protected function tearDown(): void
    {
        app()->setLocale(config('app.locale'));
        parent::tearDown();
    }

    private function asReader(string $language): Request
    {
        $request = Request::create('/api/current-day', 'GET', [], [], [], ['HTTP_X_LOCALIZATION' => $language]);
        (new Localization())->handle($request, fn () => response('ok'));
        $this->assertSame($language, app()->getLocale(), 'the middleware did not take the header');

        return $request;
    }

    private function nameOf(DailyGift $gift, Request $request): string
    {
        return (new DailyGiftResource($gift))->toArray($request)['name'];
    }

    private function gift(string $type, array $attrs = []): DailyGift
    {
        return (new DailyGift())->forceFill(['gift_type' => $type] + $attrs);
    }

    public function test_english_reader_gets_the_badge_name_in_english(): void
    {
        $this->requireFeatures('Badge');
        $request = $this->asReader('en');
        // the badge is named by the badges feature through the reward port from its row; badges keep ONE `name` column, so that is what every reader gets
        $badge = $this->gift('badge', ['expire' => 3, 'target' => $this->fillRow('badges', ['name' => 'Star'])]);

        $this->assertSame('Star for 3 days', $this->nameOf($badge, $request));
    }

    public function test_english_reader_gets_english_for_every_gift_type(): void
    {
        $this->requireFeatures('Vip', 'Mall');
        // the kinds of the VIP and the store are offered only while their switches are open: open them here, whatever an earlier test left (the rows roll back)
        DB::table('app_features')->whereIn('slug', ['mall', 'vip'])->update(['status' => 1]);
        foreach (['mall', 'vip'] as $slug) {
            \App\Services\AppFeatureService::forgetStatus($slug);
        }
        $request = $this->asReader('en');

        $vip = $this->gift('vip', ['expire' => 7, 'target' => $this->fillRow('o_vips', ['name' => 'Gold'])]);
        $ware = $this->gift('ware', ['expire' => 5, 'target' => $this->fillRow('wares', ['name' => 'Golden Wing', 'enable' => 1, 'type' => 5, 'get_type' => 4, 'expire' => 30, 'num' => 1])]);

        $this->assertSame('Gold for 7 days', $this->nameOf($vip, $request));
        $this->assertSame('Golden Wing for 5 days', $this->nameOf($ware, $request));
        $this->assertSame('500 coins', $this->nameOf($this->gift('coins', ['target' => '500']), $request));
    }

    public function test_a_coin_prize_carries_its_amount_so_the_app_writes_the_label_in_its_own_language(): void
    {
        $payload = (new DailyGiftResource($this->gift('coins', ['target' => '1000'])))->toArray($this->asReader('ar'));
        $this->assertSame(1000, $payload['amount']);
        $this->assertSame('coin.png', $payload['image']);
    }

    public function test_arabic_reader_gets_no_english_literals(): void
    {
        $request = $this->asReader('ar');

        foreach ([
            $this->gift('coins', ['target' => '500']),
        ] as $gift) {
            $name = $this->nameOf($gift, $request);
            $this->assertMatchesRegularExpression(self::ARABIC, $name);
            $this->assertStringNotContainsString('إنجاز', $name, 'the word "إنجاز" is banned by the owner; the badge is called "وسام"');
            $this->assertDoesNotMatchRegularExpression('/[A-Za-z]/', $name, "English literal leaked to an Arabic reader: {$name}");
        }

        $this->assertSame('500 كوينز', $this->nameOf($this->gift('coins', ['target' => '500']), $request));
    }

    public function test_amounts_are_grouped_by_thousands_and_the_name_has_no_slash(): void
    {
        $en = $this->asReader('en');
        $this->assertSame('5,000 coins', $this->nameOf($this->gift('coins', ['target' => '5000']), $en));
        $this->assertSame('100,000,000,000 coins', $this->nameOf($this->gift('coins', ['target' => '100000000000']), $en));

        $ar = $this->asReader('ar');
        $this->assertSame('5,000 كوينز', $this->nameOf($this->gift('coins', ['target' => '5000']), $ar));
        $this->assertSame('100,000,000,000 كوينز', $this->nameOf($this->gift('coins', ['target' => '100000000000']), $ar));

        foreach ([$en, $ar] as $request) {
            foreach (['500', '5000', '100000000000'] as $amount) {
                $this->assertStringNotContainsString('/', $this->nameOf($this->gift('coins', ['target' => $amount]), $request));
            }
        }
    }

    public function test_days_use_the_arabic_plural_forms_and_no_slash(): void
    {
        $this->requireFeatures('Badge');
        $starId = $this->fillRow('badges', ['name' => 'Star']);
        $badge = fn (int $days) => $this->gift('badge', ['expire' => $days, 'target' => $starId]);

        $ar = $this->asReader('ar');
        $this->assertSame('Star لمدة يوم', $this->nameOf($badge(1), $ar));
        $this->assertSame('Star لمدة يومين', $this->nameOf($badge(2), $ar));
        $this->assertSame('Star لمدة 7 أيام', $this->nameOf($badge(7), $ar));
        $this->assertSame('Star لمدة 30 يوم', $this->nameOf($badge(30), $ar));

        $en = $this->asReader('en');
        $this->assertSame('Star for 1 day', $this->nameOf($badge(1), $en));
        $this->assertSame('Star for 30 days', $this->nameOf($badge(30), $en));
    }

    public function test_every_shipped_language_translates_the_three_words(): void
    {
        foreach (['ar', 'en'] as $code) {
            $lines = require base_path("Modules/DailyPrize/Resources/lang/{$code}/api.php");
            foreach (['daily_gift_coins_amount', 'daily_gift_ware_for_days'] as $key) {
                $this->assertArrayHasKey($key, $lines, "{$code} lacks {$key}");
            }
            $this->assertStringContainsString(':count', $lines['daily_gift_coins_amount'], "{$code} drops the amount");
            $this->assertStringContainsString(':name', $lines['daily_gift_ware_for_days'], "{$code} drops the prize name");
        }
    }
}
