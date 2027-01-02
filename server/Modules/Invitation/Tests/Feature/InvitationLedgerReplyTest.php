<?php

declare(strict_types=1);

namespace Modules\Invitation\Tests\Feature;

use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * POST /api/invitations/extract over HTTP. The app shows `message` as the toast, so a
 * payment says how many coins it paid and a refusal is success=false (422) with its reason, never a blank green toast.
 */
final class InvitationLedgerReplyTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '0', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        DB::table('configs')->updateOrInsert(['name' => 'invitation_withdrawal_limit'], ['value' => '100']);
        Cache::forget('all_configs');
        app()->setLocale('en');
    }

    private function user(): User
    {
        return User::factory()->create(['is_logout' => 1, 'notification_id' => null, 'coin_balance' => 0]);
    }

    private function earn(int $parent, ?int $user, string $type, int $amount): void
    {
        DB::table('user_earn_invitations')->insert([
            'parent_id' => $parent, 'user_id' => $user, 'source_type' => $type, 'amount' => $amount,
            'is_claimed' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_extract_pays_and_says_how_much(): void
    {
        $parent = $this->user();
        $this->earn($parent->id, null, 'charge_percentage', 40);
        Sanctum::actingAs($parent);

        $this->postJson('/api/invitations/extract')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'success')
            ->assertJsonPath('message', '40 coins were added to your balance.');
        $this->assertSame(40, (int) DB::table('users')->where('id', $parent->id)->value('coin_balance'));
    }

    public function test_extract_with_nothing_to_pay_is_a_refusal_with_a_sentence(): void
    {
        Sanctum::actingAs($this->user());

        $this->postJson('/api/invitations/extract')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.status', 'empty')
            ->assertJsonPath('message', 'You have no invitation income to extract yet.');
    }

    public function test_extract_over_the_limit_names_the_limit(): void
    {
        $parent = $this->user();
        $this->earn($parent->id, null, 'charge_percentage', 500);
        Sanctum::actingAs($parent);

        $this->postJson('/api/invitations/extract')
            ->assertStatus(422)
            ->assertJsonPath('data.status', 'limit_exceeded')
            ->assertJsonPath('message', 'The next amount is above the 100 coins you can extract per request.');
    }

    public function test_extract_that_would_pass_the_balance_ceiling_is_a_422_with_a_sentence_and_keeps_the_rows(): void
    {
        $parent = $this->user();
        DB::table('users')->where('id', $parent->id)->update(['coin_balance' => 9_000_000_000_000_000 - 10]);
        $this->earn($parent->id, null, 'charge_percentage', 40);
        Sanctum::actingAs($parent);

        $this->postJson('/api/invitations/extract')
            ->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.status', 'ceiling')
            ->assertJsonPath('message', 'Your balance is too high to add this income. Nothing was taken from it; try again later.');
        $this->assertSame(0, DB::table('user_earn_invitations')->where('parent_id', $parent->id)->where('is_claimed', 1)->count());
        $this->assertSame(9_000_000_000_000_000 - 10, (int) DB::table('users')->where('id', $parent->id)->value('coin_balance'));

        $this->assertStringContainsString('رصيدك', __('invitation::invitation.extract_ceiling', [], 'ar'));
    }

    public function test_the_stop_switch_refuses_with_the_stopped_sentence(): void
    {
        DB::table('settings')->updateOrInsert(['key' => 'stop_invite_code'], ['value' => '1', 'updated_at' => now(), 'created_at' => now()]);
        Cache::forget(SettingsService::settingCacheKey('stop_invite_code'));
        Sanctum::actingAs($this->user());

        $this->postJson('/api/invitations/extract')->assertStatus(422)->assertJsonPath('data.status', 'stopped');
    }

    public function test_the_welcome_bonus_route_is_gone(): void
    {
        $user = $this->user();
        Sanctum::actingAs($user);

        $this->postJson('/api/invitations/bonus/claim')->assertNotFound();
        $this->assertSame(0, (int) DB::table('user_coin_logs')->where('user_id', $user->id)->count());
    }

    public function test_the_arabic_sentences_follow_the_app_language_and_its_words(): void
    {
        $parent = $this->user();
        $this->earn($parent->id, null, 'charge_percentage', 40);
        Sanctum::actingAs($parent);
        $this->withHeader('X-localization', 'ar');

        $this->postJson('/api/invitations/extract')->assertOk()->assertJsonPath('message', 'تمت إضافة 40 كوينز إلى رصيدك.');
        $this->postJson('/api/invitations/extract')->assertStatus(422)->assertJsonPath('message', 'ليس لديك دخل من الدعوات لاستخراجه بعد.');
    }

    public function test_the_arabic_limit_sentence_says_coins_not_gold_coins(): void
    {
        $parent = $this->user();
        $this->earn($parent->id, null, 'charge_percentage', 500);
        $this->withHeader('X-localization', 'ar');

        Sanctum::actingAs($parent);
        $this->postJson('/api/invitations/extract')
            ->assertStatus(422)
            ->assertJsonPath('message', 'المبلغ التالي أكبر من الحد المسموح للاستخراج في كل عملية، وهو 100 كوينز.');

    }
}
