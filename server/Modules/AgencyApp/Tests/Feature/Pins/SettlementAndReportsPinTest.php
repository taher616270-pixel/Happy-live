<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Pins;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\AgencyApp\Entities\MonthlyDiamondReceive;
use Modules\AgencyApp\Entities\Target;
use Modules\AgencyApp\Entities\TargetGeneration;
use Modules\AgencyApp\Jobs\ProcessTargetDiamonds;
use Modules\AgencyApp\Services\Earnings\HostEarningsService;
use Modules\AgencyApp\Tests\AgencyRegressionTestCase;
use Modules\AgencyApp\Tests\Concerns\BuildsHostWithTargetsWorld;
use Modules\AgencyApp\Tests\Concerns\ComparesToAPin;

/**
 * The agencies split, the condition Salim set before cards 7 and 8 (11-17): what the money code writes and what the agency's reports answer,
 * pinned before HostEarningsService and AgencyService are split.
 *   engine_monthly       the sweep (calculateTarget) on two hosts of one agency: their open window rows, the agency's month rows, user_target
 *   engine_daily         the same sweep on a daily period, on the gift ledger of the day
 *   confirm              ProcessTargetDiamonds on the level reached: the row it closes and the counter it consumes
 *   settler              AgencySettler on an emptied agency: what it gives up, its wallet and its coins after
 *   agency_reports       GET agency-total-reports (AgencyService::agencyReport) and GET agency-data (dataAgency), by the owner
 * One world on 2026-10-15 12:00 UTC: a monthly ladder 100,000 / $70 and 200,000 / $150 (agency $7 / $15, no hours or days asked); host A made
 * 150,000 this month, host B 210,000.
 */
final class SettlementAndReportsPinTest extends AgencyRegressionTestCase
{
    use BuildsHostWithTargetsWorld;
    use ComparesToAPin;

    private array $world;

    private User $second;

    /** @var array<int, Target> */
    private array $levels = [];

    /** @var array<int, string> */
    private array $tokens = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach (['targets', 'target_generations', 'user_target_earnings', 'agency_target_earnings', 'user_target', 'monthly_diamond_receives', 'gift_logs', 'agency_wallets'] as $table) {
            if (! Schema::hasTable($table)) {
                $this->markTestSkipped("required table {$table} missing");
            }
        }
        Carbon::setTestNow(Carbon::create(2026, 10, 15, 12, 0, 0, 'UTC'));
        $this->setPeriod('monthly');
        // the rows record the coin's price (Adam's P3 11-18), not the old target rate: the coin at 1,000, the old key at something else
        foreach (['timezone' => 'UTC', 'agency_target_diamonds_per_usd' => '412.5', 'hours_days' => '2'] as $key => $value) {
            $this->setting($key, $value);
        }
        $this->app->instance(\App\Contracts\CoinRate::class, new class implements \App\Contracts\CoinRate {
            public function current(): int
            {
                return 1000;
            }
        });
        Cache::flush();
        Cache::forever('host_agency', 1);

        $this->world = $this->buildHostWithTargetsWorld(974331);
        $generation = TargetGeneration::startNew([
            ['diamonds' => 100000, 'usd' => 70, 'host_usd' => 70, 'agency_usd' => 7, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
            ['diamonds' => 200000, 'usd' => 150, 'host_usd' => 150, 'agency_usd' => 15, 'bd_usd' => 0, 'hours' => 0, 'days' => 0],
        ], Carbon::create(2026, 1, 1));
        $this->levels = Target::where('generation_id', $generation->id)->orderBy('diamonds')->get()->all();

        $agency = (int) $this->world['agency']->id;
        $this->second = User::factory()->create(['agency_id' => $agency, 'type_user' => 1, 'name' => 'QA Pinned Host B']);
        DB::table('agency_join_requests')->insert(['user_id' => $this->second->id, 'agency_id' => $agency, 'status' => 1, 'created_at' => '2026-10-02 09:00:00', 'updated_at' => '2026-10-02 09:00:00']);
        DB::table('users_joined_agencies')->insert(['agency_id' => $agency, 'user_id' => $this->second->id, 'type' => 2, 'join_date' => '2026-10-02', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('users')->where('id', $this->world['host']->id)->update(['name' => 'QA Pinned Host A']);
        DB::table('users')->where('id', $this->world['owner']->id)->update(['name' => 'QA Pinned Owner']);
        foreach ([[$this->world['host'], 150000], [$this->second, 210000]] as [$host, $made]) {
            MonthlyDiamondReceive::updateOrCreate(['user_id' => $host->id, 'agency_id' => $agency, 'month' => 10, 'year' => 2026], ['monthly_diamond_received' => $made]);
            DB::table('gift_logs')->insert([
                'type' => 2, 'giftId' => 1, 'giftName' => 'QA', 'giftNum' => 1, 'giftPrice' => $made, 'roomowner_id' => 0, 'sender_id' => 0,
                'receiver_id' => $host->id, 'agency_id' => $agency, 'is_play' => 2, 'created_at' => '2026-10-10 15:00:00', 'updated_at' => '2026-10-10 15:00:00',
            ]);
        }
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Cache::flush();
        parent::tearDown();
    }

    private function setting(string $key, string $value): void
    {
        DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'created_at' => now(), 'updated_at' => now()]);
        \App\Helpers\Common::forgetSettingCaches($key);
    }

