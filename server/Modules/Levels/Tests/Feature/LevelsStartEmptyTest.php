<?php

declare(strict_types=1);

namespace Modules\Levels\Tests\Feature;

use App\Models\User;
use App\Support\FeatureCalls;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Levels\Contracts\UserLevelReader;
use Modules\Levels\Entities\LevelTier;
use Modules\Levels\Jobs\RecalculateLadderLevels;
use Modules\Levels\Services\LevelUp;
use Modules\Levels\Support\ExpSourceCatalog;
use Tests\TestCase;

/**
 * Owner 2026-11-05: the levels install EMPTY, the admin adds them. Two promises:
 *  - nothing in the feature writes a level (a seeder or a migration that does is a failure), and no level picture ships;
 *  - a server with no level at all is whole: exp is kept and grows, every reader answers level 0 with no badge, and the first level the admin adds
 *    levels the users from the exp they already hold.
 */
final class LevelsStartEmptyTest extends TestCase
{
    use DatabaseTransactions;

    private string $module;

    protected function setUp(): void
    {
        parent::setUp();
        $this->module = base_path('Modules/Levels');
        DB::table('level_tiers')->delete();
        LevelTier::flushLevelCaches();
    }

    /** @return list<string> */
    private function files(string $dir, string $ext): array
    {
        $out = [];
        if (! is_dir($this->module . '/' . $dir)) {
            return $out;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->module . '/' . $dir, \FilesystemIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile() && strtolower($f->getExtension()) === $ext) {
                $out[] = str_replace('\\', '/', $f->getPathname());
            }
        }

        return $out;
    }

    public function test_no_seeder_or_migration_of_the_feature_writes_a_level(): void
    {
        $creates = '/(?:level_tiers|vips)\'\)\s*->\s*(?:insert|insertOrIgnore|insertGetId|upsert|updateOrInsert|create)\b|LevelTier::\s*(?:create|insert|upsert|firstOrCreate|updateOrCreate|forceCreate)\b|new\s+LevelTier\b/';
        $writers = [];
        foreach (array_merge($this->files('Database/Seeders', 'php'), $this->files('Database/Migrations', 'php')) as $file) {
            if (preg_match($creates, (string) file_get_contents($file))) {
                $writers[] = basename($file);
            }
        }
        $this->assertSame([], $writers, 'these write level rows: the levels install empty');
    }

    public function test_the_seeders_the_feature_lists_run_on_an_empty_ladder_and_leave_it_empty(): void
    {
        $listed = json_decode((string) file_get_contents($this->module . '/feature.json'), true)['slots']['data']['seeders'];
        $this->assertNotEmpty($listed, 'the operating settings seeder is still listed');
        foreach ($listed as $class) {
            $this->assertTrue(class_exists($class), "{$class} is listed and does not exist");
            (new $class())->run();
        }
        $this->assertFileDoesNotExist($this->module . '/Database/Seeders/DefaultLevelBadgesSeeder.php');
        $this->assertFileDoesNotExist($this->module . '/Support/DefaultBadges.php');

        $this->assertSame(0, DB::table('level_tiers')->count(), 'the seeders made a level');
        $this->assertSame(1, DB::table('configs')->whereIn('name', ['exp_charge_percentage'])->count(), 'the exp settings are operating settings and stay');
    }

    public function test_no_level_picture_or_ladder_data_file_ships_in_the_feature(): void
    {
        $this->assertDirectoryDoesNotExist($this->module . '/Resources/badges');
        $pictures = array_filter($this->files('Resources', 'png'), fn (string $f) => preg_match('#/lv-\d+\.png$|charge-level-\d+\.png$#', $f) === 1);
        $this->assertSame([], array_values($pictures));
        $this->assertSame([], array_values(array_filter($this->files('Resources', 'json'), fn (string $f) => str_ends_with($f, 'ladders.json'))));
    }

    public function test_a_user_with_no_level_to_reach_is_level_zero_with_no_badge_in_every_reader(): void
    {
        $user = User::factory()->create(['total_diamond_send' => 123_456, 'total_diamond_received' => 654_321, 'sender_level' => 0, 'received_level' => 0]);
        $reader = app(UserLevelReader::class);

        foreach ([1, 2, 3, 4, 5] as $type) {
            $this->assertSame(0, $reader->levelOf($user, $type), "type {$type}");
            $this->assertSame('', $reader->badgeOf($user, $type), "type {$type}");
            $this->assertSame(0, $reader->levelOf($user->id, $type));
        }
        $this->assertSame(0, $reader->levelOf(99_999_999, 2), 'a user that does not exist');

        Sanctum::actingAs($user);
        $card = $this->getJson('api/user-levels')->assertOk()->json('data.gift_level');
        $this->assertSame([0, 0, '', ''], [$card['sender_level'], $card['receiver_level'], $card['sender_img'], $card['receiver_img']]);

        $bar = $this->getJson('api/users/level')->assertOk()->json('data');
        $this->assertSame(0, $bar['sender_level']);
        $this->assertSame('', (string) ($bar['sender_img'] ?? ''));

        $badges = $this->getJson('api/levels/badges')->assertOk()->json('data');
        $this->assertSame([], array_values(array_filter((array) $badges, fn ($group) => ! empty($group))), 'the list of badges is empty: ' . json_encode($badges));
    }

    public function test_exp_is_kept_and_grows_with_no_level_and_the_first_level_the_admin_adds_levels_the_user_without_losing_it(): void
    {
        ExpSourceCatalog::register('qa.gift', 'levels', 'qa gift', 'wealth');
        $user = User::factory()->create(['total_diamond_send' => 300, 'sender_level' => 0]);

        $given = (int) FeatureCalls::call('levels.award_exp', -1, $user->id, 'wealth', 'qa.gift', 200, 'empty:1');
        $this->assertSame(200, $given, 'the exp is given with no ladder');
        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertSame([500, 0], [(int) $row->total_diamond_send, (int) $row->sender_level], 'exp grows, the level stays 0');

        LevelTier::create(['type' => 2, 'level' => 1, 'exp' => 100, 'img' => '']);
        LevelTier::create(['type' => 2, 'level' => 2, 'exp' => 400, 'img' => 'files/levels/sender/x.png']);
        LevelTier::create(['type' => 2, 'level' => 3, 'exp' => 9000, 'img' => '']);
        (new RecalculateLadderLevels('wealth'))->handle(app(LevelUp::class));

        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertSame([500, 2], [(int) $row->total_diamond_send, (int) $row->sender_level], 'levelled from the exp he held, nothing lost');
        $this->assertSame(2, app(UserLevelReader::class)->levelOf($user->id, 2));
        $this->assertSame('files/levels/sender/x.png', app(UserLevelReader::class)->badgeOf($user->id, 2));

        Sanctum::actingAs($user);
        $card = $this->getJson('api/user-levels')->assertOk()->json('data.gift_level');
        $this->assertSame(2, $card['sender_level']);
        $this->assertSame(3, $card['next_sender_level']);
    }
}
