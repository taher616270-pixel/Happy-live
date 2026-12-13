<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Wallet;

use App\Models\User;
use Modules\Wallet\Services\Charges\CoinMovement;
use Modules\Wallet\Services\Charges\CoinMovementQuery;
use Modules\Wallet\Services\Charges\CoinMovementScope;
use Modules\Wallet\Services\Charges\CoinMovementSource;
use Modules\Wallet\Services\Charges\CoinMovementSources;
use App\Support\KnownRelations;
use Modules\AgencyApp\Support\SettingsNormalizers;
use Modules\Wallet\Support\DiamondStatisticsSources;
use Modules\Wallet\Support\WithdrawalSource;
use Modules\Wallet\Support\WithdrawalSources;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Tests\TestCase;

/**
 * M1 (wave 6): the seams the wallet/charge base now exposes instead of naming the agencies, gifts and moments features. Each
 * registry keeps the rules the other registries of the base keep: a name is registered once (another owner is a LogicException),
 * a name nobody registered is a feature that is not installed and answers "nothing", never "everything".
 */
final class M1RegistriesTest extends TestCase
{
    use \Modules\AgencyApp\Tests\Concerns\RestoresM1Registries;

    protected function tearDown(): void
    {
        $this->restoreM1Registries();
        parent::tearDown();
    }

    private function fakeSource(string $key): WithdrawalSource
    {
        return new class($key) implements WithdrawalSource {
            public function __construct(private string $key) {}

            public function key(): string
            {
                return $this->key;
            }

            public function requesterSourceId(User $user): ?int
            {
                return null;
            }

            public function reserve(int $sourceId, int|float|string $amount, int $withdrawalId): void {}

            public function settle(int $sourceId, int|float|string $amount, bool $approved, int $withdrawalId): void {}
        };
    }

    public function test_a_withdrawal_source_is_registered_once_and_an_unknown_one_is_refused_not_guessed(): void
    {
        WithdrawalSources::flush();

        $this->assertNull(WithdrawalSources::get('bd'));
        $this->expectException(\LogicException::class);
        try {
            WithdrawalSources::require('bd');
        } finally {
            WithdrawalSources::register($this->fakeSource('bd'), 'one');
            WithdrawalSources::register($this->fakeSource('bd'), 'one'); // the same owner again: quiet

            $this->assertNotNull(WithdrawalSources::get('bd'));
        }
    }

    public function test_a_second_owner_cannot_take_a_registered_withdrawal_source(): void
    {
        WithdrawalSources::flush();
        WithdrawalSources::register($this->fakeSource('agency'), 'one');

        $this->expectException(\LogicException::class);
        WithdrawalSources::register($this->fakeSource('agency'), 'two');
    }

    public function test_the_agencies_feature_registers_both_withdrawal_sources(): void
    {
        $this->assertSame(['agency' => 'agencies', 'bd' => 'bd'], WithdrawalSources::registered());
    }

    public function test_a_diamond_statistics_tab_nobody_registered_answers_an_empty_page_with_total_zero(): void
    {
        DiamondStatisticsSources::flush();

        $page = DiamondStatisticsSources::page(90, 5, null, null, 10, 1);

        $this->assertSame(0, $page['total']);
        $this->assertSame('{"data":[]}', $page['list']->toResponse(request())->getContent());
    }

    public function test_a_diamond_statistics_tab_matches_loosely_like_the_switch_it_replaces_and_is_owned_once(): void
    {
        DiamondStatisticsSources::flush();
        DiamondStatisticsSources::register(91, 'gifts', fn ($u, $s, $e, $p, $pg) => ['total' => 42, 'list' => 'two:' . $u . ':' . var_export($p, true)]);

        $this->assertSame(['total' => 42, 'list' => 'two:7:NULL'], DiamondStatisticsSources::page('91', 7, null, null, null, null), 'the request sends "91" and no page size');
        $this->assertSame(0, DiamondStatisticsSources::page('92', 7, null, null, 10, 1)['total']);
        $this->assertSame(0, DiamondStatisticsSources::page('abc', 7, null, null, 10, 1)['total']);

        \Illuminate\Support\Facades\Log::spy();
        DiamondStatisticsSources::register(91, 'moments', fn () => []);

        $this->assertSame(['gifts', 'moments'], DiamondStatisticsSources::conflicts()[91] ?? null, 'a second feature on the tab is a conflict (nobody serves it), never an exception');
        $this->assertSame(0, DiamondStatisticsSources::page('91', 7, null, null, 10, 1)['total']);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('error')->once();
    }

