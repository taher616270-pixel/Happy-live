<?php

namespace Modules\AgencyApp\Tests\Feature\Upgrade;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Nwidart\Modules\Facades\Module;
use Tests\TestCase;

/**
 * Owner 11-13: the old salary withdrawal system is removed with its code (Modules/SalaryWithdrawal). What a published app or an old panel link
 * still dials answers 404, or 410 for the few doors the withdrawal feature keeps to tell an old app to update; never a 500. The name stays
 * reserved, and none of its classes can be loaded. The four doors an old app dials to withdraw answer exactly 410, translated, and hold or
 * write nothing (Mariam's item of the 6a review: with the module still there two of them answered 422).
 */
final class OldSalaryWithdrawalIsGoneTest extends TestCase
{
    use DatabaseTransactions;

    /** the api doors of the add-on, under the old and the phase-4 prefix */
    private const API = [
        ['POST', 'salary-transaction/add-request'], ['GET', 'salary-transaction/get-requests'], ['POST', 'salary-transaction/action-request'],
        ['POST', 'salary-transaction/transfer-salary'], ['GET', 'salary-transaction/host-requests'], ['POST', 'salary-transaction/host-action'],
        ['POST', 'earning-withdrawal/add-request'], ['GET', 'earning-withdrawal/get-requests'], ['POST', 'earning-withdrawal/action-request'],
        ['POST', 'earning-withdrawal/transfer-earnings'], ['GET', 'earning-withdrawal/host-requests'], ['POST', 'earning-withdrawal/host-action'],
    ];

    /** the doors the withdrawal feature answers 410 ("update the app to withdraw"); the rest of the list has no route at all */
    private const GONE_410 = ['salary-transaction/add-request', 'earning-withdrawal/add-request'];

    /** its panel screens */
    private const PANEL = [
        ['GET', 'earning-withdrawal-requests'], ['GET', 'earning-withdrawal-requests/1'], ['DELETE', 'earning-withdrawal-requests/1'],
        ['GET', 'transaction-request-problem'], ['GET', 'salary-requests'], ['GET', 'withdrawal-settings'], ['POST', 'withdrawal-settings/save'],
        ['GET', 'withdraw-types'], ['GET', 'withdraw-types/create'], ['POST', 'withdraw-types'],
    ];

    /** the four doors an old app dials to withdraw: the wallet's two and the old salary request's two */
    private const OLD_APP_DOORS = [['POST', 'wallets/withdraw'], ['GET', 'wallets/withdraw-methods'], ['POST', 'salary-transaction/add-request'], ['POST', 'earning-withdrawal/add-request']];

    private function needsTheWithdrawalFeature(): void
    {
        if (! Module::has('Withdrawal') || ! Module::isEnabled('Withdrawal')) {
            $this->markTestSkipped('the withdrawal feature answers the old doors 410; it is not on here');
        }
    }

    public function test_the_apps_old_doors_answer_404_or_410_never_a_500(): void
    {
        $this->needsTheWithdrawalFeature();
        $user = User::query()->create(['name' => 'qa-old-salary', 'uid' => (string) random_int(10000000, 99999999), 'email' => uniqid('qa-old-salary-') . '@example.test']);
        // a real token: the 410 doors sit behind checkLatestToken, which answers 401 to actingAs (no token of the user)
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        foreach (self::API as [$method, $uri]) {
            app('auth')->forgetGuards();
            $status = $this->withHeader('Authorization', 'Bearer ' . $token)->json($method, '/api/' . $uri, ['amount' => 10, 'type' => 1])->getStatusCode();
            $this->assertSame(in_array($uri, self::GONE_410, true) ? 410 : 404, $status, "{$method} api/{$uri} answered {$status}");
        }
    }

