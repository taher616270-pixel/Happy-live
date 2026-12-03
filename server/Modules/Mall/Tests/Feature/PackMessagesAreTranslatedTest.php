<?php

namespace Modules\Mall\Tests\Feature;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Mall\Tests\Support\RequiresFeatures;
use Tests\TestCase;

/** Every word the bag's API and the pack duration say is a translation key with an Arabic text: nothing is hard-coded English. */
class PackMessagesAreTranslatedTest extends TestCase
{
    use DatabaseTransactions;
    use RequiresFeatures;

    private const FILES = [
        'Http/Controllers/Api/PackController.php',
        'Services/PackSender.php',
        'Services/PackService.php',
        'Support/PackDuration.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Mall');
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'PM-user', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    public function test_every_literal_message_in_the_bag_api_has_an_arabic_text(): void
    {
        $found = 0;
        foreach (self::FILES as $file) {
            $src = (string) file_get_contents(module_path('Mall', $file));
            preg_match_all("/(?:apiResponse\(\s*[01],\s*|new (?:\\\\)?Exception\(|new InvalidDurationException\(\s*__\()'([^']+)'/", $src, $m);
            foreach (array_unique($m[1]) as $key) {
                $found++;
                // the text the reader gets: the base and the store's own words together, not the store's file alone (the shared keys live in the base)
                $text = (string) __($key, [], 'ar');
                $this->assertNotSame($key, $text, "{$file}: '{$key}' has no Arabic text");
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $text, "{$file}: '{$key}' is not translated");
            }
        }
        $this->assertGreaterThan(15, $found, 'the scan found nothing: it is blind');
    }

    public function test_the_duration_messages_are_not_raw_english_in_the_code(): void
    {
        $src = (string) file_get_contents(module_path('Mall', 'Support/PackDuration.php'));
        $this->assertSame(0, preg_match('/new InvalidDurationException\(\s*[\'"]/', $src), 'a duration message is still a raw string');
    }

    public function test_the_refusals_come_back_in_arabic_with_x_localization_ar(): void
    {
        $user = $this->user();
        Sanctum::actingAs($user);
        $h = ['X-localization' => 'ar'];

        $this->withHeaders($h)->postJson('/api/user_info/use_pack_item', ['item_id' => 999999999])->assertJsonPath('message', __('Item not found', [], 'ar'));
        $this->withHeaders($h)->postJson('/api/user_info/use_pack_item', [])->assertJsonPath('message', __('missing params', [], 'ar'));
        $this->withHeaders($h)->postJson('/api/send_pack', ['pack_id' => 999999999, 'to_user_id' => 1])->assertJsonPath('message', __('item not found or expired', [], 'ar'));
        $this->withHeaders($h)->getJson('/api/user_info/my_pack?type=99')->assertJsonPath('message', __('type not supported', [], 'ar'));
        $this->withHeaders(['X-localization' => 'en'])->postJson('/api/user_info/use_pack_item', [])->assertJsonPath('message', __('missing params', [], 'en'));
    }
}
