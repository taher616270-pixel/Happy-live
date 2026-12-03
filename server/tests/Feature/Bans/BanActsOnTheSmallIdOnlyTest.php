<?php

namespace Tests\Feature\Bans;

use Closure;
use App\Models\User;
use App\Services\BanGuard;
use App\Support\UserExtensions;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use ReflectionProperty;
use Tests\Concerns\AppliesPanelBans;
use Tests\TestCase;

/**
 * Owner rule 11-05: a shown number (the public number, a worn one) is a look on a name; everything that acts runs on the small ID.
 * The shape: user A wears the number N, user B's small ID is N. The search by what the person typed (searchByUid) finds both, A first
 * (a feature that lets people wear a number widens it exactly like this); a ban typed with N must land on B only, and the guard that
 * turns a number into an id must not hand back A.
 */
class BanActsOnTheSmallIdOnlyTest extends TestCase
{
    use AppliesPanelBans;
    use DatabaseTransactions;

    private ?Closure $savedScope = null;

    private User $wearer;

    private User $holder;

    private string $number;

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        Cache::flush();
        Queue::fake();

        $this->wearer = $this->appUser();
        $this->number = (string) ($this->wearer->id + 1000);
        $this->holder = $this->appUser(['id' => (int) $this->number]);

        $this->savedScope = UserExtensions::scopeFor('searchByUid');
        $wearerId = $this->wearer->id;
        $number = $this->number;
        UserExtensions::scope('searchByUid', fn (Builder $q, $typed) => $q->where(
            fn (Builder $any) => $any->where('users.id', (int) $typed)->when((string) $typed === $number, fn (Builder $worn) => $worn->orWhere('users.id', $wearerId))
        ), 'test');
    }

    protected function tearDown(): void
    {
        $scopes = new ReflectionProperty(UserExtensions::class, 'scopes');
        $all = $scopes->getValue();
        if ($this->savedScope === null) {
            unset($all['searchByUid']);
        } else {
            $all['searchByUid']['fn'] = $this->savedScope;
        }
        $scopes->setValue(null, $all);
        parent::tearDown();
    }

    private function bansOf(User $user): int
    {
        return DB::table('bans')->where('user_id', $user->id)->count();
    }

    public function test_the_precondition_the_typed_number_finds_the_wearer_first(): void
    {
        $this->assertSame([$this->wearer->id, $this->holder->id], User::query()->searchByUid($this->number)->orderBy('users.id')->pluck('users.id')->all());
    }

    public function test_a_ban_typed_with_a_number_bans_the_account_whose_small_id_it_is_and_nobody_else(): void
    {
        $this->applyPanelBan($this->holder, ['uid' => $this->number, 'duration' => 'permanent', 'restrictions' => [$this->testRestriction()]]);

        $this->assertSame(1, $this->bansOf($this->holder));
        $this->assertSame(0, $this->bansOf($this->wearer), 'the one who only wears the number was banned');
    }

    public function test_a_typed_text_that_is_not_an_id_bans_nobody(): void
    {
        $response = $this->applyPanelBan($this->holder, ['uid' => $this->number . 'x', 'duration' => 'permanent', 'restrictions' => [$this->testRestriction()]]);

        $this->assertSame(0, $this->bansOf($this->holder) + $this->bansOf($this->wearer));
        $this->assertNotNull($response);
    }

    public function test_the_guard_turns_a_stored_number_into_the_id_that_holds_it_not_the_one_that_wears_it(): void
    {
        $this->applyPanelBan($this->wearer, ['uid' => (string) $this->wearer->id, 'duration' => 'permanent', 'type' => ['normal']]);
        Cache::flush();

        $this->assertFalse(app(BanGuard::class)->accountBanned($this->number), 'B (small ID = N) was reported banned because A wears N and is banned');
        // the guard reads a number in the column this server shows people by (the ID, or the public number when that add-on is on): the wearer's own number finds the wearer, the holder's finds the holder
        $this->assertTrue(app(BanGuard::class)->accountBanned(\App\Support\Identity\UserNumber::of($this->wearer)));
        $this->assertFalse(app(BanGuard::class)->accountBanned(\App\Support\Identity\UserNumber::of($this->holder)), 'B was reported banned because A, who wears the number N, is banned');
    }
}
