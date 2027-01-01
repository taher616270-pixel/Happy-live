<?php

namespace Modules\Vip\Tests\Feature\Wear;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Vip\Entities\OVip;
use Tests\TestCase;

/**
 * #648 (Adam): GET api/user_info/my_pack?type=T&user_id=<V> served V's pack rows (sender_id = who gifted V, price = what V
 * paid, use_num, get_type, is_used, created_at) to any logged-in user, for every type except 12. user_id is gone: the
 * endpoint answers for the caller only. Every type the endpoint accepts is probed with a stranger asking for the victim.
 * The expired-row clean-up moved off this GET (a table-wide DELETE on a read) to packs:delete-expired, and the reads hide
 * ended rows themselves so nothing a user sees changed.
 */
class MyPackIsTheCallersOwnTest extends TestCase
{
    use \Modules\Vip\Tests\Support\RequiresTheStore;
    use \Modules\Vip\Tests\Support\NeedsTables;

    /** the store's tests: skipped by name where the store is not installed; the rest run on the VIP alone */
    protected array $storeTests = [
        'test_a_stranger_gets_no_row_of_the_victim_even_when_he_owns_nothing',
        'test_an_ended_vip_is_hidden_without_the_get_deleting_it',
        'test_every_type_answers_for_the_caller_whatever_user_id_says',
        'test_the_get_does_not_delete_but_ended_rows_are_still_hidden_and_the_command_deletes_them',
        'test_the_vip_listing_is_the_callers_own_too',
        'test_type_2_leaks_nothing_of_the_victim',
    ];

    use DatabaseTransactions;

    // type 2 (gifts in the bag) is not served (#654): Pack has no `gift` relation, so it always ended in the generic 400 and the app never
    // asks for it. It is a plain 422 now, probed for leaks separately
    private const TYPES = [1, 3, 4, 5, 6, 12, 28];

