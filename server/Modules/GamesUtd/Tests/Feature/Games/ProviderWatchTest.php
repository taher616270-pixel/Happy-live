<?php

namespace Modules\GamesUtd\Tests\Feature\Games;

use App\Models\Admin;
use App\Models\AdminNotification;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\GameProviderSetting;
use Modules\GamesUtd\Http\Middleware\VerifyLeaderCCMiddleWare;
use Modules\GamesUtd\Support\ProviderFields;
use Modules\GamesUtd\Tests\Support\PlantsGamesNotifications;
use Tests\Concerns\ProvisionsAdminRbac;
use Tests\TestCase;

/**
 * The admins are told about a make-up order with no bet or above the limit, and about a signed call from an address
 * outside the saved list. The call is answered and the win is paid exactly as without it. These tests use no class or
 * constant that is newer than the rule, so they also run on the code before it.
 */
class ProviderWatchTest extends TestCase
{
    use DatabaseTransactions;
    use PlantsGamesNotifications;
    use ProvisionsAdminRbac;

    private const KEY = 'qa-provider-key';
    private const STUDIO_IP = '203.0.113.9';
    private const OTHER_IP = '198.51.100.7';
    private const ADMIN_IP = '198.51.100.5';

    private int $after = 0;

    protected function setUp(): void
    {
        parent::setUp();
        $this->plantGamesNotifications();
        $this->forget();
        GameProviderSetting::updateOrCreate(['provider_code' => 'utd'], ['provider_name' => 'UTD Game', 'app_key' => self::KEY, 'is_active' => true]);
        Cache::forget('game_provider_utd');
        $this->setting('games_utd_studio_addresses', '');
        $this->setting('games_utd_make_up_alert_limit', '0');
        $this->after = (int) AdminNotification::max('id');
        $this->fromIp(self::STUDIO_IP);
    }

    protected function tearDown(): void
    {
        $this->forget();
        Cache::forget('game_provider_utd');
        parent::tearDown();
        Cache::forget('all_configs');
    }

    private function forget(): void
    {
        foreach (['make_up', 'other_address'] as $kind) {
            Cache::forget('games_utd:watch_alerts:' . $kind);
        }
        foreach ([self::STUDIO_IP, self::OTHER_IP, '198.51.101.1'] as $ip) {
            Cache::forget('games_utd:other_address:' . hash('sha256', $ip));
        }
    }

    private function setting(string $name, string $value): void
    {
        DB::table('configs')->updateOrInsert(['name' => $name], ['value' => $value]);
        Cache::forget('all_configs');
    }

