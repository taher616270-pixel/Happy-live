<?php

declare(strict_types=1);

namespace Modules\Wallet\Tests\Feature\Settlement;

use App\Features\FeatureRemover;
use App\Features\RemovalChecks;
use Illuminate\Support\Facades\DB;
use Modules\Wallet\Settlement\AccountBalanceReader;
use Modules\Wallet\Settlement\FeatureSettlement;
use Modules\Wallet\Settlement\SettlementHooks;
use Modules\Wallet\Settlement\SettlementRefused;
use Tests\TestCase;

/**
 * The wallet's removal check (moved from the base's feature:remove test with the settlement itself): a feature that
 * declares ledger accounts is removed only after a recorded freeze and while every account still reads zero.
 */
final class SettlementRemovalTest extends TestCase
{
    private string $root;

    /** @var string[] */
    private array $switches = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/wallet-settlement-' . bin2hex(random_bytes(5));
        mkdir($this->root . '/Modules', 0777, true);
        file_put_contents($this->root . '/modules_statuses.json', '{}');
    }

    protected function tearDown(): void
    {
        DB::table('app_features')->whereIn('slug', $this->switches)->delete();
        DB::table('feature_settlements')->where('slug', 'like', 'jr%')->delete();
        SettlementHooks::register();
        $this->rm($this->root);
        parent::tearDown();
    }

    private function rm(string $p): void
    {
        if (is_dir($p)) {
            foreach (scandir($p) as $f) {
                if ($f !== '.' && $f !== '..') {
                    $this->rm($p . '/' . $f);
                }
            }
            @rmdir($p);
        } elseif (is_file($p)) {
            @unlink($p);
        }
    }

    /** @param array<string,int|null> $balances */
    private function remover(array $balances): FeatureRemover
    {
        RemovalChecks::register('wallet', function (string $slug, array $manifest) use ($balances): array {
            return ['blockers' => (new FeatureSettlement($this->reader($balances)))->removalBlockers($slug, $manifest)];
        });

        return new FeatureRemover($this->root . '/Modules', $this->root . '/modules_statuses.json');
    }

    /** @param array<string,int|null> $balances */
    private function reader(array $balances): AccountBalanceReader
    {
        return new class($balances) implements AccountBalanceReader {
            /** @param array<string,int|null> $b */
            public function __construct(public array $b)
            {
            }

            public function balance(string $accountId): ?int
            {
                return $this->b[$accountId] ?? null;
            }
        };
    }

    private function installed(string $dir, string $slug, array $extra = []): void
    {
        mkdir($this->root . "/Modules/{$dir}", 0777, true);
        $manifest = array_merge([
            'contract' => '2.1', 'slug' => $slug, 'kind' => 'feature', 'version' => '1.0.0',
            'name' => ['key' => "{$slug}::feature.name"], 'description' => ['key' => "{$slug}::feature.description"],
        ], $extra);
        file_put_contents($this->root . "/Modules/{$dir}/feature.json", json_encode($manifest));
        $statuses = json_decode(file_get_contents($this->root . '/modules_statuses.json'), true);
        $statuses[$dir] = true;
        file_put_contents($this->root . '/modules_statuses.json', json_encode($statuses));
        $this->switches[] = $slug;
        DB::table('app_features')->insertOrIgnore(['name' => $slug, 'slug' => $slug, 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function statuses(): array
    {
        return json_decode(file_get_contents($this->root . '/modules_statuses.json'), true);
    }

    public function test_ledger_accounts_need_a_recorded_freeze_and_still_zero_balances(): void
    {
        $ledger = ['slots' => ['ledger_accounts' => [['id' => 'pool.jrcards.prize']]]];
        $this->installed('Cards', 'jrcards', $ledger);

        // 1. never frozen: refused, whatever the balance says
        $plan = $this->remover(['pool.jrcards.prize' => 0])->plan('jrcards');
        $this->assertStringContainsString('feature:settle-and-freeze jrcards --apply', implode("\n", $plan['errors']));

        // 2. the freeze itself refuses a balance (would_change) and an unreadable one
        $m = ['slots' => $ledger['slots']];
        foreach ([['pool.jrcards.prize' => 700], []] as $bal) {
            try {
                (new FeatureSettlement($this->reader($bal)))->freeze('jrcards', $m, 'test');
                $this->fail('a freeze over money or over an unknown balance must be refused');
            } catch (SettlementRefused $e) {
                $this->assertStringContainsString('would_change', $e->getMessage());
            }
            $this->assertFalse(DB::table('feature_settlements')->where('slug', 'jrcards')->exists());
        }

        // 3. zero balance: freeze is recorded, idempotent, and removal is allowed
        $zero = new FeatureSettlement($this->reader(['pool.jrcards.prize' => 0]));
        $this->assertTrue($zero->freeze('jrcards', $m, 'test')['created']);
        $this->assertFalse($zero->freeze('jrcards', $m, 'test')['created']);
        $this->assertSame(1, DB::table('feature_settlements')->where('slug', 'jrcards')->count());
        $this->assertSame([], $this->remover(['pool.jrcards.prize' => 0])->plan('jrcards')['errors']);

        // 4. money arrived AFTER the freeze: removal is blocked again
        $late = $this->remover(['pool.jrcards.prize' => 5])->plan('jrcards');
        $this->assertStringContainsString('holds 5 after the freeze', implode("\n", $late['errors']));

        // 5. a server that cannot read the balance never reads it as zero
        $blind = $this->remover([])->plan('jrcards');
        $this->assertStringContainsString('cannot be shown to be zero', implode("\n", $blind['errors']));

        $this->remover(['pool.jrcards.prize' => 0])->apply('jrcards', false);
        $this->assertFalse($this->statuses()['Cards']);
    }

    public function test_a_malformed_ledger_slot_is_a_refusal_not_no_accounts(): void
    {
        foreach ([[['id' => 'not-a-pool-id']], 'oops', [['name' => 'x']]] as $bad) {
            $this->assertTrue(FeatureSettlement::malformed(['slots' => ['ledger_accounts' => $bad]]));
        }
        $this->assertFalse(FeatureSettlement::malformed(['slots' => []]));
        $this->installed('Cards', 'jrcards', ['slots' => ['ledger_accounts' => [['id' => 'pool.jrcards.prize'], ['oops' => true]]]]);

        $plan = $this->remover(['pool.jrcards.prize' => 0])->plan('jrcards');

        $this->assertNotSame([], $plan['errors']);
        $this->assertStringContainsString('malformed', implode("\n", $plan['errors']));
    }
}
