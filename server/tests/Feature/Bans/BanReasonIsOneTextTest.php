<?php

namespace Tests\Feature\Bans;

use App\Models\Ban;
use App\Models\Language;
use App\Models\User;
use App\Services\BanGuard;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Owner rule (2026-11-13): a ban has ONE reason, the text the operator wrote, in the language he wrote it. It is stored in the column of the
 * panel's default language and read back as one text (`reason`); the list, the profile tab and the answer the app gets say it once.
 */
class BanReasonIsOneTextTest extends TestCase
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
        config(['queue.default' => 'sync']);
    }

    private function defaultIs(string $code): void
    {
        DB::table('languages')->update(['is_default' => 0]);
        DB::table('languages')->where('code', $code)->update(['is_default' => 1]);
        Language::flushRegistry();
    }

    public function test_the_panel_writes_the_reason_once_in_the_default_languages_column(): void
    {
        $user = User::factory()->create();
        $this->defaultIs('en');

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => [$this->testRestriction()], 'description' => 'spam in the chat']);

        $ban = Ban::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('spam in the chat', $ban->description_en);
        $this->assertNull($ban->description_ar, 'the same text is not copied into a second language column');
        $this->assertSame('spam in the chat', $ban->reason);
    }

    public function test_with_arabic_as_the_default_the_reason_goes_to_the_arabic_column(): void
    {
        $user = User::factory()->create();
        $this->defaultIs('ar');

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => [$this->testRestriction()], 'description' => 'إزعاج في الشات']);

        $ban = Ban::query()->where('user_id', $user->id)->firstOrFail();
        $this->assertSame('إزعاج في الشات', $ban->description_ar);
        $this->assertNull($ban->description_en);
        $this->assertSame('إزعاج في الشات', $ban->reason);
    }

    public function test_a_row_with_only_the_other_column_still_reads_as_one_reason(): void
    {
        $this->defaultIs('en');
        $ban = new Ban();
        $ban->setRawAttributes(['description_ar' => 'old arabic only', 'description_en' => null]);

        $this->assertSame('old arabic only', $ban->reason);
    }

    public function test_the_snapshot_the_app_reads_has_one_description_and_the_login_refusal_says_it(): void
    {
        $user = User::factory()->create();
        $this->defaultIs('en');
        $this->applyPanelBan($user, ['duration' => '1d', 'type' => ['normal'], 'description' => 'fraud chargeback']);
        $ban = Ban::query()->where('user_id', $user->id)->firstOrFail();

        $snapshot = BanGuard::snapshotOf($ban);

        $this->assertSame('fraud chargeback', $snapshot['description']);
        $this->assertArrayNotHasKey('description_ar', $snapshot);
        $this->assertArrayNotHasKey('description_en', $snapshot);
        $this->assertStringContainsString('fraud chargeback', (string) json_encode(app(BanGuard::class)->loginRefusal($snapshot)->getData(true), JSON_UNESCAPED_UNICODE));
    }

    public function test_a_snapshot_cached_before_with_the_two_old_keys_is_still_read(): void
    {
        $old = ['type' => 'normal', 'expires_at_iso' => null, 'description_ar' => 'قديم', 'description_en' => 'old cached'];

        $json = json_encode(app(BanGuard::class)->loginRefusal($old)->getData(true), JSON_UNESCAPED_UNICODE);

        $this->assertTrue(str_contains($json, 'old cached') || str_contains($json, 'قديم'));
    }

    public function test_the_context_the_features_get_carries_the_reason_once_and_keeps_the_old_two_keys(): void
    {
        $user = User::factory()->create();
        $seen = [];
        \App\Support\BanHooks::register('probe_reason', 'panel_ban_applied', function ($u, array $ctx) use (&$seen): array {
            $seen = $ctx;

            return [];
        });

        $this->applyPanelBan($user, ['duration' => '1d', 'restrictions' => [$this->testRestriction()], 'description' => 'one text']);

        $this->assertSame('one text', $seen['reason'] ?? null);
        $this->assertSame('one text', $seen['reason_en'] ?? null, 'the old keys are the same text, until the features that read them move');
        $this->assertSame('one text', $seen['reason_ar'] ?? null);
    }
}
