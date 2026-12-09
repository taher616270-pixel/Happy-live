<?php

declare(strict_types=1);

namespace Modules\AgencyApp\Tests\Feature\Ranking;

use App\Support\FeatureCalls;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\AgencyApp\Providers\AgencyAppServiceProvider;
use Modules\AgencyApp\Support\AgencyRewardBoard;
use Modules\RankingReward\Console\DailyRankingRewardCommand;
use Modules\RankingReward\Entities\RankingRange;
use Modules\RankingReward\Entities\RankingType;
use Modules\RankingReward\Support\RewardBoards;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * The Agency board of the ranking prizes is this feature's (owner 2026-11-24: the agency prizes are the ranking's, paid by the one prize engine, with no
 * copy of their own): it registers it, it ranks the agencies by the gifts they received in the period like the agency board of the ranking does, and the
 * prize of an agency is paid to its owner and to nobody else.
 */
final class AgencyRewardBoardTest extends RegressionTestCase
{
    /** what the app this test runs on registered when it booted, read before setUp registers the board again */
    private bool $registeredAtBoot = false;

    /** @var array<int, float> user id => the coins the wallet port was asked to credit */
    private array $credits = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->registeredAtBoot = RewardBoards::board('agency') !== null;
        // the boards are static and the ranking's tests flush them: each test starts from this feature's board alone
        RewardBoards::flush();
        AgencyAppServiceProvider::registerRewardBoard();
        // the coin prizes are paid through the wallet's port: answered here, so the run is the same with the wallet feature on or off on this server
        $this->credits = [];
        FeatureCalls::register('wallet.credit_coins', 'wallet', function ($user, $amount, ...$rest) {
            $id = (int) (is_object($user) ? $user->id : $user);
            $this->credits[$id] = ($this->credits[$id] ?? 0.0) + (float) $amount;

            return 1;
        });
    }

    protected function tearDown(): void
    {
        RewardBoards::flush();
        parent::tearDown();
    }

    private function agency(?int $ownerId, ?int $id = null): int
    {
        $row = ['type' => 1, 'owner_id' => 0, 'status' => 1, 'name' => 'AB-' . uniqid(), 'app_owner_id' => $ownerId, 'created_at' => now(), 'updated_at' => now()];

        return $id === null ? (int) DB::table('agencies')->insertGetId($row) : (DB::table('agencies')->insert($row + ['id' => $id]) ? $id : 0);
    }

    private function gift(int $agencyId, float $price, string $at): void
    {
        DB::table('gift_logs')->insert([
            'type' => 2, 'giftId' => 1, 'giftName' => 'AB', 'giftNum' => 1, 'giftPrice' => $price, 'roomowner_id' => 0, 'sender_id' => 1,
            'receiver_id' => 1, 'agency_id' => $agencyId, 'is_play' => 2, 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /** @return list<array{user_id: ?int, exp: float}> the rows of the board for March 2026, narrowed to the given agencies' owners (and the places nobody is paid for) */
    private function board(): array
    {
        $rows = (RewardBoards::board('agency'))(Carbon::parse('2026-03-01 00:00:00'), Carbon::parse('2026-03-31 23:59:59'));

        return $rows->map(fn ($r) => $r->getAttributes())->all();
    }

    private function owner(): int
    {
        return (int) $this->makeUser(['coin_balance' => 0, 'notification_id' => null])->id;
    }

    public function test_the_provider_registers_the_agency_tab_and_its_name(): void
    {
        $this->assertTrue($this->registeredAtBoot, 'the app registered the agency board when it booted');
        $this->assertContains('agency', RewardBoards::types());
        $this->assertArrayHasKey('agency', RewardBoards::names());
        $this->assertInstanceOf(AgencyRewardBoard::class, (new \ReflectionFunction(RewardBoards::board('agency')))->getClosureThis());
    }

    public function test_a_server_without_the_ranking_prizes_registers_nothing_and_does_not_fail(): void
    {
        RewardBoards::flush();

        AgencyAppServiceProvider::registerRewardBoard('Modules\\RankingReward\\Support\\NoRewardBoardsOnThisServer');

        $this->assertNull(RewardBoards::board('agency'));
        $this->assertNotContains('agency', RewardBoards::types());
    }

    public function test_the_board_is_the_gifts_of_the_period_best_first_and_names_the_owner(): void
    {
        [$a, $b] = [$this->owner(), $this->owner()];
        $small = $this->agency($a);
        $big = $this->agency($b);
        $this->gift($small, 10, '2026-03-05 10:00:00');
        $this->gift($big, 30, '2026-03-06 10:00:00');
        $this->gift($big, 5, '2026-03-07 10:00:00');
        $this->gift($small, 999, '2026-04-02 10:00:00'); // after the period
        $this->gift($small, 999, '2026-02-27 10:00:00'); // before it

        $rows = array_values(array_filter($this->board(), fn ($r) => in_array($r['user_id'], [$a, $b], true)));

        $this->assertSame([['user_id' => $b, 'exp' => 35.0], ['user_id' => $a, 'exp' => 10.0]], $rows);
    }

    public function test_a_row_names_the_owner_only_never_the_agency(): void
    {
        $owner = $this->owner();
        $agency = $this->agency($owner);
        $this->gift($agency, 50, '2026-03-05 10:00:00');

        $row = collect($this->board())->firstWhere('user_id', $owner);

        // the payout reads `<type>_id` before `user_id`: an `agency_id` here would be paid to the user whose id is the agency's
        $this->assertSame(['user_id', 'exp'], array_keys($row));
    }

    public function test_a_tie_is_ordered_like_the_ranking_board_the_agency_id_as_text_descending(): void
    {
        // ids where the text order and the number order disagree: "99..9" is above "100..0" as text, below it as a number
        $digits = strlen((string) (int) DB::table('agencies')->max('id')) + 1;
        $nines = (int) str_repeat('9', $digits);
        [$a, $b] = [$this->owner(), $this->owner()];
        $this->agency($a, $nines);
        $this->agency($b, $nines + 1);
        $this->gift($nines + 1, 40, '2026-03-05 10:00:00');
        $this->gift($nines, 40, '2026-03-05 11:00:00');

        $rows = array_values(array_filter($this->board(), fn ($r) => in_array($r['user_id'], [$a, $b], true)));

        $this->assertSame([$a, $b], array_column($rows, 'user_id'));
    }

    public function test_a_deleted_agency_and_an_agency_with_nothing_are_left_out(): void
    {
        [$a, $b, $c] = [$this->owner(), $this->owner(), $this->owner()];
        $kept = $this->agency($a);
        $deleted = $this->agency($b);
        $zero = $this->agency($c);
        $this->gift($kept, 10, '2026-03-05 10:00:00');
        $this->gift($deleted, 90, '2026-03-05 10:00:00');
        $this->gift($zero, 0, '2026-03-05 10:00:00');
        DB::table('agencies')->where('id', $deleted)->update(['deleted_at' => now()]);

        $owners = array_column($this->board(), 'user_id');

        $this->assertContains($a, $owners, 'control');
        $this->assertNotContains($b, $owners);
        $this->assertNotContains($c, $owners);
    }

    public function test_an_agency_with_no_owner_keeps_its_place_and_names_nobody(): void
    {
        // an owner id no user has (the user was deleted); no row is deleted here, the agencies table may hold a key to users
        $gone = (int) DB::table('users')->max('id') + 100000;
        $after = $this->owner();
        $ownerless = $this->agency(null);
        $ownerGone = $this->agency($gone);
        $third = $this->agency($after);
        // far above anything else in the window, so these three are the first places of the board
        $this->gift($ownerless, 900000003, '2026-03-05 10:00:00');
        $this->gift($ownerGone, 900000002, '2026-03-05 10:00:00');
        $this->gift($third, 900000001, '2026-03-05 10:00:00');

        $top = array_slice($this->board(), 0, 3);

        $this->assertSame([null, null, $after], array_column($top, 'user_id'));
    }

    public function test_the_payout_pays_the_prize_of_a_place_to_the_owner_of_the_agency_there_and_not_to_its_members(): void
    {
        Queue::fake();
        [$first, $second, $member] = [$this->owner(), $this->owner(), $this->owner()];
        $ownerless = $this->agency(null);
        $one = $this->agency($first);
        $two = $this->agency($second);
        DB::table('users')->where('id', $member)->update(['agency_id' => $one]);
        $y = Carbon::yesterday()->setTime(12, 0)->toDateTimeString();
        $this->gift($ownerless, 900000003, $y);
        $this->gift($one, 900000002, $y);
        $this->gift($two, 900000001, $y);

        $type = RankingType::create(['type' => 'agency', 'schedule' => 'daily']);
        foreach ([[1, 1, 700], [2, 2, 300], [3, 3, 100]] as [$min, $max, $coins]) {
            $range = RankingRange::create(['ranking_type_id' => $type->id, 'min' => $min, 'max' => $max]);
            DB::table('ranking_rewards')->insert(['ranking_range_id' => $range->id, 'target_type' => 'coins', 'target' => (string) $coins, 'expire_days' => null, 'created_at' => now(), 'updated_at' => now()]);
        }

        $command = new DailyRankingRewardCommand();
        $command->applyRanges($command->getRankingList($type), $type->load('ranges.rewards'));

        $this->assertSame([$first => 300.0, $second => 100.0], $this->credits, 'the second place pays its owner the second prize: the first place is held by the agency with no owner, which nobody is paid for; a member of the agency is paid nothing (the owner shares from his bag if he wants)');
        $this->assertArrayNotHasKey($member, $this->credits);
        $this->assertSame(0, DB::table('winner_rankings')->where('type', 'agency')->whereNotIn('winner_id', [$first, $second])->count());
    }
}
