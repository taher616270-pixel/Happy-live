<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature\Support;

use Modules\Wallet\Support\ProfitSources\ProfitSource;
use Modules\Wallet\Support\ProfitSources\ProfitSources;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** GX2: the profit-logging command walks the registered profit sources and knows none of the tables by name. */
final class ProfitSourcesTest extends TestCase
{
    private function fresh(): ProfitSources
    {
        $sources = new ProfitSources();
        $this->app->instance(ProfitSources::class, $sources);

        return $sources;
    }

    public function test_the_command_reads_every_registered_source_once(): void
    {
        $sources = $this->fresh();
        $a = new SpySource('spy_a');
        $b = new SpySource('spy_b');
        $sources->register($a);
        $sources->register($b);

        Artisan::call('log:app-profit-coins');

        $this->assertSame([[null, null]], $a->calls);
        $this->assertSame([[null, null]], $b->calls);
    }

    public function test_without_sources_the_command_runs_and_reads_nothing(): void
    {
        $this->fresh();

        $this->assertSame(0, Artisan::call('log:app-profit-coins'));
    }

    public function test_a_source_with_rows_is_walked_without_error(): void
    {
        $sources = $this->fresh();
        $sources->register(new SpySource('spy_rows', [
            (object) ['id' => 1, 'user_id' => 999999, 'app_profit_coins' => 5, 'created_at' => '2026-01-01 00:00:00', 'itemName' => 'x'],
        ]));

        $this->assertSame(0, Artisan::call('log:app-profit-coins'));
    }

    public function test_registering_the_same_table_twice_keeps_the_last_one(): void
    {
        $sources = new ProfitSources();
        $first = new SpySource('same');
        $second = new SpySource('same');
        $sources->register($first);
        $sources->register($second);

        $this->assertSame([$second], $sources->all());
    }

    public function test_the_container_hands_out_one_registry(): void
    {
        $this->assertSame(app(ProfitSources::class), app(ProfitSources::class));
    }

    public function test_the_log_rows_carry_the_sources_type_sub_type_and_the_rows_values(): void
    {
        $source = new SpySource('spy_t', [], 'my_type', 'my_sub');
        $rows = collect([
            (object) ['id' => 1, 'user_id' => 999991, 'app_profit_coins' => 5, 'created_at' => '2026-01-02 00:00:00', 'itemName' => 'rose'],
            (object) ['id' => 2, 'user_id' => 999992, 'app_profit_coins' => 7, 'created_at' => '2026-01-09 00:00:00', 'itemName' => ''],
        ]);

        $logs = (new \Modules\Wallet\Console\LogAppProfitCoinsCommand())->buildLogs($source, $rows);

        $this->assertCount(2, $logs);
        $this->assertSame([999991, 'my_type', 'my_sub', -5, 'rose'], [$logs[0]['user_id'], $logs[0]['type'], $logs[0]['sub_type'], $logs[0]['amount'], $logs[0]['item_name']]);
        $this->assertSame([999992, 'my_type', 'my_sub', -7, ''], [$logs[1]['user_id'], $logs[1]['type'], $logs[1]['sub_type'], $logs[1]['amount'], $logs[1]['item_name']]);
        $this->assertSame(['2026-01-02 00:00:00', '2026-01-09 00:00:00'], [$logs[0]['from_date'], $logs[0]['to_date']], 'the range of the whole batch');
        $this->assertEquals(5, $logs[0]['amount_before'], 'no such user: balance 0 plus the profit');
    }

    public function test_the_command_does_not_name_a_feature_table(): void
    {
        $src = file_get_contents(base_path('Modules/Wallet/Console/LogAppProfitCoinsCommand.php'));
        foreach (['GiftLog', 'UserLuckyGift', 'CoinGameUser', 'gift_logs', 'user_lucky_gifts', 'coin_game_users'] as $name) {
            $this->assertStringNotContainsString($name, $src, "the base command names {$name}");
        }
    }
}

final class SpySource implements ProfitSource
{
    /** @var list<array{0: ?CarbonInterface, 1: ?CarbonInterface}> */
    public array $calls = [];

    /** @param list<object> $rows */
    public function __construct(private readonly string $table, private readonly array $rows = [], private readonly string $type = 'spy', private readonly string $subType = '')
    {
    }

    public function table(): string
    {
        return $this->table;
    }

    public function connection(): ?string
    {
        return null;
    }

    public function userColumn(): string
    {
        return 'user_id';
    }

    public function type(): string
    {
        return $this->type;
    }

    public function subType(): string
    {
        return $this->subType !== '' ? $this->subType : $this->table;
    }

    public function rows(?CarbonInterface $from, ?CarbonInterface $to): iterable
    {
        $this->calls[] = [$from, $to];

        return $this->rows;
    }
}