    private function fromIp(string $ip): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => $ip]);
    }

    private function player(int $coins = 1000): User
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coins]);

        return $u;
    }

    private function change(User $u, string $order, int $type, int $coin, string $round)
    {
        $token = 'qa-token-' . $u->id;
        Cache::put(VerifyLeaderCCMiddleWare::tokenCacheKey($token), $u->id, 60);
        $p = [
            'orderId' => $order, 'gameId' => '101', 'roundId' => $round, 'uid' => $u->id, 'coin' => $coin, 'type' => $type,
            'rewardType' => 1, 'token' => $token, 'winId' => '', ProviderFields::SESSION_REF => '9',
        ];
        $p['sign'] = md5($order . '101' . $round . $u->id . $coin . $type . '1' . $token . '9' . self::KEY);

        return $this->postJson('/api/leader-cc-game/change-balance', $p);
    }

    private function makeUp(User $u, string $order, int $coin, string $round, string $key = self::KEY)
    {
        $p = ['orderId' => $order, 'gameId' => '101', 'roundId' => $round, 'uid' => $u->id, 'coin' => $coin, 'rewardType' => 1, 'winId' => '', ProviderFields::SESSION_REF => ''];
        $p['sign'] = md5($order . '101' . $round . $u->id . $coin . '1' . $key);

        return $this->postJson('/api/leader-cc-game/make-up-orders', $p);
    }

    private function bells(): Collection
    {
        return AdminNotification::where('id', '>', $this->after)->where('type', 'games_utd_studio')->orderBy('id')->get();
    }

    /** @return list<string> */
    private function reasons(): array
    {
        return $this->bells()->map(fn ($b) => $b->data['reason'])->all();
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function admin(): Admin
    {
        $tag = 'qa-watch-' . uniqid();
        $id = DB::table('admin_users')->insertGetId(['email' => $tag, 'password' => bcrypt('x'), 'name' => $tag, 'type' => 'employee', 'created_at' => now(), 'updated_at' => now()]);
        $role = $this->adminRoleId($tag, ['name' => $tag]);
        DB::table('admin_role_users')->insert(['role_id' => $role, 'user_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
        $permission = DB::table('admin_permissions')->where('slug', 'edit-games')->value('id')
            ?: DB::table('admin_permissions')->insertGetId(['name' => 'edit-games', 'slug' => 'edit-games', 'http_method' => '', 'http_path' => '', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('admin_role_permissions')->insert(['role_id' => $role, 'permission_id' => $permission, 'created_at' => now(), 'updated_at' => now()]);

        return Admin::find($id);
    }

    private function saveCard(array $form)
    {
        $this->fromIp(self::ADMIN_IP);
        $r = $this->actingAs($this->admin(), 'admin')->post('/admin/game-provider-setting', $form + ['provider_code' => 'utd', 'provider_name' => 'UTD Game', 'active' => '1', 'redirect_to' => url('/admin')]);
        Cache::forget('all_configs');

        return $r;
    }

    private function savedAddresses(): string
    {
        return (string) DB::table('configs')->where('name', 'games_utd_studio_addresses')->value('value');
    }

    public function test_a_make_up_order_with_no_bet_is_paid_and_told_to_the_admins(): void
    {
        $u = $this->player();

        $this->makeUp($u, 'pw-nobet', 250, 'round-none')->assertExactJson(['errorCode' => 0, 'errorMsg' => 'success', 'data' => ['coin' => 1250]]);

        $this->assertSame(1250, $this->balance($u));
        $bells = $this->bells();
        $this->assertCount(1, $bells, 'nobody was told about a make-up order with no bet');
        $this->assertSame('make_up_no_bet', $bells[0]->data['reason']);
        $this->assertSame($u->id, $bells[0]->data['user_id']);
        $this->assertStringContainsString('250', $bells[0]->message);
        $this->assertStringContainsString('pw-nobet', $bells[0]->message);
        $this->assertDoesNotMatchRegularExpression('/:[a-z]/', $bells[0]->message, 'a word of the text was not filled');
    }

    public function test_a_make_up_order_with_its_bet_is_silent(): void
    {
        $u = $this->player();
        $this->change($u, 'pw-bet', 1, 100, 'round-a')->assertJsonPath('errorCode', 0);

        $this->makeUp($u, 'pw-win', 200, 'round-a')->assertJsonPath('data.coin', 1100);

        $this->assertSame([], $this->reasons());
    }

    public function test_a_make_up_order_sent_again_is_told_once_and_paid_once(): void
    {
        $u = $this->player();

        $this->makeUp($u, 'pw-again', 10, 'round-none');
        $this->makeUp($u, 'pw-again', 10, 'round-none')->assertJsonPath('errorCode', 0)->assertJsonPath('data.coin', 1010);

        $this->assertSame(1010, $this->balance($u));
        $this->assertSame(['make_up_no_bet'], $this->reasons());
    }

    public function test_a_make_up_order_above_the_limit_is_paid_and_told_and_one_at_the_limit_is_silent(): void
    {
        $this->setting('games_utd_make_up_alert_limit', '500');
        $u = $this->player();
        $this->change($u, 'pw-b1', 1, 100, 'round-l');

        $this->makeUp($u, 'pw-at', 500, 'round-l')->assertJsonPath('data.coin', 1400);
        $this->assertSame([], $this->reasons());

        $this->makeUp($u, 'pw-over', 501, 'round-l')->assertJsonPath('data.coin', 1901);
        $this->makeUp($u, 'pw-both', 502, 'round-none')->assertJsonPath('data.coin', 2403);

        $this->assertSame(2403, $this->balance($u));
        $this->assertSame(['make_up_over_limit', 'make_up_no_bet_over_limit'], $this->reasons());
    }

    public function test_a_game_win_with_no_bet_is_not_told_it_is_only_marked_as_before(): void
    {
        $this->setting('games_utd_make_up_alert_limit', '1');
        $u = $this->player();

        $this->change($u, 'pw-game', 2, 300, 'round-none')->assertJsonPath('data.coins', 1300);

        $this->assertSame([], $this->reasons());
        $this->assertSame(0, (int) DB::table('f_games_utd__game_win_marks')->where('order_id', 'pw-game')->value('matched'));
    }

    public function test_many_make_up_orders_end_in_one_line_that_says_there_are_more(): void
    {
        $u = $this->player();

        for ($i = 0; $i < 24; $i++) {
            $this->makeUp($u, 'pw-many-' . $i, 1, 'round-none')->assertJsonPath('errorCode', 0);
        }

        $this->assertSame(1024, $this->balance($u), 'every order was paid');
        $this->assertSame(array_merge(array_fill(0, 20, 'make_up_no_bet'), ['make_up_many']), $this->reasons());
    }

    public function test_with_no_list_a_call_from_any_address_is_silent(): void
    {
        $u = $this->player();
        $this->fromIp(self::OTHER_IP);

        $this->change($u, 'pw-any', 1, 100, 'round-a')->assertJsonPath('data.coins', 900);

        $this->assertSame([], $this->reasons());
    }

    public function test_a_call_from_another_address_is_answered_and_paid_and_told_once(): void
    {
        $this->setting('games_utd_studio_addresses', self::STUDIO_IP . "\n203.0.113.64/26");
        $u = $this->player();

        $this->change($u, 'pw-in-1', 1, 100, 'round-a')->assertJsonPath('data.coins', 900);
        $this->fromIp('203.0.113.70');
        $this->change($u, 'pw-in-2', 1, 100, 'round-a')->assertJsonPath('data.coins', 800);
        $this->assertSame([], $this->reasons(), 'a listed address or range is not told');

        $this->fromIp(self::OTHER_IP);
        $this->change($u, 'pw-out-bet', 1, 100, 'round-a')->assertExactJson(['errorCode' => 0, 'errorMsg' => 'success', 'data' => ['coins' => 700]]);
        $this->change($u, 'pw-out-win', 2, 400, 'round-a')->assertExactJson(['errorCode' => 0, 'errorMsg' => 'success', 'data' => ['coins' => 1100]]);

        $this->assertSame(1100, $this->balance($u));
        $bells = $this->bells();
        $this->assertCount(1, $bells, 'one alert for one address');
        $this->assertSame('other_address', $bells[0]->data['reason']);
        $this->assertSame(self::OTHER_IP, $bells[0]->data['ip']);
        $this->assertStringContainsString(self::OTHER_IP, $bells[0]->message);
    }

    public function test_a_call_with_a_wrong_signature_is_refused_as_before_and_not_told(): void
    {
        $this->setting('games_utd_studio_addresses', self::STUDIO_IP);
        $u = $this->player();
        $this->fromIp(self::OTHER_IP);

        $this->makeUp($u, 'pw-wrong', 100, 'round-none', 'another-key')->assertJsonPath('errorCode', 10004);

        $this->assertSame(1000, $this->balance($u));
        $this->assertSame([], $this->reasons());
    }

    public function test_the_address_of_every_win_is_written_on_its_line(): void
    {
        $u = $this->player();
        $this->change($u, 'pw-ip-win', 2, 10, 'round-a');
        $this->fromIp(self::OTHER_IP);
        $this->makeUp($u, 'pw-ip-makeup', 10, 'round-a');

        $lines = DB::table('f_games_utd__game_win_marks')->where('user_id', $u->id)->get()->keyBy('order_id');
        $this->assertSame(self::STUDIO_IP, $lines['pw-ip-win']->source_ip ?? null);
        $this->assertSame(self::OTHER_IP, $lines['pw-ip-makeup']->source_ip ?? null);
    }

    public function test_an_alert_that_cannot_be_written_changes_neither_the_balance_nor_the_answer(): void
    {
        $this->setting('games_utd_studio_addresses', self::STUDIO_IP);
        $u = $this->player();
        $tried = 0;
        AdminNotification::creating(function () use (&$tried): void {
            $tried++;
            throw new \RuntimeException('no panel');
        });
        $this->fromIp(self::OTHER_IP);

        $this->makeUp($u, 'pw-broken', 250, 'round-none')->assertExactJson(['errorCode' => 0, 'errorMsg' => 'success', 'data' => ['coin' => 1250]]);

        $this->assertSame(2, $tried, 'both alerts were tried');
        $this->assertSame(1250, $this->balance($u));
        $this->assertSame(1, DB::table('coin_game_users')->where('order_id', 'pw-broken')->count());
    }

    public function test_a_watch_that_breaks_before_its_alert_changes_neither_the_balance_nor_the_answer(): void
    {
        $this->setting('games_utd_studio_addresses', self::STUDIO_IP);
        $u = $this->player();
        $broke = 0;
        // a read of the watch itself fails (here: the studio's number, read just before the alert), outside the notifier
        DB::listen(function () use (&$broke): void {
            foreach (debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $frame) {
                if (($frame['class'] ?? null) === \Modules\GamesUtd\Support\ProviderWatch::class && ($frame['function'] ?? null) === 'tell') {
                    $broke++;

                    throw new \RuntimeException('the watch cannot read');
                }
            }
        });
        $this->fromIp(self::OTHER_IP);

        $this->makeUp($u, 'pw-watch-broken', 250, 'round-none')->assertExactJson(['errorCode' => 0, 'errorMsg' => 'success', 'data' => ['coin' => 1250]]);

        $this->assertSame(2, $broke, 'both watches broke: the other address and the make-up order');
        $this->assertSame(1250, $this->balance($u));
        $this->assertSame(1, DB::table('coin_game_users')->where('order_id', 'pw-watch-broken')->count());
        $this->assertSame([], $this->reasons());
    }

    public function test_the_card_saves_the_list_and_shows_it(): void
    {
        $this->saveCard(['studio_addresses' => self::STUDIO_IP . "\r\n203.0.113.64/26\r\n" . self::STUDIO_IP])->assertSessionHasNoErrors();
        $this->assertSame(self::STUDIO_IP . "\n203.0.113.64/26", $this->savedAddresses());
        $this->assertStringContainsString('203.0.113.64/26', view('games_utd::admin.settings.game', ['errors' => new \Illuminate\Support\ViewErrorBag()])->render());

        $this->saveCard(['studio_addresses' => ''])->assertSessionHasNoErrors();
        $this->assertSame('', $this->savedAddresses(), 'an emptied list is saved as empty');
    }

    public function test_a_wrong_list_is_refused_and_nothing_of_the_card_is_saved(): void
    {
        foreach (['not-an-address', '10.0.0.1', '203.0.113.0/4', self::ADMIN_IP, '198.51.100.0/24'] as $wrong) {
            $this->saveCard(['studio_addresses' => $wrong, 'app_key' => 'a-new-key'])->assertSessionHasErrors('studio_addresses');
            $this->assertSame('', $this->savedAddresses(), $wrong);
            $this->assertSame(self::KEY, GameProviderSetting::where('provider_code', 'utd')->first()->app_key, $wrong);
        }
    }

    public function test_a_list_that_did_not_change_never_stops_the_switch(): void
    {
        $this->setting('games_utd_studio_addresses', self::ADMIN_IP);

        $this->saveCard(['studio_addresses' => self::ADMIN_IP, 'active' => '0'])->assertSessionHasNoErrors();

        $this->assertSame(0, (int) GameProviderSetting::where('provider_code', 'utd')->value('is_active'));
    }

    public function test_a_save_of_the_card_without_the_field_keeps_the_list(): void
    {
        $this->setting('games_utd_studio_addresses', self::STUDIO_IP);

        $this->saveCard([])->assertSessionHasNoErrors();

        $this->assertSame(self::STUDIO_IP, $this->savedAddresses());
    }

    public function test_every_alert_has_its_words_in_both_languages(): void
    {
        foreach (['make_up_no_bet', 'make_up_over_limit', 'make_up_no_bet_over_limit', 'make_up_many', 'other_address', 'other_address_many'] as $reason) {
            $key = 'games_utd::studio.alert_' . $reason;
            foreach (['en', 'ar'] as $language) {
                $this->assertNotSame($key, __($key, [], $language), $language . ' ' . $reason);
            }
            $this->assertNotSame(__($key, [], 'en'), __($key, [], 'ar'), $reason);
        }
    }
}
