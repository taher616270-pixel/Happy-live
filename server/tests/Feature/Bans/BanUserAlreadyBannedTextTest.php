<?php

namespace Tests\Feature\Bans;

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The panel's ban form, asked twice for the same ban: the toast says it in the panel's language, for the account ban and for the device
 * ban alike. The device one was a key built at run time ('already have ' . $type . ' ban') that no file held, so the Arabic panel showed it
 * in English.
 */
class BanUserAlreadyBannedTextTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();
    }

    /** the toast the panel shows when the same full ban is asked a second time */
    private function secondAnswer(string $type): string
    {
        $user = $this->appUser(['device_token' => 'qa-device-' . uniqid()]);

        $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => [$type]]);
        $second = $this->applyPanelBan($user, ['duration' => 'permanent', 'type' => [$type]]);

        return (string) json_encode($second->send()->getData(true), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public function test_the_arabic_panel_says_a_device_that_is_already_banned_in_arabic(): void
    {
        app()->setLocale('ar');

        $answer = $this->secondAnswer('device');

        $this->assertStringContainsString('جهاز هذا المستخدم محظور بالفعل', $answer);
        $this->assertStringNotContainsString('already have', $answer);
    }

    public function test_the_arabic_panel_says_an_account_that_is_already_banned_in_arabic(): void
    {
        app()->setLocale('ar');

        $answer = $this->secondAnswer('normal');

        $this->assertStringContainsString('هذا المستخدم محظور بالفعل', $answer);
        $this->assertStringNotContainsString('already have', $answer);
    }

    public function test_the_english_panel_says_it_in_english_for_both(): void
    {
        app()->setLocale('en');

        $this->assertStringContainsString("This user's device is already banned", $this->secondAnswer('device'));
        $this->assertStringContainsString('This user already has a ban', $this->secondAnswer('normal'));
    }
}
