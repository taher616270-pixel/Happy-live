<?php

namespace Modules\GamesUtd\Tests\Feature\Studio;

use App\Models\AdminNotification;
use App\Models\AppFeature;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\GamesUtd\Entities\StudioFlow;
use Modules\GamesUtd\Services\Studio\StudioOutcome;
use Modules\GamesUtd\Services\Studio\StudioWallet;

/** What the two classes of these tests share. */
trait PlaysInAStudio
{
    use \Modules\GamesUtd\Tests\Support\PlantsGamesNotifications;

    /** The studio-wide limits are out of the way here; the tests of the whole studio set their own. */
    private const CAPS = [
        'max_single_win' => 1_000_000, 'max_net_win_per_day' => 3_000_000, 'rate_per_minute' => 120, 'win_without_bet_minutes' => 10,
        'studio_hold_hour' => 1_000_000_000_000, 'studio_block_hour' => 1_000_000_000_000, 'studio_hold_day' => 1_000_000_000_000, 'studio_block_day' => 1_000_000_000_000,
    ];

    /** A studio number no other test writes to, so its totals start from nothing. */
    private const STUDIO = 41;

    /** @var int[] */
    private array $userIds = [];

    private int $nextSession = 7_000_000;

    private ?int $gamesWas = null;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->plantGamesNotifications();
        $this->gamesWas = AppFeature::query()->where('slug', 'games')->value('status');
        $this->switchGames(true);
    }

    protected function tearDown(): void
    {
        if ($this->gamesWas !== null) {
            $this->switchGames($this->gamesWas === 1);
        }
        if ($this->userIds) {
            DB::table('f_games_utd__wave_flows')->whereIn('user_id', $this->userIds)->delete();
            DB::table('user_coin_logs')->whereIn('user_id', $this->userIds)->delete();
            DB::table('users')->whereIn('id', $this->userIds)->delete();
        }
        Cache::flush();
        parent::tearDown();
    }

    private function switchGames(bool $open): void
    {
        AppFeature::query()->updateOrCreate(['slug' => 'games'], ['status' => $open ? 1 : 0, 'name' => 'games']);
        Cache::forget('app_feature_status_games');
        \App\Support\FeatureSwitch::flush();
    }

    private function player(int $coins = 1000): User
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['coin_balance' => $coins]);
        $this->userIds[] = $u->id;

        return $u;
    }

    private function newSession(): int
    {
        return ++$this->nextSession;
    }

    private function submit(User $u, int $session, mixed $amount, mixed $type, array $caps = [], int $studio = 2): StudioOutcome
    {
        return app(StudioWallet::class)->submit($studio, $u->id, $session, $amount, $type, $caps + self::CAPS, '1.2.3.4');
    }

    private function balance(User $u): int
    {
        return (int) DB::table('users')->where('id', $u->id)->value('coin_balance');
    }

    private function flows(User $u)
    {
        return StudioFlow::where('user_id', $u->id)->orderBy('id')->get();
    }

    private function bells(User $u): int
    {
        return AdminNotification::where('type', 'games_utd_studio')->latest('id')->take(30)->get()->filter(fn ($n) => (int) ($n->data['user_id'] ?? 0) === $u->id)->count();
    }

    /** @return array{0:list<StudioOutcome>,1:list<User>} A wins 800 (paid), B wins 800 (half is over), C wins 50 (all over), each after a bet of 100 */
    private function threePlayersWin(array $caps): array
    {
        $out = [];
        $players = [];
        foreach ([800, 800, 50] as $win) {
            $u = $this->player(1000);
            $s = $this->newSession();
            $this->submit($u, $s, 100, 1, $caps, self::STUDIO);
            $out[] = $this->submit($u, $s, $win, 2, $caps, self::STUDIO);
            $players[] = $u;
        }

        return [$out, $players];
    }
}
