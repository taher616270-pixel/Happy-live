<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/** GET api/levels/identity: the wealth, charm and charge picture of every user of a screen, in one batch (the identity row of the app). */
final class LevelIdentityPicturesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('level_tiers')->whereIn('type', [1, 2, 5])->delete();
        Cache::forget('levels_chunks');
        foreach ([1, 2, 3] as $l) {
            foreach ([1, 2] as $type) {
                DB::table('level_tiers')->insert(['type' => $type, 'level' => $l, 'exp' => $l * 10, 'img' => "img/{$type}-{$l}.png"]);
            }
        }
    }

    private function user(int $sender, int $received): User
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['sender_level' => $sender, 'received_level' => $received]);

        return $u;
    }

    public function test_each_user_gets_the_pictures_of_his_own_levels_and_a_user_without_one_gets_an_empty_string(): void
    {
        $a = $this->user(3, 1);
        $b = $this->user(2, 99);
        Sanctum::actingAs($a);

        $data = $this->getJson('api/levels/identity?user_ids[]=' . $a->id . '&user_ids[]=' . $b->id . '&user_ids[]=0&user_ids[]=abc')->assertOk()->json('data');

        $this->assertSame('img/2-3.png', $data[(string) $a->id]['sender_img']);
        $this->assertSame('img/1-1.png', $data[(string) $a->id]['receiver_img']);
        $this->assertSame('img/2-2.png', $data[(string) $b->id]['sender_img']);
        $this->assertSame('', $data[(string) $b->id]['receiver_img'], 'a level no tier has: nothing to draw');
        $this->assertSame('', $data[(string) $a->id]['charge_img']);
        $this->assertCount(2, $data);
    }

    public function test_a_screen_is_read_in_a_fixed_number_of_queries_and_never_more_than_fifty_users(): void
    {
        $users = [];
        for ($i = 0; $i < 6; $i++) {
            $users[] = $this->user(($i % 3) + 1, 1);
        }
        Sanctum::actingAs($users[0]);
        $ids = implode('&', array_map(fn (User $u) => 'user_ids[]=' . $u->id, $users));
        $this->getJson('api/levels/identity?' . $ids)->assertOk();

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('api/levels/identity?' . $ids)->assertOk();
        $reads = array_filter(DB::getQueryLog(), fn ($q) => preg_match('/from `(users|level_tiers)`/i', $q['query']) === 1 && ! str_contains($q['query'], 'personal_access_tokens'));
        DB::disableQueryLog();
        // the batch reads 4 times with the add-on (the users and the tiers, the add-on's users and tiers) and 2 without it; the rest is the login: never one read per row, whatever the number of users
        $this->assertLessThanOrEqual(6, count($reads), json_encode(array_column($reads, 'query')));
    }

    public function test_more_than_fifty_users_are_cut_to_fifty(): void
    {
        $users = [];
        for ($i = 0; $i < 60; $i++) {
            $users[] = $this->user(($i % 3) + 1, 1);
        }
        Sanctum::actingAs($users[0]);
        $ids = implode('&', array_map(fn (User $u) => 'user_ids[]=' . $u->id, $users));

        $data = $this->getJson('api/levels/identity?' . $ids)->assertOk()->json('data');

        $this->assertCount(50, $data);
    }

    public function test_it_needs_a_logged_in_user(): void
    {
        $this->getJson('api/levels/identity?user_ids[]=1')->assertUnauthorized();
    }

    /** a png of this size on the media disk */
    private function picture(string $path, int $w, int $h): void
    {
        $im = imagecreatetruecolor($w, $h);
        ob_start();
        imagepng($im);
        Storage::disk('public')->put($path, (string) ob_get_clean());
    }

    public function test_every_picture_comes_with_its_measured_shape_and_a_missing_file_with_the_plate_shape(): void
    {
        Storage::fake('public');
        foreach (['img/2-3.png', 'img/2-2.png', 'img/1-1.png'] as $p) {
            Cache::forget('levels:picture-aspect:' . md5($p));
        }
        $this->picture('img/2-3.png', 200, 100);   // wealth level 3: 2.0
        $this->picture('img/1-1.png', 90, 60);     // charm level 1: 1.5
        $a = $this->user(3, 1);
        $b = $this->user(2, 1);                     // wealth level 2 has no file on the disk
        Sanctum::actingAs($a);

        $data = $this->getJson('api/levels/identity?user_ids[]=' . $a->id . '&user_ids[]=' . $b->id)->assertOk()->json('data');

        $this->assertEquals(2.0, $data[(string) $a->id]['sender_aspect']);
        $this->assertEquals(1.5, $data[(string) $a->id]['receiver_aspect']);
        $this->assertEqualsWithDelta(3.1233, $data[(string) $b->id]['sender_aspect'], 0.0001, 'no file: the plate shape 228 / 73');
        $this->assertEqualsWithDelta(3.1233, $data[(string) $a->id]['charge_aspect'], 0.0001, 'no charge picture: the plate shape');
        $this->assertEquals(1.5, $data[(string) $b->id]['receiver_aspect'], 'the same file is measured once for every user on it');
    }

    public function test_a_file_that_is_not_a_picture_answers_the_plate_shape(): void
    {
        Storage::fake('public');
        foreach (['img/2-3.png', 'img/2-2.png', 'img/1-1.png'] as $p) {
            Cache::forget('levels:picture-aspect:' . md5($p));
        }
        Storage::disk('public')->put('img/2-3.png', 'not an image');
        $a = $this->user(3, 1);
        Sanctum::actingAs($a);

        $data = $this->getJson('api/levels/identity?user_ids[]=' . $a->id)->assertOk()->json('data');

        $this->assertEqualsWithDelta(228 / 73, $data[(string) $a->id]['sender_aspect'], 0.0001);
    }}
