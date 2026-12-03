<?php

declare(strict_types=1);

namespace Modules\Gifts\Tests\Feature;

use Modules\Gifts\Services\UpdateUserWhenSendGift;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/**
 * Owner rule: coins sent become diamonds - a receiver in an agency gets TARGET diamonds, a receiver with no agency gets USER diamonds
 * (users.exchange_diamonds). The agency is what decides, not the kind of account.
 *
 * The single gift (update(): feeds, private gifts) also required type_user = 0 for the user diamonds, while the gifts sent at a place and the lucky gifts
 * (updateUsers()) asked for agency_id = 0 only: a receiver of another kind with no agency (a shipping agent, an admin, a host whose agency
 * is gone) got user diamonds at a place and target diamonds in a feed for the very same coins. Both paths run on real rows here.
 */
final class GiftDiamondRuleBothPathsTest extends TestCase
{
    use DatabaseTransactions;
    use \Modules\Gifts\Tests\Support\FakesLevelsAward;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    private function receiver(int $typeUser, int $agencyId): User
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update([
            'type_user' => $typeUser, 'agency_id' => $agencyId, 'exchange_diamonds' => 100, 'total_diamond_received' => 0,
        ]);

        return User::find($user->id);
    }

    private function receiverWithNullAgency(int $typeUser): User
    {
        $user = $this->receiver($typeUser, 0);
        DB::table('users')->where('id', $user->id)->update(['agency_id' => null]);

        return User::find($user->id);
    }

    private function exchange(User $user): int
    {
        return (int) DB::table('users')->where('id', $user->id)->value('exchange_diamonds');
    }

    /** @return array<string, array{0:int,1:int,2:int}> type_user, agency_id, expected user diamonds added */
    public static function receivers(): array
    {
        return [
            'an ordinary user, no agency' => [0, 0, 50],
            'an ordinary user in an agency' => [0, 7, 0],
            'a host in an agency' => [1, 7, 0],
            'a host whose agency is gone' => [1, 0, 50],
            'a host agent with no agency' => [2, 0, 50],
            'a shipping agent' => [3, 0, 50],
            'a shipping + host agent with no agency' => [4, 0, 50],
            'an admin account' => [5, 0, 50],
            'an admin in an agency' => [5, 7, 0],
        ];
    }

    /** @dataProvider receivers */
    public function test_the_single_gift_path_follows_the_agency_only(int $typeUser, int $agencyId, int $added): void
    {
        $user = $this->receiver($typeUser, $agencyId);

        (new UpdateUserWhenSendGift())->update(50, $user, 'k-' . uniqid());

        $this->assertSame(100 + $added, $this->exchange($user));
        $this->assertSame(50, (int) DB::table('users')->where('id', $user->id)->value('total_diamond_received'));
    }

    /** @dataProvider receivers */
    public function test_the_batch_path_follows_the_agency_only(int $typeUser, int $agencyId, int $added): void
    {
        $user = $this->receiver($typeUser, $agencyId);

        (new UpdateUserWhenSendGift())->updateUsers(50, [$user->id], null, 'k-' . uniqid());

        $this->assertSame(100 + $added, $this->exchange($user));
    }

    public function test_both_paths_agree_for_every_kind_of_receiver(): void
    {
        foreach (self::receivers() as $label => [$typeUser, $agencyId]) {
            $single = $this->receiver($typeUser, $agencyId);
            $batch = $this->receiver($typeUser, $agencyId);

            (new UpdateUserWhenSendGift())->update(50, $single, 'k-' . uniqid());
            (new UpdateUserWhenSendGift())->updateUsers(50, [$batch->id], null, 'k-' . uniqid());

            $this->assertSame($this->exchange($batch), $this->exchange($single), $label);
        }
    }

    /**
     * PINNED AS IT IS TODAY: `agency_id = 0` is not true for a NULL agency_id, so a receiver whose agency_id is NULL is booked as a
     * TARGET receiver (no user diamonds) on both paths, whatever their type_user. The clients hold no such row (measured), so this is a
     * pin, not a decision: changing it (COALESCE / OR IS NULL) is a deliberate rule change that has to change this test with it.
     */
    public function test_a_null_agency_id_is_booked_as_target_diamonds_on_both_paths_today(): void
    {
        foreach ([0, 1, 3] as $typeUser) {
            $single = $this->receiverWithNullAgency($typeUser);
            $batch = $this->receiverWithNullAgency($typeUser);

            (new UpdateUserWhenSendGift())->update(50, $single, 'k-' . uniqid());
            (new UpdateUserWhenSendGift())->updateUsers(50, [$batch->id], null, 'k-' . uniqid());

            $this->assertSame(100, $this->exchange($single), "single gift, type_user {$typeUser}, NULL agency");
            $this->assertSame(100, $this->exchange($batch), "batch gift, type_user {$typeUser}, NULL agency");
        }
    }
}
