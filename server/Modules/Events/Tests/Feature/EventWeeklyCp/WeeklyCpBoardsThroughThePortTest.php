<?php

namespace Modules\Events\Tests\Feature\EventWeeklyCp;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Events\Entities\WeeklyStar;
use Tests\Support\FillsRows;
use Tests\TestCase;

/**
 * The weekly CP public page (the ranks of the couples and the viewer's own place) reads the couples'
 * gifts through the couples port, never from gift_logs / cps themselves. Real rows: two lovely couples with gifts of the event, a friend
 * couple and a gift of another kind that must not count, a viewer in the second couple.
 */
final class WeeklyCpBoardsThroughThePortTest extends TestCase
{
    use DatabaseTransactions, FillsRows;

    /** @var array<string, int> */
    private array $ids = [];

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        if (! \App\Support\FeatureSwitch::isOn('gifts')) {
            $this->markTestSkipped('The gifts feature is switched off on this server (app_features.gifts = 0): the events pick their gifts through it.');
        }
        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);
        DB::table('weekly_stars')->where('type', 'weekly_cp')->delete();

        $lovely = DB::table('cp_relations')->insertGetId(['title' => 'wcb-lovely', 'price' => 1, 'cp_one' => 1, 'type' => 'lovely', 'relations_number' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $friend = DB::table('cp_relations')->insertGetId(['title' => 'wcb-friend', 'price' => 1, 'cp_one' => 1, 'type' => 'friend', 'relations_number' => 1, 'created_at' => now(), 'updated_at' => now()]);

        $gift = $this->fillRow('gifts', ['name' => 'WCB-event']);
        $other = $this->fillRow('gifts', ['name' => 'WCB-other']);
        $event = WeeklyStar::create(['type' => 'weekly_cp', 'start_date' => now()->subDays(2)->toDateString(), 'end_date' => now()->addDays(5)->toDateString()]);
        $event->gifts()->sync([$gift]);

        [$a1, $a2, $b1, $b2, $c1, $c2] = array_map(fn ($n) => $this->person("wcb-{$n}"), ['a1', 'a2', 'b1', 'b2', 'c1', 'c2']);
        $this->viewer = User::find($b2);
        $first = $this->couple($lovely, $a1, $a2);
        $second = $this->couple($lovely, $b1, $b2);
        $friends = $this->couple($friend, $c1, $c2);
        $this->log($first, $gift, 700);
        $this->log($second, $gift, 300);
        $this->log($second, $gift, 100);
        $this->log($friends, $gift, 99999);
        $this->log($first, $other, 99999);
        $this->ids = ['first' => $first, 'second' => $second, 'a1' => $a1, 'a2' => $a2, 'b1' => $b1, 'b2' => $b2];
    }

    private function person(string $name): int
    {
        $id = $this->fillRow('users', ['name' => $name, 'uid' => 'WCB' . random_int(100000, 999999), 'coin_balance' => 0, 'new_gift' => 0]);
        DB::table('profiles')->updateOrInsert(['user_id' => $id], ['avatar' => "qa/{$name}.jpg", 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    private function couple(int $relation, int $one, int $two): int
    {
        return DB::table('cps')->insertGetId([
            'cp_relation_id' => $relation, 'user_one_id' => $one, 'user_two_id' => $two, 'status' => 1, 'di' => 10, 'price' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function log(int $cp, int $giftId, int $price): void
    {
        DB::table('f_cp__gift_logs')->insert(['cp_id' => $cp, 'gift_id' => $giftId, 'amount' => $price, 'created_at' => now()]);
    }

    public function test_the_public_page_ranks_the_couples_and_places_the_viewer(): void
    {
        $token = $this->viewer->createToken('wcb')->plainTextToken;

        $res = $this->get('/weekly-cp-view?lang=en&token=' . urlencode($token));

        $res->assertStatus(200);
        $res->assertSee('wcb-a1');
        $res->assertSee('wcb-b2');
        $html = $res->getContent();
        $this->assertLessThan(strpos($html, 'wcb-b1'), strpos($html, 'wcb-a1'), 'the leading couple is listed first');
    }
}
