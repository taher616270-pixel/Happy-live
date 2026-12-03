<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Admin\Support\PanelSlots;
use App\Jobs\PushIdentityAttributesJob;
use App\Models\Setting;
use App\Models\User;
use App\Support\FeatureCalls;
use App\Support\IdentityAttributes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Support\ExpSourceCatalog;
use Modules\Levels\Support\LevelIdentitySource;
use Tests\TestCase;

/**
 * The `lv` attribute of the identity that travels in the stream token ("wealth,charm,charge"), its picture catalog (GET levels/catalog) and the push when a
 * level NUMBER changes. The catalog and GET levels/identity read the pictures through one class, and this file is what fails when they stop agreeing.
 */
final class LevelIdentityAttributeTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('level_tiers')->whereIn('type', [1, 2])->delete();
        foreach ([1 => 100, 2 => 250, 3 => 1000] as $level => $exp) {
            foreach ([1, 2] as $type) {
                DB::table('level_tiers')->insert(['type' => $type, 'level' => $level, 'exp' => $exp, 'img' => "img/{$type}-{$level}.png"]);
            }
        }
        LevelTier::flushLevelCaches();
        Cache::flush();
        Setting::query()->where('key', IdentityAttributes::SWITCH_KEY)->delete();
        Setting::query()->create(['key' => IdentityAttributes::SWITCH_KEY, 'value' => '1']);
        \App\Helpers\Common::forgetSettingCaches(IdentityAttributes::SWITCH_KEY);
        DB::table('f_levels__exp_source_settings')->delete();
        ExpSourceCatalog::register('qa.gift', 'levels', 'qa gift', 'wealth');
    }

    protected function tearDown(): void
    {
        PanelSlots::forget(ExpSourceCatalog::PLACE, 'qa.gift');
        parent::tearDown();
    }

    private function user(int $sender, int $received): User
    {
        $u = User::factory()->create();
        DB::table('users')->where('id', $u->id)->update(['sender_level' => $sender, 'received_level' => $received, 'total_diamond_send' => 0]);

        return $u->refresh();
    }

    /** @return array{0:int,1:int,2:int} */
    private function lv(User $u): array
    {
        $value = IdentityAttributes::forToken($u->id)[LevelIdentitySource::KEY] ?? null;
        $this->assertIsString($value, 'the token carries lv');

        return array_map('intval', explode(',', $value));
    }

    private function pushes(): int
    {
        return Queue::pushed(PushIdentityAttributesJob::class)->count();
    }

    public function test_the_attribute_is_the_three_stored_level_numbers_and_a_user_with_no_level_is_zero(): void
    {
        $a = $this->user(3, 1);
        $none = $this->user(0, 0);

        $this->assertSame([3, 1, 0], $this->lv($a));
        $this->assertSame('0,0,0', IdentityAttributes::forToken($none->id)['lv']);
        $this->assertSame([], (new LevelIdentitySource())->valuesFor([987654321]), 'a user who is not there is unknown, not 0,0,0');
    }

    public function test_one_read_of_the_users_whatever_their_number(): void
    {
        $users = [];
        for ($i = 0; $i < 10; $i++) {
            $users[] = $this->user($i % 4, 1);
        }
        $source = new LevelIdentitySource();
        $count = function (array $ids) use ($source): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $source->valuesFor($ids);
            $n = count(DB::getQueryLog());
            DB::disableQueryLog();

            return $n;
        };

        $source->valuesFor([$users[0]->id]); // the first read of a process warms the feature switches the add-on asks
        $one = $count([$users[0]->id]);
        $ten = $count(array_map(fn (User $u) => $u->id, $users));

        $this->assertSame($one, $ten, 'ten users cost what one user costs');
        $this->assertLessThanOrEqual(2, $ten, 'the users, and the add-on read of the charge number when it is installed');
    }

    public function test_the_picture_of_the_number_in_the_attribute_is_the_picture_the_identity_answer_gives(): void
    {
        $users = [$this->user(3, 1), $this->user(2, 99), $this->user(0, 0), $this->user(1, 3)];
        Sanctum::actingAs($users[0]);
        $ids = implode('&', array_map(fn (User $u) => 'user_ids[]=' . $u->id, $users));
        $identity = $this->getJson('api/levels/identity?' . $ids)->assertOk()->json('data');
        $catalog = $this->getJson('api/levels/catalog')->assertOk()->json('data');

        foreach ($users as $u) {
            [$s, $r, $c] = $this->lv($u);
            $row = $identity[(string) $u->id];
            $this->assertSame($row['sender_img'], $catalog['s' . $s]['img'] ?? '', "wealth picture of the user at {$s}");
            $this->assertSame($row['receiver_img'], $catalog['r' . $r]['img'] ?? '', "charm picture of the user at {$r}");
            $this->assertEqualsWithDelta($row['sender_aspect'], $catalog['s' . $s]['aspect'] ?? $row['sender_aspect'], 0.0001);
            $this->assertEqualsWithDelta($row['receiver_aspect'], $catalog['r' . $r]['aspect'] ?? $row['receiver_aspect'], 0.0001);
            $this->assertSame($row['charge_img'], $catalog['c' . $c]['img'] ?? '', 'charge picture');
        }
        $this->assertSame('img/2-3.png', $catalog['s3']['img'], 'the catalog is not empty: the loop above had something to compare');
        $this->assertSame('', $catalog['s0']['img'], 'a user with no level is in the catalog with no picture: the app never asks the server about him');
        $this->assertSame('', $catalog['r0']['img']);
    }

    public function test_the_catalog_answers_an_etag_then_304_and_a_new_picture_changes_the_etag(): void
    {
        Sanctum::actingAs($this->user(0, 0));
        $first = $this->getJson('api/levels/catalog')->assertOk();
        $etag = $first->headers->get('ETag');
        $this->assertNotEmpty($etag);

        $again = $this->getJson('api/levels/catalog', ['If-None-Match' => $etag]);
        $again->assertStatus(304);
        $this->assertSame('', $again->getContent());

        DB::table('level_tiers')->where(['type' => 2, 'level' => 3])->update(['img' => 'img/changed.png']);
        LevelTier::flushLevelCaches();
        $changed = $this->getJson('api/levels/catalog', ['If-None-Match' => $etag])->assertOk();
        $this->assertNotSame($etag, $changed->headers->get('ETag'));
        $this->assertSame('img/changed.png', $changed->json('data.s3.img'));
    }

    public function test_the_catalog_costs_a_fixed_number_of_queries_whatever_the_number_of_levels(): void
    {
        Sanctum::actingAs($this->user(0, 0));
        $this->getJson('api/levels/catalog')->assertOk();
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $this->getJson('api/levels/catalog')->assertOk();
            $n = count(array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'level_tiers')));
            DB::disableQueryLog();

            return $n;
        };
        $few = $count();
        for ($l = 4; $l <= 40; $l++) {
            DB::table('level_tiers')->insert(['type' => 2, 'level' => $l, 'exp' => $l * 1000, 'img' => "img/2-{$l}.png"]);
        }
        LevelTier::flushLevelCaches();

        $this->assertSame($few, $count());
        $this->assertGreaterThanOrEqual(1, $few);
        $this->assertLessThanOrEqual(2, $few, 'one read of the two ladders, and the add-on read of its own when it is installed');
    }

    private function award(User $u, int $amount, string $key): void
    {
        FeatureCalls::call('levels.award_exp', -1, $u->id, 'wealth', 'qa.gift', $amount, $key);
    }

    public function test_exp_that_moves_no_level_pushes_nothing_and_a_new_level_pushes_once(): void
    {
        $u = $this->user(0, 0);
        Queue::fake();

        $this->award($u, 50, 'g:1');
        $this->assertSame(50, (int) DB::table('users')->where('id', $u->id)->value('total_diamond_send'), 'the exp was given');
        $this->assertSame(0, $this->pushes(), 'a gift that gave exp and no level pushes nothing');

        $this->award($u, 60, 'g:2');
        $this->assertSame(1, (int) DB::table('users')->where('id', $u->id)->value('sender_level'));
        $this->assertSame(1, $this->pushes(), 'the number moved: one push');
        $this->assertSame([1, 0, 0], $this->lv($u->refresh()));
    }

    public function test_a_panel_override_that_changes_no_stored_number_pushes_nothing_and_a_stored_number_that_moves_does(): void
    {
        $u = $this->user(2, 1);
        Queue::fake();

        $u->forceFill(['sub_sender_level' => 3])->save();
        $this->assertSame(0, $this->pushes(), 'sub_sender_level is not in lv');

        Cache::forget(IdentityAttributes::pendingKey($u->id));
        $u->refresh();
        $u->sender_level = 3;
        $u->save();
        $this->assertSame(1, $this->pushes());

        Cache::forget(IdentityAttributes::pendingKey($u->id));
        $u->received_level = 2;
        $u->save();
        $this->assertSame(2, $this->pushes(), 'the charm number too');
    }

    public function test_a_save_that_leaves_the_numbers_alone_pushes_nothing(): void
    {
        $u = $this->user(2, 1);
        Queue::fake();

        $u->forceFill(['sender_level' => 2, 'total_diamond_send' => 5])->save();

        $this->assertSame(0, $this->pushes());
    }

    public function test_the_feature_registers_its_source_under_the_key_lv(): void
    {
        $sources = (new \ReflectionProperty(IdentityAttributes::class, 'sources'))->getValue();

        $this->assertSame('levels', $sources['lv']['owner'] ?? null);
        $this->assertInstanceOf(LevelIdentitySource::class, $sources['lv']['source']);
    }
}
