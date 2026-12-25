<?php

namespace Modules\VoiceRooms\Tests\Feature\Regression;

use Tests\Feature\Regression\RegressionTestCase;
use Modules\VoiceRooms\Helpers\RoomHelper;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Modules\Mall\Models\Ware;
use App\Observers\UserObserver;
use App\Domain\Repositories\UserRepository;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;

/**
 * Guards for the identifier-bomb batch:
 *
 *  §1  user uid generation must avoid users.uid AND wares.value (type=25) —
 *      a new user may never receive a number that is sold as a special id.
 *  §5  room numid generation is centralized and collision-checked.
 *  §6  coin credit/debit by PK must hit that exact PK even when another user's
 *      public uid equals the same digits (the old searchUser-first resolution
 *      debited the wrong wallet).
 *  §7  room search by owner resolves with an exact uid match (LIKE '12%'
 *      previously surfaced rooms of owners 120..129).
 *  §9  an EXPIRED special_id is not searchable on the agent recharge screen
 *      (filterUserNew) — the number may already belong to someone else.
 */
#[Group('needs:Mall')]
#[Group('needs:SpecialId')]
class IdentifierCollisionGuardTest extends RegressionTestCase
{
    use \Modules\VoiceRooms\Tests\Support\RequiresFeatures;
    /**
     * Fixed uid pair for the prefix-search trap: the decoy's id starts with the
     * owner's. Constants, not derived from AUTO_INCREMENT — see the comment in
     * test_room_search_uid_is_exact_not_prefix for why that matters.
     */
    private const SEARCH_OWNER_UID = 811;
    private const SEARCH_DECOY_UID = 8117;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireFeatures('Mall', 'SpecialId');

