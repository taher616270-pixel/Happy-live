<?php

declare(strict_types=1);

namespace Modules\Ranking\Tests\Feature;

use App\Http\Middleware\CheckLatestToken;
use App\Http\Middleware\GeneralBanMiddleware;
use App\Http\Middleware\UpdateLastSeen;
use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Mall\Models\Ware;
use Modules\Ranking\Tests\Support\CallsTheRankingApi;
use PHPUnit\Framework\Attributes\Group;
use Tests\Feature\Regression\RegressionTestCase;

/**
 * Real worn icons (products, packs, the VIP switch): a user's plate on the board is the picture and the shape `GET vip/identity` gives for
 * the same user, and the reads of a page do not grow with its rows. Needs the store and the VIP (it is skipped on a server without them).
 */
#[Group('needs:Mall')]
#[Group('needs:Vip')]
final class RankingVipIconMatchesIdentityTest extends RegressionTestCase
{
    use CallsTheRankingApi;
    use \Modules\Vip\Tests\Support\RegistersLegacyKinds;
    use \Modules\Vip\Tests\Support\RequiresTheStore;
    use \Modules\Vip\Tests\Support\GrantsBehaviourByVip;

    protected array $needsFeatures = ['Vip'];

    protected function setUp(): void
    {
        parent::setUp();
        if (! FeatureCalls::has('mall.vip_icons_media')) {
            $this->markTestSkipped('needs the Mall that answers mall.vip_icons_media');
        }
        Cache::flush();
        DB::table('app_features')->update(['status' => 1]);
        $this->withoutMiddleware([CheckLatestToken::class, GeneralBanMiddleware::class, UpdateLastSeen::class]);
        Storage::fake(config('admin.upload.disk'));
    }

    private function png(int $w, int $h): string
    {
        ob_start();
        imagepng(imagecreatetruecolor($w, $h));

        return (string) ob_get_clean();
    }

    private function wearer(string $path, ?array $size): User
    {
        if ($size !== null) {
            Storage::disk(config('admin.upload.disk'))->put($path, $this->png(...$size));
        }
        $user = User::factory()->create();
        $ware = Ware::create([
            'type' => 10, 'get_type' => 4, 'level' => 0, 'name' => 'rank-icon', 'price' => 1, 'expire' => 5, 'enable' => 1,
            'show_img' => $path, 'img2' => 'NULL', 'image_type' => '',
        ]);
        $this->grantBehaviourByVip($user->id, [10]);
        DB::table('packs')->insert([
            'user_id' => $user->id, 'type' => 10, 'target_id' => $ware->id, 'is_used' => 1, 'using' => 1, 'get_type' => 4,
            'num' => 1, 'expire' => time() + 86400 * 10, 'days' => 10, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $user;
    }

    private function ask(User $me, array $users): array
    {
        Sanctum::actingAs($me);
        $scores = [];
        foreach ($users as $i => $u) {
            $scores[$u->id] = 1000 - $i;
        }
        $this->boardOf($scores);

        return $this->postJson($this->rankingUrl(), ['class' => 1, 'type' => 0, 'is_home' => 0])->assertOk()->json('data');
    }

    public function test_the_plate_of_a_user_on_the_board_is_what_the_identity_row_has_for_him(): void
    {
        $wide = $this->wearer('rankid/wide.png', [80, 20]);
        $unreadable = $this->wearer('rankid/missing.png', null);
        $none = User::factory()->create();
        $me = $this->makeUser();

        $data = $this->ask($me, [$wide, $unreadable, $none]);
        Sanctum::actingAs($me);
        $identity = $this->getJson('/api/vip/identity?' . http_build_query(['user_ids' => [$wide->id, $unreadable->id, $none->id]]))->assertOk()->json('data');

        $rows = [];
        foreach (array_merge($data['top'], $data['other']) as $row) {
            $rows[(int) $row['user_id']] = $row;
        }
        foreach ([$wide, $unreadable, $none] as $user) {
            $this->assertSame($identity[(string) $user->id]['vip_img'], $rows[$user->id]['vip_level_img'], 'the same picture');
            $this->assertSame($identity[(string) $user->id]['vip_aspect'], $rows[$user->id]['vip_aspect'], 'the same shape');
        }
        $this->assertEquals(4.0, $rows[$wide->id]['vip_aspect']);
        $this->assertSame('rankid/wide.png', $rows[$wide->id]['vip_level_img']);
    }

    public function test_the_reads_of_a_page_are_the_same_for_one_row_and_for_ten(): void
    {
        $users = [];
        for ($i = 0; $i < 10; $i++) {
            $users[] = $this->wearer("rankid/s{$i}.png", [60, 20]);
        }
        $me = $this->makeUser();
        $this->ask($me, $users); // boots what lives in memory

        $count = function (array $board) use ($me): int {
            Cache::flush(); // the shape of every picture is read again
            $n = 0;
            DB::listen(function () use (&$n) {
                $n++;
            });
            $this->ask($me, $board);

            return $n;
        };

        $one = $count([$users[0]]);
        $ten = $count($users);

        // the rows themselves cost reads per row elsewhere in the page (their relations); the plate must not add one per row: the same
        // ten rows with no icon worn read no less than with it, up to the fixed reads of the one batch
        $without = $this->boardReadsWithoutIcons($me, $users);
        $this->assertLessThanOrEqual($without + 6, $ten, "ten rows with icons $ten reads, without $without (one row: $one)");
    }

    private function boardReadsWithoutIcons(User $me, array $users): int
    {
        DB::table('packs')->whereIn('user_id', array_map(fn ($u) => $u->id, $users))->delete();
        Cache::flush();
        $n = 0;
        DB::listen(function () use (&$n) {
            $n++;
        });
        $this->ask($me, $users);

        return $n;
    }
}