    public function test_the_real_tabs_are_registered_by_their_features(): void
    {
        $this->assertSame([1 => 'voice_rooms', 2 => 'voice_rooms', 3 => 'moments'], DiamondStatisticsSources::registered());
    }

    public function test_settings_normalizers_rewrite_only_the_keys_the_request_carries(): void
    {
        SettingsNormalizers::flush();
        SettingsNormalizers::register('qa_period', 'qa', fn ($v) => $v === 'daily' ? 'daily' : 'monthly');

        $bad = Request::create('/x', 'POST', ['qa_period' => 'hourly', 'other' => 'keep']);
        SettingsNormalizers::apply($bad);
        $this->assertSame('monthly', $bad->input('qa_period'));
        $this->assertSame('keep', $bad->input('other'));

        $none = Request::create('/x', 'POST', ['other' => 'keep']);
        SettingsNormalizers::apply($none);
        $this->assertFalse($none->has('qa_period'), 'a key the request does not carry stays absent');

        $this->expectException(\LogicException::class);
        SettingsNormalizers::register('qa_period', 'someone-else', fn ($v) => $v);
    }

    public function test_the_agency_target_period_is_normalised_through_the_registry_exactly_as_before(): void
    {
        $key = \Modules\AgencyApp\Services\Earnings\AgencyTargetPeriod::SETTING_KEY;
        $req = Request::create('/x', 'POST', [$key => 'every-other-tuesday']);

        SettingsNormalizers::apply($req);

        $this->assertSame(\Modules\AgencyApp\Support\TargetPeriod::MONTHLY, $req->input($key));
        $this->assertSame(
            \Modules\AgencyApp\Support\TargetPeriod::normalize('weekly', \Modules\AgencyApp\Support\TargetPeriod::MONTHLY),
            tap(Request::create('/x', 'POST', [$key => 'weekly']), fn ($r) => SettingsNormalizers::apply($r))->input($key)
        );
    }

    public function test_known_relations_keeps_the_ones_the_model_has_in_both_list_shapes(): void
    {
        $closure = fn () => 1;
        $kept = KnownRelations::of(\Modules\Wallet\Entities\WalletLog::class, ['wallet', 'no_such_feature_relation', 'user' => $closure, 'phantom' => $closure, 'user.profile', 'ghost.deeper']);

        $this->assertSame(['wallet', 'user' => $closure, 'user.profile'], $kept);
    }

    public function test_the_coin_movement_feed_merges_every_registered_source_newest_first_and_a_tie_keeps_registration_order(): void
    {
        CoinMovementSources::flush();
        $at = Carbon::parse('2026-03-10 10:00:00');
        $mk = fn (string $source, int $id, Carbon $when) => new CoinMovement($source, $id, 't', 'a', 'b', 1, $when);

        CoinMovementSources::register('first', new class($mk, $at) implements CoinMovementSource {
            public function __construct(private $mk, private Carbon $at) {}

            public function fetch(CoinMovementScope $scope, array $filters): Collection
            {
                return collect([($this->mk)('first', 1, $this->at), ($this->mk)('first', 2, $this->at->copy()->subDay())]);
            }
        }, 'qa');
        CoinMovementSources::register('second', new class($mk, $at) implements CoinMovementSource {
            public function __construct(private $mk, private Carbon $at) {}

            public function fetch(CoinMovementScope $scope, array $filters): Collection
            {
                return collect([($this->mk)('second', 3, $this->at), ($this->mk)('second', 4, $this->at->copy()->addDay())]);
            }
        }, 'qa');

        $scope = new CoinMovementScope([1], [], [], []);
        $rows = (new CoinMovementQuery())->fetch($scope);

        $this->assertSame([4, 1, 3, 2], $rows->map(fn ($m) => $m->sourceId)->all());
    }

    public function test_an_empty_scope_asks_no_source(): void
    {
        CoinMovementSources::flush();
        CoinMovementSources::register('boom', new class implements CoinMovementSource {
            public function fetch(CoinMovementScope $scope, array $filters): Collection
            {
                throw new \LogicException('an empty scope must not reach a source');
            }
        }, 'qa');

        $this->assertCount(0, (new CoinMovementQuery())->fetch(new CoinMovementScope([], [], [], [])));
    }
}