    public function test_the_four_old_app_doors_answer_a_translated_410_and_hold_or_write_nothing(): void
    {
        $this->needsTheWithdrawalFeature();
        if (! Schema::hasTable('personal_access_tokens') || ! Schema::hasTable('users_wallets')) {
            $this->markTestSkipped('sanctum or the dollar wallet is not provisioned');
        }
        $user = User::query()->create(['name' => 'qa-old-app', 'uid' => (string) random_int(10000000, 99999999), 'email' => uniqid('qa-old-app-') . '@example.test']);
        DB::table('users_wallets')->insert(['user_id' => $user->id, 'balance' => 100, 'cut_amount' => 0, 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $token = $user->createToken('qa')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);
        $wallet = fn (): array => (array) DB::table('users_wallets')->where('user_id', $user->id)->first(['balance', 'cut_amount', 'pending_amount']);
        $tables = array_values(array_filter(['f_withdrawal__requests', 'wallet_logs', 'earning_withdrawal_requests', 'agent_earning_withdrawal_requests'], fn (string $t): bool => Schema::hasTable($t)));
        $rows = fn (): array => array_map(fn (string $t): int => DB::table($t)->count(), $tables);
        $walletBefore = $wallet();
        $rowsBefore = $rows();
        $body = ['amount' => 10, 'type' => 1, 'withdraw_type_id' => 1, 'method_id' => 1, 'source' => 'host'];

        $messages = [];
        foreach (['en', 'ar'] as $locale) {
            foreach (self::OLD_APP_DOORS as [$method, $uri]) {
                app('auth')->forgetGuards();
                $response = $this->withHeader('Authorization', 'Bearer ' . $token)->withHeader('Accept-Language', $locale)
                    ->json($method, '/api/' . $uri, $method === 'GET' ? [] : $body);
                $this->assertSame(410, $response->getStatusCode(), "{$method} api/{$uri} ({$locale}) answered {$response->getStatusCode()}");
                $this->assertFalse((bool) $response->json('success'), "{$method} api/{$uri}");
                $messages[$locale][] = (string) $response->json('message');
            }
        }

        foreach (['en', 'ar'] as $locale) {
            $this->assertSame(array_fill(0, 4, trans('withdrawal::api.old_app_update', [], $locale)), $messages[$locale], "the four say the same, in {$locale}");
        }
        $this->assertNotSame($messages['en'][0], $messages['ar'][0], 'translated, not a key or one language');
        $this->assertStringNotContainsString('withdrawal::', $messages['en'][0]);
        $this->assertSame($walletBefore, $wallet(), 'nothing is held or moved');
        $this->assertSame($rowsBefore, $rows(), 'no request, log or old row is written');
    }

    public function test_the_old_panel_screens_have_no_route(): void
    {
        $prefix = trim((string) config('admin.route.prefix'), '/');
        foreach (self::PANEL as [$method, $uri]) {
            $status = $this->call($method, '/' . $prefix . '/' . $uri)->getStatusCode();
            $this->assertSame(404, $status, "{$method} {$prefix}/{$uri} answered {$status}");
        }
    }

    public function test_no_class_of_the_add_on_is_left_and_its_name_stays_reserved(): void
    {
        $this->assertDirectoryDoesNotExist(base_path('Modules/SalaryWithdrawal'));
        foreach (['Providers\\SalaryWithdrawalServiceProvider', 'Contracts\\AgentEarningsSettlement', 'Traits\\HasAgencyTransferBalance', 'Entities\\EarningWithdrawalRequest'] as $class) {
            $this->assertFalse(class_exists('Modules\\SalaryWithdrawal\\' . $class) || interface_exists('Modules\\SalaryWithdrawal\\' . $class) || trait_exists('Modules\\SalaryWithdrawal\\' . $class), $class);
        }

        $reserved = json_decode((string) file_get_contents(base_path('app/Features/reserved-slugs.json')), true);
        $this->assertContains('salary_withdrawal', $reserved['slugs'], 'a removed name is never given to something else');
    }
}
