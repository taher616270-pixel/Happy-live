<?php

namespace Modules\Vip\Tests\Feature\Notifications;

use App\Helpers\CustomNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Vip\Entities\OVip;
use Modules\Vip\Helpers\VipCommon;
use Tests\TestCase;

/**
 * voice-room/meow-live-backend#584. The attendance-reward push (a VIP grant) was titled "لارافيل" on a client:
 * VipCommon printed config('app.name_ar'), whose default is the framework's own name, and
 * CustomNotification::appName() answered null on a cold cache for everyone else. The title is the
 * app_title_{lang} the owner set in the panel, in the recipient's language, read through the settings table.
 */
class PushTitleIsTheCustomersAppNameTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.projectName' => 'qa-584', 'app.name_en' => 'Laravel', 'app.name_ar' => 'لارافيل', 'app.name' => 'Laravel']);
        // a seeded database already carries the app titles: every test starts from none (rolled back with the transaction)
        DB::table('settings')->whereIn('key', ['app_title', 'app_title_en', 'app_title_ar', 'app_title_tr', 'app_title_hi', 'app_title_id', 'app_title_ur'])->delete();
        Cache::flush();
    }

    private function setting(string $key, ?string $value): void
    {
        DB::table('settings')->where('key', $key)->delete();
        if ($value !== null) {
            DB::table('settings')->insert(['key' => $key, 'value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        }
        Cache::flush();
    }

    private function recipient(string $lan): User
    {
        $user = User::factory()->create(['is_logout' => 0, 'notification_id' => 'qa-fcm-token', 'lan' => $lan]);

        return $user->fresh();
    }

    private function vip(): OVip
    {
        $id = DB::table('o_vips')->insertGetId([
            'level' => 93, 'name' => 'QA', 'img' => 'qa/vip.png', 'price' => 1, 'expire' => 30,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return OVip::findOrFail($id);
    }

    /** @return list<string> the title of every FCM push sent */
    private function pushTitles(): array
    {
        return collect(Http::recorded())
            ->filter(fn (array $pair) => str_contains((string) $pair[0]->url(), 'fcm.googleapis.com'))
            ->map(fn (array $pair) => data_get($pair[0]->data(), 'message.notification.title'))
            ->values()->all();
    }

    private function grantVip(User $user): array
    {
        Http::fake(['*' => Http::response(['name' => 'projects/qa/messages/1'], 200)]);
        VipCommon::createUserVip($this->vip(), $user, 5, null, '', 1, 0, 0, 'daily-gifts');

        return $this->pushTitles();
    }

    public function test_an_english_recipient_gets_the_app_name_the_owner_set(): void
    {
        $this->setting('app_title_en', 'Example');
        $this->setting('app_title_ar', 'مثال');

        $titles = $this->grantVip($this->recipient('en'));

        $this->assertSame(['Example'], $titles, 'the reward push was not titled with the configured app name');
    }

    public function test_an_arabic_recipient_gets_the_arabic_name(): void
    {
        $this->setting('app_title_en', 'Example');
        $this->setting('app_title_ar', 'مثال');

        $this->assertSame(['مثال'], $this->grantVip($this->recipient('ar')));
    }

    public function test_an_arabic_recipient_gets_the_english_name_when_there_is_no_arabic_one(): void
    {
        $this->setting('app_title_en', 'Example');
        $this->setting('app_title_ar', null);

        $this->assertSame(['Example'], $this->grantVip($this->recipient('ar')));
    }

    public function test_the_resolver_reads_the_table_on_a_cold_cache_and_never_answers_laravel(): void
    {
        $this->setting('app_title_en', 'Example');
        Cache::flush();
        $this->assertSame('Example', CustomNotification::appName('en'));

        $this->setting('app_title_en', 'Laravel');
        $this->setting('app_title_ar', 'لارافيل');
        $this->assertNull(CustomNotification::appName('en'));
        $this->assertNull(CustomNotification::appName('ar'));
    }

    public function test_an_unconfigured_app_never_prints_the_framework_name_in_a_push(): void
    {
        $this->setting('app_title_en', null);
        $this->setting('app_title_ar', null);

        $titles = $this->grantVip($this->recipient('ar'));
        $this->assertCount(1, $titles, 'the grant sent no push, so there is nothing to check');

        foreach ($titles as $title) {
            $this->assertNotContains($title, ['Laravel', 'لارافيل']);
        }
    }

    // ---- every other place that prints the app's name for a customer's users (the inventory of #584) -------------------

    public function test_the_brand_resolver_never_answers_the_framework_name(): void
    {
        $this->setting('app_title_en', null);
        $this->setting('app_title_ar', null);
        config(['app.name_from_env' => null, 'app.name_en_from_env' => null, 'app.name_ar_from_env' => null]);
        foreach (['en', 'ar', null] as $lang) {
            $this->assertSame('', CustomNotification::appNameOrBrand($lang), 'an unconfigured deploy printed a name');
        }

        config(['app.name_en_from_env' => 'EnvBrand']);
        $this->assertSame('EnvBrand', CustomNotification::appNameOrBrand('en'), 'the deploy\'s own env name is a brand');

        $this->setting('app_title_en', 'PanelBrand');
        $this->assertSame('PanelBrand', CustomNotification::appNameOrBrand('en'), 'the panel title wins over the env');
    }

    public function test_the_shipped_config_exposes_the_deploys_own_arabic_name_apart_from_the_framework_default(): void
    {
        $this->setting('app_title_en', null);
        $this->setting('app_title_ar', null);
        $_ENV['APP_NAME_AR'] = $_SERVER['APP_NAME_AR'] = 'مثال-env';
        try {
            $shipped = require base_path('config/app.php');
        } finally {
            unset($_ENV['APP_NAME_AR'], $_SERVER['APP_NAME_AR']);
        }
        $this->assertArrayHasKey('name_ar_from_env', $shipped, 'config/app.php lost the key that tells a deploy\'s name from the framework default');

        // a deploy that set APP_NAME_AR: that is its brand; one that did not: the default Arabic name is not
        config(['app.name_ar' => 'مثال-env', 'app.name_ar_from_env' => 'مثال-env', 'app.name_en_from_env' => null, 'app.name_from_env' => null]);
        $this->assertSame('مثال-env', CustomNotification::appNameOrBrand('ar'));
        config(['app.name_ar' => 'لارافيل', 'app.name_ar_from_env' => null]);
        $this->assertSame('', CustomNotification::appNameOrBrand('ar'));
    }

    // ---- phase 2: pages, mail, payment page, the followers job ----------------

    public function test_the_pages_and_the_mail_layout_print_the_apps_name_not_the_frameworks(): void
    {
        $this->setting('app_title_en', 'Example');
        $html = (string) app(\Illuminate\Mail\Markdown::class)->render('mail::message', ['slot' => 'x']);
        $this->assertStringContainsString('Example', $html);

        $this->setting('app_title_en', null);
        config(['app.name' => 'Laravel', 'app.name_from_env' => null, 'app.name_en_from_env' => null]);
        $html = (string) app(\Illuminate\Mail\Markdown::class)->render('mail::message', ['slot' => 'x']);
        $this->assertStringNotContainsString('Laravel', $html);
        $this->assertSame('', \App\Services\SettingsService::brandName());
    }

}
