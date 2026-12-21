<?php

declare(strict_types=1);

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * The defects the API inventory of appgo-test found in the base's own routes (2026-11-02): each case builds the broken shape and
 * asserts the repaired answer.
 */
final class BaseApiDefectsTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Queue::fake();
    }

    /** @var array<int, string> only the newest token of a user works, so one token per user */
    private array $tokens = [];

    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer ' . ($this->tokens[$user->id] ??= $user->createToken('api_token')->plainTextToken)];
    }

    // 9: email sign-up without X-Device-Token

    public function test_email_sign_up_without_a_device_token_is_refused_with_a_translated_error(): void
    {
        $email = 'nodev-' . bin2hex(random_bytes(4)) . '@example.com';

        $res = $this->withHeaders(['X-localization' => 'ar'])->postJson('/api/auth/email/register', ['email' => $email, 'password' => 'a-long-password-1']);

        $res->assertStatus(422);
        $this->assertFalse((bool) $res->json('success'));
        $this->assertSame(__('api_responses.device_id_unavailable', [], 'ar'), $res->json('message'));
        $this->assertFalse(User::withTrashed()->where('email', $email)->exists());
    }

    public function test_email_sign_up_with_a_device_token_still_makes_the_account(): void
    {
        $email = 'withdev-' . bin2hex(random_bytes(4)) . '@example.com';

        $res = $this->withHeaders(['X-Device-Token' => 'dev-' . bin2hex(random_bytes(8))])->postJson('/api/auth/email/register', ['email' => $email, 'password' => 'a-long-password-1']);

        $res->assertOk();
        $this->assertTrue(User::where('email', $email)->exists());
    }

    // 10: nothing that writes answers a GET

    public function test_the_account_is_not_deleted_by_a_get(): void
    {
        $user = $this->appUser();

        $this->withHeaders($this->bearer($user))->getJson('/api/account/delete')->assertStatus(405);

        $this->assertNotNull(User::find($user->id), 'a GET must never delete the account');
    }

    public function test_the_search_history_routes_are_gone_and_the_search_itself_stays(): void
    {
        $user = $this->appUser();
        $headers = $this->bearer($user);

        $this->withHeaders($headers)->getJson('/api/search/clean_search_history')->assertNotFound();
        $this->withHeaders($headers)->getJson('/api/search/history')->assertNotFound();
        $this->withHeaders($headers)->deleteJson('/api/search/history')->assertNotFound();
        $this->withHeaders($headers)->getJson('/api/search?keywords=zz-no-such-user')->assertOk();
    }

    public function test_the_old_languages_list_is_gone_and_the_i18n_one_the_app_uses_stays(): void
    {
        $this->getJson('/api/languages')->assertNotFound();
        $this->getJson('/api/i18n/languages')->assertOk();
    }

    public function test_the_old_merged_search_is_gone_and_the_search_the_app_uses_stays(): void
    {
        $headers = $this->bearer($this->appUser());

        $this->withHeaders($headers)->postJson('/api/merge_search', ['keywords' => 'zz-no-such-user'])->assertNotFound();
        $this->withHeaders($headers)->getJson('/api/search?keywords=zz-no-such-user')->assertOk();
    }

    // 11: queue/restart

    public function test_queue_restart_answers_a_non_admin_with_403_json_not_a_redirect(): void
    {
        $user = $this->appUser();

        $res = $this->withHeaders($this->bearer($user))->postJson('/api/queue/restart');

        $res->assertStatus(403);
        $this->assertFalse((bool) $res->json('success'));
        $this->assertSame('application/json', explode(';', (string) $res->headers->get('Content-Type'))[0]);
    }

    public function test_queue_restart_answers_a_guest_with_401(): void
    {
        $this->postJson('/api/queue/restart')->assertStatus(401);
    }

    public function test_queue_restart_runs_for_a_panel_admin_session(): void
    {
        $adminId = (int) \Illuminate\Support\Facades\DB::table('admin_users')->insertGetId([
            'email' => 'qa-queue-' . uniqid() . '@example.com',
            'password' => bcrypt('x'),
            'name' => 'Queue admin',
            'type' => 'employee',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $admin = \App\Models\Admin::query()->findOrFail($adminId);

        $res = $this->actingAs($admin, 'admin')->withHeaders(['Accept' => 'application/json', 'Referer' => 'http://localhost'])->postJson('/api/queue/restart');

        $res->assertOk();
        $this->assertTrue((bool) $res->json('success'));
    }

    public function test_accept_language_weights_are_honoured_and_q_zero_is_refused(): void
    {
        $viewer = $this->appUser();
        $url = '/api/users/2147483000';
        $ar = __('errors.common.not_found', [], 'ar');
        $en = __('errors.common.not_found', [], 'en');

        // the later tag has the higher weight, and q=0 means "not acceptable"
        $this->assertSame($ar, $this->withHeaders($this->bearer($viewer) + ['Accept-Language' => 'en;q=0.3, ar;q=0.9'])->getJson($url)->json('message'));
        $this->assertSame($en, $this->withHeaders($this->bearer($viewer) + ['Accept-Language' => 'ar;q=0, en;q=0.5'])->getJson($url)->json('message'));
    }

    public function test_accept_language_with_only_a_q_zero_tag_answers_the_default_language(): void
    {
        $viewer = $this->appUser();
        $url = '/api/users/2147483000';
        $default = \App\Models\Language::defaultCode();
        $other = $default === 'ar' ? 'en' : 'ar';
        $this->assertNotSame(__('errors.common.not_found', [], $default), __('errors.common.not_found', [], $other), 'the two languages word the error differently');

        foreach ([$other . ';q=0', $other . ';q=0.0', $other . '; q = 0'] as $header) {
            $this->assertSame(
                __('errors.common.not_found', [], $default),
                $this->withHeaders($this->bearer($viewer) + ['Accept-Language' => $header])->getJson($url)->json('message'),
                "'{$header}' alone means not acceptable: the default language answers"
            );
        }
    }

    public function test_an_error_worded_by_the_handler_follows_accept_language_too(): void
    {
        $ar = __('errors.common.not_found', [], 'ar');
        $en = __('errors.common.not_found', [], 'en');
        $this->assertNotSame($ar, $en);

        $this->assertSame($ar, $this->withHeaders(['Accept-Language' => 'ar'])->getJson('/api/no-such-route-here')->json('message'));
        $this->assertSame($en, $this->withHeaders(['Accept-Language' => 'ar', 'X-localization' => 'en'])->getJson('/api/no-such-route-here')->json('message'));
    }

    public function test_the_cache_varies_by_both_language_headers(): void
    {
        $viewer = $this->appUser();

        $res = $this->withHeaders($this->bearer($viewer))->getJson('/api/user-app-setting');

        $res->assertOk();
        $this->assertNotEmpty($res->headers->get('ETag'), 'the route is behind the http cache');
        $vary = strtolower((string) $res->headers->get('Vary'));
        $this->assertStringContainsString('x-localization', $vary);
        $this->assertStringContainsString('accept-language', $vary);
    }

    // 12: an empty push token does not erase the stored one

    public function test_an_empty_notification_id_keeps_the_stored_push_token(): void
    {
        $user = $this->appUser(['notification_id' => 'fcm-token-kept-' . bin2hex(random_bytes(4))]);
        $kept = $user->notification_id;

        foreach (['', null] as $empty) {
            $this->withHeaders($this->bearer($user))->postJson('/api/profile/update', ['name' => 'Kept Name', 'notification_id' => $empty])->assertOk();
            $this->assertSame($kept, User::find($user->id)->notification_id, 'notification_id=' . var_export($empty, true) . ' wiped the token');
        }

        $this->withHeaders($this->bearer($user))->postJson('/api/profile/update', ['notification_id' => 'fcm-token-new'])->assertOk();
        $this->assertSame('fcm-token-new', User::find($user->id)->notification_id);
    }

    // 14: a user that is not there

    public function test_a_missing_user_is_404_with_a_translated_text(): void
    {
        $viewer = $this->appUser();

        $res = $this->withHeaders($this->bearer($viewer) + ['X-localization' => 'ar'])->getJson('/api/users/2147483000');

        $res->assertStatus(404);
        $this->assertSame(__('errors.common.not_found', [], 'ar'), $res->json('message'));
        $this->assertStringNotContainsString('founded', (string) $res->getContent());
    }

    // language: X-localization wins, Accept-Language works alone

    public function test_accept_language_sets_the_language_and_x_localization_wins(): void
    {
        $viewer = $this->appUser();
        $url = '/api/users/2147483000';
        $ar = __('errors.common.not_found', [], 'ar');
        $en = __('errors.common.not_found', [], 'en');
        $this->assertNotSame($ar, $en);

        $this->assertSame($ar, $this->withHeaders($this->bearer($viewer) + ['Accept-Language' => 'ar'])->getJson($url)->json('message'));
        $this->assertSame($ar, $this->withHeaders($this->bearer($viewer) + ['Accept-Language' => 'fr;q=0.9, ar-EG;q=0.8, en;q=0.1'])->getJson($url)->json('message'));
        $this->assertSame($en, $this->withHeaders($this->bearer($viewer) + ['Accept-Language' => 'ar', 'X-localization' => 'en'])->getJson($url)->json('message'));
        $this->assertSame($ar, $this->withHeaders($this->bearer($viewer) + ['Accept-Language' => 'en', 'X-localization' => 'ar'])->getJson($url)->json('message'));
    }

    // 15: keys-values is always an object

    public function test_keys_values_answers_an_object_when_no_key_is_found(): void
    {
        $user = $this->appUser();

        $res = $this->withHeaders($this->bearer($user))->postJson('/api/config/keys-values', ['keys' => ['no_such_public_key']]);

        $res->assertOk();
        $this->assertStringContainsString('"data":{}', (string) $res->getContent());
    }

    // 17: search without a word

    public function test_user_search_without_a_word_answers_an_empty_page(): void
    {
        $user = $this->appUser();
        $this->appUser(['name' => null]);

        foreach (['/api/search/users', '/api/search/users?search=', '/api/search/users?search=%20'] as $url) {
            $res = $this->withHeaders($this->bearer($user))->getJson($url);
            $res->assertOk();
            $this->assertSame([], $res->json('data'), $url);
        }
    }

    // the routes themselves

    public function test_no_route_of_the_api_that_writes_answers_a_get(): void
    {
        foreach (Route::getRoutes() as $route) {
            if (in_array($route->uri(), ['api/account/delete', 'api/search/clean_search_history'], true)) {
                $this->assertNotContains('GET', $route->methods(), $route->uri());
            }
        }
    }
}