    private function setPeriod(string $period): void
    {
        $this->setting('agency_target_period', $period);
        Cache::flush();
        Cache::forever('host_agency', 1);
    }

    /** @return array<int|string, string> */
    private function ids(): array
    {
        $ids = [
            $this->world['host']->id => '{hostA.id}', (string) $this->world['host']->uid => '{hostA.uid}',
            $this->second->id => '{hostB.id}', (string) $this->second->uid => '{hostB.uid}',
            $this->world['owner']->id => '{owner.id}', (string) $this->world['owner']->uid => '{owner.uid}',
            $this->world['agency']->id => '{agency.id}',
        ];
        // a person's avatar by his part in the world: its URL may carry his id, which is not the same on two databases
        foreach (['hostA' => $this->world['host'], 'hostB' => $this->second, 'owner' => $this->world['owner']] as $part => $person) {
            $avatar = (string) \App\Support\Avatar::of($person->fresh());
            if ($avatar !== '') {
                $ids[$avatar] = '{avatar.' . $part . '}';
            }
        }

        return $ids;
    }

    private function sweep(): void
    {
        foreach ([$this->world['host'], $this->second] as $host) {
            Cache::flush();
            Cache::forever('host_agency', 1);
            (new HostEarningsService($host->fresh(), month: 10, year: 2026))->calculateTarget(10, 2026);
        }
    }

    /** the rows the engine and the confirmation write, without ids and times, in a fixed order */
    private function rows(): array
    {
        $hosts = [$this->world['host']->id, $this->second->id];
        // a level's id is named only where it is a level (target_id): ids of two tables can be the same number
        $levelOf = [];
        foreach ($this->levels as $i => $level) {
            $levelOf[(int) $level->id] = '{level' . ($i + 1) . '.id}';
        }
        $drop = function ($row) use ($levelOf) {
            $row = array_diff_key((array) $row, array_flip(['id', 'created_at', 'updated_at', 'deleted_at']));
            if (isset($row['target_id']) && isset($levelOf[(int) $row['target_id']])) {
                $row['target_id'] = $levelOf[(int) $row['target_id']];
            }
            // a row's columns by name: their order is the table's (a migration that re-adds a column moves it), not the engine's output
            ksort($row, SORT_STRING);

            return $row;
        };
        $byHost = fn (string $table, string $column) => array_merge(...array_map(
            fn (int $id) => DB::table($table)->where($column, $id)->orderBy('id')->get()->map($drop)->all(),
            $hosts
        ));

        return [
            'user_target_earnings' => $byHost('user_target_earnings', 'user_id'),
            'user_target' => $byHost('user_target', 'user_id'),
            'agency_target_earnings' => DB::table('agency_target_earnings')->where('agency_id', $this->world['agency']->id)->orderBy('id')->get()->map($drop)->all(),
            'monthly_diamond_receives' => $byHost('monthly_diamond_receives', 'user_id'),
        ];
    }

    private function as(User $user): self
    {
        $token = $this->tokens[$user->id] ??= $user->createToken('pin')->plainTextToken;
        Cache::forget('latest_token_id_' . $user->id);

        return $this->withHeader('Authorization', 'Bearer ' . $token);
    }

    public function test_the_monthly_sweep_writes_exactly_these_rows(): void
    {
        $this->sweep();

        $this->assertMatchesPin('engine_monthly', $this->rows(), $this->ids());
    }

