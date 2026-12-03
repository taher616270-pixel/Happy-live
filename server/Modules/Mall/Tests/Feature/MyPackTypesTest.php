<?php

namespace Modules\Mall\Tests\Feature;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Mall\Services\PackService;
use Tests\TestCase;

/**
 * GET user_info/my_pack answers the types of the bag (PackService::BAG_TYPES) and refuses every other with a 422. The special ID is not one of them:
 * it lives in its own feature (owner decision 2026-11-03), and the app reads its IDs from there (`my-special-ids`, and the bag's sections). An app
 * that still asks my_pack for type 25 (the bag of the older app line did) gets the 422 below; this test is the contract an app is checked against.
 */
class MyPackTypesTest extends TestCase
{
    use DatabaseTransactions;

    /** the frame, bubble, entrance, wabble and profile frame: what the bag of the store reads (my_bag_bloc.dart, `hosny-int` and `int/store-app`) */
    private const ASKED_BY_THE_APP = [4, 5, 6, 12, 28];

    /** what the server still answers beyond that: the gemstone (1) and the card scroll (3) of older rows, and the VIP list (22); no app line asks for them today */
    private const ALSO_SERVED = [1, 3, 22];

    protected function setUp(): void
    {
        parent::setUp();
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('needs the MySQL schema');
        }
        // the route exists while the store's switch is open (a fresh database brings it closed)
        DB::table('app_features')->updateOrInsert(['slug' => 'mall'], ['status' => 1]);
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');

        $this->withoutMiddleware([CheckLatestToken::class, UpdateLastSeen::class]);
        $id = DB::table('users')->insertGetId(['name' => 'MPT-user', 'uid' => random_int(10000000, 99999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Sanctum::actingAs(User::findOrFail($id));
    }

    protected function tearDown(): void
    {
        \App\Support\FeatureSwitch::flush();
        \App\Services\AppFeatureService::forgetStatus('mall');
        parent::tearDown();
    }

    /** @return array<string, array{0:int}> the types written out here, not read from the constant they check */
    public static function bagTypes(): array
    {
        $out = [];
        foreach ([...self::ASKED_BY_THE_APP, ...self::ALSO_SERVED] as $type) {
            $out["type {$type}"] = [$type];
        }

        return $out;
    }

    /** @dataProvider bagTypes */
    public function test_every_type_of_the_bag_is_answered(int $type): void
    {
        $this->getJson("/api/user_info/my_pack?type={$type}")->assertOk()->assertJsonPath('success', true);
    }

    public function test_the_bag_serves_the_types_the_app_asks_for_and_the_ones_it_keeps_and_no_other(): void
    {
        $expected = [...self::ASKED_BY_THE_APP, ...self::ALSO_SERVED];
        $served = PackService::BAG_TYPES;
        sort($expected);
        sort($served);

        $this->assertSame($expected, $served);
    }

    /** @dataProvider notBagTypes */
    public function test_a_type_that_is_not_a_bag_type_is_refused_with_a_422(int $type): void
    {
        $this->getJson("/api/user_info/my_pack?type={$type}")
            ->assertStatus(422)
            ->assertJsonPath('success', false);
    }

    /** @return array<string, array{0:int}> 25 is the special ID; 2 was the gifts of the bag, which nothing answered; 99 is nothing */
    public static function notBagTypes(): array
    {
        return ['the special ID' => [25], 'gifts in the bag' => [2], 'nothing' => [99], 'zero' => [0]];
    }
}