        foreach (['wares', 'rooms', 'packs'] as $t) {
            if (!Schema::hasTable($t)) {
                $this->fail("required table `{$t}` missing in the test DB.");
            }
        }
    }

    // ── §1 uid generation ────────────────────────────────────────────

    public function test_generated_uid_avoids_existing_users_and_special_id_wares(): void
    {
        // Occupy a slice of the pool both ways and assert 200 draws never land
        // on either. Collision-freedom is probabilistic per draw, but a taken
        // value being returned even once is a hard failure of the guard loop.
        $existingUser = $this->makeUser();
        $wareValue = (string) random_int(1000000, 9999999);
        DB::table('wares')->insert([
            'type' => 25, 'get_type' => 4, 'value' => $wareValue,
            'enable' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $forbidden = [$existingUser->uid, $wareValue];

        for ($i = 0; $i < 200; $i++) {
            $userUid = \Modules\Profile\Uid\Services\UidGenerator::generate();
            $this->assertNotNull($userUid, 'generator must find a free uid in a near-empty pool');
            $this->assertNotContains($userUid, $forbidden, 'generated uid collided with a taken number');
        }
    }

    public function test_created_user_gets_server_generated_unique_uid(): void
    {
        $a = $this->makeUser();
        $b = $this->makeUser();

        $this->assertNotNull($a->uid);
        $this->assertMatchesRegularExpression('/^\d{7,8}$/', $a->uid);
        $this->assertNotSame($a->uid, $b->uid);
    }

    public function test_uid_generator_returns_null_when_range_exhausted(): void
    {
        // Freeze a tiny range fully occupied by an existing user: every draw
        // must collide and the generator must give up with null (the caller
        // then widens the range) instead of looping forever or returning a
        // taken number.
        $user = $this->makeUser();
        $n = (int) $user->uid;

        $this->assertNull(\Modules\Profile\Uid\Services\UidGenerator::generate($n, $n, 5));
    }

    // ── §6 coin mutation by PK ────────────────────────────────────────

    public function test_decrement_by_id_hits_the_pk_user_not_the_uid_twin(): void
    {
        $repo = new \Modules\Wallet\Repositories\UserCoinsRepository();

        // one user's public uid equals the other's PRIMARY KEY: the payer is found by his key and nobody else is charged
        $payer = $this->makeUser(['coin_balance' => 1000]);
        $victim = $this->makeUser(['coin_balance' => 1000]);
        DB::table('users')->where('id', $victim->id)->update(['uid' => (string) $payer->id]);

        $repo->decrementCoinsById($payer->id, 300);

        $this->assertSame(700, (int) DB::table('users')->where('id', $payer->id)->value('coin_balance'), 'payer must be debited');
        $this->assertSame(1000, (int) DB::table('users')->where('id', $victim->id)->value('coin_balance'), 'uid-twin must stay untouched');
    }

    // ── §7 room search exact uid ──────────────────────────────────────

    public function test_room_search_uid_is_exact_not_prefix(): void
    {
        $owner = $this->makeUser();
        DB::table('users')->where('id', $owner->id)->update(['status' => 1]);

        // Rebuild the trap: a decoy owner whose id STARTS WITH the searched
        // owner's id (12 vs 127). The old LIKE '{$id}%' surfaced the decoy's
        // room as belonging to the searched owner. Insert the decoy with an
        // explicit id (cloning the owner row keeps NOT NULL columns happy).
        //
        // The pair is a FIXED constant, never derived from the factory id.
        // Deriving it as ($owner->id . '7') appended a digit to an id that
        // already came from the shared table's AUTO_INCREMENT, so every suite
        // run multiplied the watermark by ten (501 -> 5017 -> 50187 -> ...).
        // InnoDB never rolls AUTO_INCREMENT back, so within a few runs it blew
        // past 2^31 and unrelated tests started dying on the int columns that
        // still reference users.id. A constant pair keeps the prefix property
        // and leaves the watermark where it was.
        $ownerUid = self::SEARCH_OWNER_UID;
        $decoyUid = self::SEARCH_DECOY_UID;

        $ownerRow = (array) DB::table('users')->where('id', $owner->id)->first();
        $ownerRow['id'] = $ownerUid;
        $ownerRow['uid'] = (string) random_int(10000000, 99999999);
        // the unique sign-in columns are cleared where the row has them: phone is the phone sign-in add-on's (login_phone), not the base's
        foreach (['email', 'phone', 'firebase_uid'] as $signIn) {
            if (array_key_exists($signIn, $ownerRow)) {
                $ownerRow[$signIn] = null;
            }
        }
        DB::table('users')->insert($ownerRow);
        $owner = User::findOrFail($ownerUid);

        $decoyRow = (array) DB::table('users')->where('id', $ownerUid)->first();
        $decoyRow['id'] = $decoyUid;
        $decoyRow['uid'] = (string) random_int(10000000, 99999999);
        // the unique sign-in columns are cleared where the row has them: phone is the phone sign-in add-on's (login_phone), not the base's
        foreach (['email', 'phone', 'firebase_uid'] as $signIn) {
            if (array_key_exists($signIn, $decoyRow)) {
                $decoyRow[$signIn] = null;
            }
        }
        DB::table('users')->insert($decoyRow);

        $roomA = $this->insertRoom($owner->id);
        $roomB = $this->insertRoom($decoyUid);

        $result = app(\Modules\VoiceRooms\Support\Rooms\RoomDirectory::class)
            ->searchRoomsV2($owner->id, $owner->uid, []);

        $ids = collect($result)->pluck('id');
        $this->assertTrue($ids->contains($roomA), 'own room must be found');
        $this->assertFalse($ids->contains($roomB), 'prefix-uid decoy room must NOT be surfaced');
    }

    // ── §5 numid generation ───────────────────────────────────────────

    public function test_generated_numid_is_unique_against_existing_rooms(): void
    {
        $owner = $this->makeUser();
        $roomId = $this->insertRoom($owner->id);
        $taken = DB::table('rooms')->where('id', $roomId)->value('numid');

        for ($i = 0; $i < 100; $i++) {
            $numid = RoomHelper::generateUniqueNumid();
            $this->assertMatchesRegularExpression('/^\d{7,8}$/', $numid);
            $this->assertNotSame($taken, $numid);
        }
    }

    // ── §9 expired special id hidden from agent recharge search ──────

    public function test_expired_special_id_not_found_in_agent_recharge_search(): void
    {
        $repo = new \Modules\Wallet\Repositories\UserCoinsRepository();
        $holder = $this->makeUser();

        $specialValue = (string) random_int(1000000, 9999999);
        // the number is a row of the special id feature held by the user, its clock past (the pack and ware rows of the old store are gone);
        // the user_special_ids row (what he wore last) stays on him after it ended
        $wareId = DB::table('f_special_id__numbers')->insertGetId([
            'value' => $specialValue, 'enable' => 1, 'for_sale' => 0, 'holder_user_id' => $holder->id,
            'started_at' => now()->subDays(31)->timestamp, 'ends_at' => now()->subDay()->timestamp,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('user_special_ids')->updateOrInsert(['user_id' => $holder->id], ['value' => $specialValue, 'ware_id' => $wareId]);

        $found = $repo->filterUserNew($specialValue)->pluck('id');
        $this->assertFalse($found->contains($holder->id), 'expired special_id must not resolve on the recharge screen');

        // a number running again (no end: a permanent one) makes the same user findable again
        DB::table('f_special_id__numbers')->where('id', $wareId)->update(['ends_at' => null]);

        $foundActive = $repo->filterUserNew($specialValue)->pluck('id');
        $this->assertTrue($foundActive->contains($holder->id), 'active special_id must resolve');
    }

    // ── helpers ───────────────────────────────────────────────────────

    private function insertRoom(int $uid): int
    {
        return DB::table('rooms')->insertGetId([
            'numid' => RoomHelper::generateUniqueNumid(),
            'uid' => $uid,
            'room_name' => 'QA-ROOM-' . uniqid(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}