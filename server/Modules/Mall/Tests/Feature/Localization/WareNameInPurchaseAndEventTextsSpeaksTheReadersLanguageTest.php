<?php

namespace Modules\Mall\Tests\Feature\Localization;

use Modules\Mall\Services\MallService;
use App\Helpers\UserCommon;
use App\Models\Language;
use Modules\Mall\Contracts\SeatCards;
use App\Models\User;
use Modules\Mall\Models\Ware;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use ReflectionClass;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#581, addEvintsWareToUser: the official message
 * ("You have received a gift: X") is user-facing and must follow the reader's
 * language.
 *
 * Owner decision: the money ledger does NOT change. `user_coin_logs.item_name`
 * is a record, not a screen, and the panel search (ChargeController) matches on
 * it, so MallService::buyWares / sendWare and the seats card sale (SeatCards) keep writing the
 * original `wares.name` whatever the header says. The tests below pin both
 * halves: English message, unchanged ledger name.
 *
 * Each runs through the real service with a ware whose `name` is Arabic and
 * has an English translation, under the real Localization middleware for the header.
 */
class WareNameInPurchaseAndEventTextsSpeaksTheReadersLanguageTest extends TestCase
{
    use DatabaseTransactions;

    private const ARABIC = '/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFC}]/u';

    protected function setUp(): void
    {
        parent::setUp();
        if (! \App\Support\FeatureCalls::has('wallet.charge_coins')) {
            $this->markTestSkipped('the ledger line is the wallet feature\'s: it is not installed here');
        }

        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->fail('these tests need the MySQL schema (the test DB driver is not mysql).');
        }
        foreach (['wares', 'user_coin_logs', 'official_messages'] as $t) {
            if (!\Illuminate\Support\Facades\Schema::hasTable($t)) {
                $this->fail("required table `{$t}` is missing in the test DB: migrate it (DB_DATABASE=<db> APP_ENV=testing php artisan migrate --force).");
            }
        }

        $registry = [];
        foreach (['en', 'ar'] as $code) {
            $registry[$code] = ['name' => $code, 'native_name' => $code, 'direction' => 'LTR',
                'is_enabled' => true, 'is_default' => $code === 'ar'];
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

    private function readerSpeaks(string $language): void
    {
        $request = \Illuminate\Http\Request::create('/api/x', 'GET', [], [], [], ['HTTP_X_LOCALIZATION' => $language]);
        (new \App\Http\Middleware\Localization())->handle($request, fn () => response('ok'));
        $this->assertSame($language, app()->getLocale());
    }

    private function user(int $coinBalance = 100000): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'QA581', 'uid' => random_int(10000000, 99999999), 'coin_balance' => $coinBalance,
            'notification_id' => null, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function ware(int $type = 5, array $extra = []): Ware
    {
        $id = DB::table('wares')->insertGetId($extra + [
            'name' => 'إطار ذهبي', 'enable' => 1, 'level' => 0, 'exp' => 0,
            'type' => $type, 'get_type' => 4, 'price' => 100, 'expire' => 30, 'num' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $key = \App\Support\I18n\ContentKeys::ensure('wares', $id, 'name', 'إطار ذهبي');
        DB::table('translation_values')->insert([
            'key_id' => $key->id, 'language_code' => 'en', 'text' => 'Golden Frame', 'origin' => 1, 'reviewed' => 1, 'quarantined' => 0,
            'source_hash' => $key->source_hash, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Ware::findOrFail($id);
    }

    private function coinLogName(User $user): string
    {
        $names = DB::table('user_coin_logs')->where('user_id', $user->id)->where('type', 'packs')->pluck('item_name');
        $this->assertCount(1, $names, 'the purchase must write exactly one pack ledger row');

        return (string) $names[0];
    }

    public function test_event_ware_message_is_english_for_an_english_reader(): void
    {
        $this->readerSpeaks('en');
        $user = $this->user(0);

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $this->ware(), 7, null, 'event');

        $text = DB::table('official_messages')->where('user_id', $user->id)->get()
            ->map(fn ($r) => $r->title . ' | ' . $r->content)->implode(' ## ');
        $this->assertStringContainsString('Golden Frame', $text);
        $this->assertDoesNotMatchRegularExpression(self::ARABIC, $text, "Arabic leaked: {$text}");
    }

    public function test_event_ware_message_names_the_ware_in_the_feature_variant_too(): void
    {
        $this->readerSpeaks('en');
        $user = $this->user(0);
        $feature = (object) ['name' => 'Weekly Star'];

        app(\Modules\Mall\Support\Packs\PackGrant::class)->addEvintsWareToUser($user, $this->ware(), 7, null, 'event', null, $feature);

        $text = DB::table('official_messages')->where('user_id', $user->id)->get()
            ->map(fn ($r) => $r->title . ' | ' . $r->content)->implode(' ## ');
        $this->assertStringContainsString('Golden Frame', $text);
        $this->assertStringNotContainsString('إطار ذهبي', $text);
    }

    public function test_buying_a_ware_keeps_the_original_name_in_the_ledger_for_an_english_reader(): void
    {
        $this->readerSpeaks('en');
        $buyer = $this->user();

        app(MallService::class)->buyWares($buyer, $this->ware()->id, 1);

        $this->assertSame('إطار ذهبي', $this->coinLogName($buyer), 'the ledger keeps the original name, whatever the reader speaks');
    }

    public function test_sending_a_ware_keeps_the_original_name_in_the_ledger_for_an_english_reader(): void
    {
        $this->readerSpeaks('en');
        $sender = $this->user();
        $receiver = $this->user(0);

        app(MallService::class)->sendWare($sender, $this->ware()->id, $receiver->id, 1);

        $this->assertSame('إطار ذهبي', $this->coinLogName($sender), 'the ledger keeps the original name, whatever the reader speaks');
    }

    public function test_buying_a_seats_card_keeps_the_original_name_in_the_ledger_for_an_english_reader(): void
    {
        $this->readerSpeaks('en');
        $buyer = $this->user();

        app(SeatCards::class)->sell($buyer, $this->ware(100, ['num' => 3, 'expire' => 1])->id);

        $this->assertSame('إطار ذهبي', $this->coinLogName($buyer), 'the ledger keeps the original name, whatever the reader speaks');
    }

    public function test_an_arabic_reader_gets_the_same_ledger_name(): void
    {
        $this->readerSpeaks('ar');
        $buyer = $this->user();

        app(MallService::class)->buyWares($buyer, $this->ware()->id, 1);

        $this->assertSame('إطار ذهبي', $this->coinLogName($buyer));
    }
}