    /**
     * Adam's P3 (11-19): with no coin price the salary row freezes no rate - the column stays NULL (a later pass may still record one),
     * never 0.0, and the amounts are paid as without it (they are the level's).
     */
    public function test_with_no_coin_price_the_row_records_no_rate(): void
    {
        $this->app->instance(\App\Contracts\CoinRate::class, new class implements \App\Contracts\CoinRate {
            public function current(): int
            {
                throw new \App\Exceptions\CoinRateUnavailable('no coin price');
            }
        });

        $this->sweep();

        $rows = DB::table('user_target_earnings')->whereIn('user_id', [$this->world['host']->id, $this->second->id])->get();
        $this->assertNotEmpty($rows, 'the sweep wrote the rows');
        foreach ($rows as $row) {
            $this->assertNull($row->target_rate_diamonds_per_usd, 'no coin price: no rate, not 0');
            $this->assertNull($row->share_diamonds_percent, 'and no frozen split');
        }
        $paid = $rows->firstWhere('user_id', $this->world['host']->id);
        $this->assertSame(1, bccomp((string) $paid->earning_usd, '0', 4), 'the level still pays its amounts');
    }

    public function test_the_daily_sweep_writes_exactly_these_rows(): void
    {
        $this->setPeriod('daily');
        foreach ([[$this->world['host'], 120000], [$this->second, 40000]] as [$host, $made]) {
            DB::table('gift_logs')->insert([
                'type' => 2, 'giftId' => 1, 'giftName' => 'QA', 'giftNum' => 1, 'giftPrice' => $made, 'roomowner_id' => 0, 'sender_id' => 0,
                'receiver_id' => $host->id, 'agency_id' => $this->world['agency']->id, 'is_play' => 2, 'created_at' => '2026-10-15 09:00:00', 'updated_at' => '2026-10-15 09:00:00',
            ]);
        }

        $this->sweep();

        $this->assertMatchesPin('engine_daily', $this->rows(), $this->ids());
    }

    public function test_the_confirmation_of_the_level_reached_closes_and_consumes_exactly_this(): void
    {
        $this->sweep();
        foreach ($this->levels as $level) {
            (new ProcessTargetDiamonds($level))->handle();
        }

        $this->assertMatchesPin('confirm_levels', $this->rows(), $this->ids());
    }

    public function test_the_settler_of_an_emptied_agency_gives_up_exactly_this(): void
    {
        $agency = $this->insertAgency(['coins' => 5000]);
        $walletId = (int) DB::table('agency_wallets')->insertGetId(['agency_id' => $agency, 'balance' => '40.25', 'cut_amount' => '10.00', 'pending_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);

        // what the settler asks the wallet to record (the port in its place, as the deletion tests do: the agency's ledger account is the wallet's)
        $asked = [];
        $calls = new \ReflectionProperty(\App\Support\FeatureCalls::class, 'calls');
        $saved = $calls->getValue();
        $list = $saved;
        $list['wallet.record_forfeit'] = ['owner' => 'wallet', 'fn' => function (...$args) use (&$asked) {
            $asked[] = $args;

            return true;
        }];
        $calls->setValue(null, $list);
        try {
            $done = app(\Modules\AgencyApp\Services\Agencies\AgencySettler::class)($agency, 'admin:pin');
            $again = app(\Modules\AgencyApp\Services\Agencies\AgencySettler::class)($agency, 'admin:pin');
        } finally {
            $calls->setValue(null, $saved);
        }

        // the agency's id is the next free one (it differs between two databases): in the wallet's arguments it is a plain value and part of
        // the reason and the key, so it is named there by text
        array_walk_recursive($asked, function (&$value) use ($agency) {
            $value = (string) $value === (string) $agency ? '{agency.id}' : (is_string($value) ? str_replace((string) $agency, '{agency.id}', $value) : $value);
        });
        $this->assertMatchesPin('settler', [
            'wallet_asked' => $asked,
            'given_up' => $done,
            'wallet' => (array) DB::table('agency_wallets')->where('agency_id', $agency)->first(['balance', 'cut_amount', 'pending_amount']),
            'wallet_logs' => DB::table('agency_wallet_logs')->where('agency_id', $agency)->orderBy('id')->get()
                ->map(fn ($r) => array_diff_key((array) $r, array_flip(['id', 'agency_id', 'created_at', 'updated_at', 'user_id', 'target_id'])))->all(),
            'coins' => (int) DB::table('agencies')->where('id', $agency)->value('coins'),
            'second_run' => $again,
        ], [$agency => '{agency.id}', $walletId => '{wallet.id}']);
    }

    public function test_the_owners_two_agency_reports_answer_exactly_this(): void
    {
        $this->sweep();
        $agency = $this->world['agency']->id;

        $total = $this->as($this->world['owner'])->getJson('/api/agency-total-reports?agency_id=' . $agency);
        $total->assertOk();
        $data = $this->as($this->world['owner'])->getJson('/api/agency-data');
        $data->assertOk();

        $this->assertMatchesPin('agency_reports', ['agency_total_reports' => $total->json(), 'agency_data' => $data->json()], $this->ids());
    }
}