    /** the bag types this server serves: 25 (the special id) left the bag - the special ids have their own route in their own feature (my-special-ids), so my_pack answers 422 for it */
    private function types(): array
    {
        return self::TYPES;
    }

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
    }

    private function user(): User
    {
        $id = DB::table('users')->insertGetId(['name' => 'MP648', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return User::findOrFail($id);
    }

    private function pack(User $user, int $type, array $attrs = []): int
    {
        if ($type === 2) {
            $this->needsTables('gifts');   // the gifts feature's table
        }
        $target = $type === 2
            ? DB::table('gifts')->insertGetId(['name' => 'MP648-g', 'type' => 1, 'price' => 10, 'enable' => 1, 'created_at' => now(), 'updated_at' => now()])
            : DB::table('wares')->insertGetId(['name' => 'MP648-w' . $type, 'enable' => 1, 'level' => 0, 'exp' => 0, 'type' => $type, 'get_type' => 4, 'price' => 1, 'expire' => 30, 'num' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return DB::table('packs')->insertGetId($attrs + [
            'user_id' => $user->id, 'type' => $type, 'target_id' => $target, 'is_used' => 0, 'using' => 1, 'get_type' => 4, 'num' => 1,
            'price' => 777, 'sender_id' => 4242, 'use_num' => 3, 'expire' => 0, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function vip(): OVip
    {
        return OVip::create(['name' => 'QA-VIP-' . uniqid(), 'level' => random_int(100, 250), 'price' => 1000, 'expire' => 30, 'img' => 'qa/vip.png']);
    }

    /** @return list<int> row ids in the response */
    private function ids(User $caller, string $query): array
    {
        Sanctum::actingAs($caller);
        $resp = $this->getJson('/api/user_info/my_pack?' . $query); $this->assertSame(200, $resp->status(), $query . ' => ' . $resp->getContent()); $json = $resp->json();

        return array_map(fn ($row) => (int) ($row['id'] ?? 0), $json['data'] ?? []);
    }

    public function test_every_type_answers_for_the_caller_whatever_user_id_says(): void
    {
        $me = $this->user();
        $victim = $this->user();

        foreach ($this->types() as $type) {
            $mine = $this->pack($me, $type);
            $theirs = $this->pack($victim, $type);

            $ids = $this->ids($me, "type={$type}&user_id={$victim->id}");

            $this->assertContains($mine, $ids, "type {$type}: the caller's own pack is missing");
            $this->assertNotContains($theirs, $ids, "type {$type}: another user's pack row was served");
        }
    }

    public function test_a_stranger_gets_no_row_of_the_victim_even_when_he_owns_nothing(): void
    {
        $stranger = $this->user();
        $victim = $this->user();
        foreach ($this->types() as $type) {
            $this->pack($victim, $type);
        }

        foreach ($this->types() as $type) {
            $this->assertSame([], $this->ids($stranger, "type={$type}&user_id={$victim->id}"), "type {$type}: the victim's rows leaked");
        }
    }

    public function test_type_2_leaks_nothing_of_the_victim(): void
    {
        $me = $this->user();
        $victim = $this->user();
        $theirs = $this->pack($victim, 2);

        Sanctum::actingAs($me);
        $resp = $this->getJson('/api/user_info/my_pack?type=2&user_id=' . $victim->id);
        $body = $resp->getContent();

        $resp->assertStatus(422);
        $this->assertStringContainsString('type not supported', $body);
        $this->assertStringNotContainsString('"sender_id":4242', $body);
        $this->assertStringNotContainsString('"id":' . $theirs . ',', $body);
    }

    public function test_the_vip_listing_is_the_callers_own_too(): void
    {
        $me = $this->user();
        $victim = $this->user();
        $vip = $this->vip();
        $theirs = DB::table('users_vips')->insertGetId(['user_id' => $victim->id, 'vip_id' => $vip->id, 'expire' => time() + 864000, 'dash_user_id' => 4242, 'is_used' => 1, 'num_used' => 1, 'using' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertNotContains($theirs, $this->ids($me, "type=22&user_id={$victim->id}"));
        $this->assertContains($theirs, $this->ids($victim, 'type=22'), 'the owner still sees their VIP');
    }

    public function test_the_get_does_not_delete_but_ended_rows_are_still_hidden_and_the_command_deletes_them(): void
    {
        $me = $this->user();
        $live = $this->pack($me, 5, ['expire' => time() + 86400]);
        $permanent = $this->pack($me, 5, ['expire' => 0]);
        $unstarted = $this->pack($me, 5, ['expire' => null]);
        $ended = $this->pack($me, 5, ['expire' => time() - 60]);
        $stranger = $this->user();
        $strangerEnded = $this->pack($stranger, 4, ['expire' => time() - 60]);

        $ids = $this->ids($me, 'type=5');

        $this->assertEqualsCanonicalizing([$live, $permanent, $unstarted], $ids, 'an ended pack is shown, or a held one is hidden');
        $this->assertNull(DB::table('packs')->where('id', $ended)->value('deleted_at'), 'the GET still deletes (a write on a read)');
        $this->assertNull(DB::table('packs')->where('id', $strangerEnded)->value('deleted_at'), "the GET deleted someone else's ended pack");

        $this->artisan('packs:delete-expired')->assertExitCode(0);

        $this->assertNotNull(DB::table('packs')->where('id', $ended)->value('deleted_at'));
        $this->assertNotNull(DB::table('packs')->where('id', $strangerEnded)->value('deleted_at'));
        $this->assertNull(DB::table('packs')->where('id', $live)->value('deleted_at'));
        $this->assertNull(DB::table('packs')->where('id', $permanent)->value('deleted_at'));
        $this->assertNull(DB::table('packs')->where('id', $unstarted)->value('deleted_at'), 'an unstarted pack (expire NULL) must survive the clean-up');
    }

    public function test_an_ended_vip_is_hidden_without_the_get_deleting_it(): void
    {
        $me = $this->user();
        $vip = $this->vip();
        $row = fn (int $expire) => DB::table('users_vips')->insertGetId(['user_id' => $me->id, 'vip_id' => $vip->id, 'expire' => $expire, 'dash_user_id' => 0, 'is_used' => 0, 'num_used' => 1, 'using' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $live = $row(time() + 86400);
        $forever = $row(0);
        $ended = $row(time() - 60);

        $ids = $this->ids($me, 'type=22');

        $this->assertEqualsCanonicalizing([$live, $forever], $ids);
        $this->assertNull(DB::table('users_vips')->where('id', $ended)->value('deleted_at'), 'the GET deleted a VIP row');
    }
}
