<?php

namespace Modules\DailyPrize\Tests\Feature;

use App\Facades\RedisService;
use App\Models\Language;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * voice-room/meow-live-backend#581: claiming a ware prize posts an official
 * message "You have received a gift: <ware>". The ware name was read from the
 * bare `wares.name` column, which is the ARABIC column, so an English reader
 * got an Arabic item name inside an English sentence.
 *
 * Goes through the real route, middleware and claim; only Redis is swapped.
 */
class DailyPrizeWareNotificationSpeaksTheReadersLanguageTest extends RegressionTestCase
{
    private const ARABIC = '/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFC}]/u';

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['daily_gifts', 'daily_gift_counts', 'daily_user_gifts', 'official_messages'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->fail("required table `{$t}` is missing in the test DB: migrate it (DB_DATABASE=<db> APP_ENV=testing php artisan migrate --force).");
            }
        }
        if (!Schema::hasColumn('wares', 'name_en')) {
            $this->fail('wares.name_en is missing in the test DB: migrate it (DB_DATABASE=<db> APP_ENV=testing php artisan migrate --force).');
        }

        RedisService::swap(new class {
            public function get($key)
            {
                return $key === 'daily-gift-count' ? 28 : null;
            }

            public function update($key, $value) {}

            public function __call($name, $arguments)
            {
                return null;
            }
        });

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

    private function claimWareAs(string $language): string
    {
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['name' => 'Mall', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        \App\Services\AppFeatureService::forgetStatus('mall');
        $wareId = DB::table('wares')->insertGetId([
            'name' => 'إطار ذهبي', 'name_en' => 'Golden Frame', 'enable' => 1, 'level' => 0, 'exp' => 0,
            'type' => 5, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('daily_gifts')->insert([
            'type' => 1, 'order' => 1, 'gift_type' => 'ware', 'target' => (string) $wareId,
            'expire' => 7, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = $this->makeUser(['coin_balance' => 0, 'notification_id' => null]);

        $this->actingAs($user, 'sanctum')
            ->withHeaders(['X-localization' => $language])
            ->postJson('/api/receive-daily-prize')
            ->assertOk();

        $rows = DB::table('official_messages')->where('user_id', $user->id)->get();
        $this->assertCount(1, $rows, 'the claim must post exactly one official message');

        return $rows[0]->title . ' | ' . $rows[0]->content;
    }

    public function test_english_reader_gets_the_english_ware_name_in_the_message(): void
    {
        $text = $this->claimWareAs('en');

        $this->assertStringContainsString('Golden Frame', $text);
        $this->assertDoesNotMatchRegularExpression(self::ARABIC, $text, "Arabic leaked to an English reader: {$text}");
    }

    public function test_arabic_reader_still_gets_the_arabic_ware_name(): void
    {
        $text = $this->claimWareAs('ar');

        $this->assertStringContainsString('إطار ذهبي', $text);
        $this->assertStringNotContainsString('Golden Frame', $text);
    }
}
