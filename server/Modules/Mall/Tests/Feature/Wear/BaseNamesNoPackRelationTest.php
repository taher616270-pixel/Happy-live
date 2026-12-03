<?php

namespace Modules\Mall\Tests\Feature\Wear;

use App\Domain\Repositories\UserRepository;
use App\Models\User;
use App\Support\UserPayload;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * B4 of the "items and bag as its own feature" plan: the user repositories and services no longer write the store's relation names
 * ('packs', 'eligiblePacks', 'followPacks', 'nowRoomOwner.packs'); they ask the payload parts to preload by key. With the store installed the
 * relations load exactly as before; with its keys not registered nothing is asked and nothing breaks.
 */
class BaseNamesNoPackRelationTest extends TestCase
{
    use DatabaseTransactions;

    private const FILES = [
        'app/Domain/Repositories/UserRepository.php',
        'app/Repositories/Community/SearchRepository.php',
        'Modules/Profile/Social/Repositories/FollowRepository.php',
        'Modules/Profile/Repositories/ProfileRepository.php',
        'Modules/Levels/Services/ListLevelBadges.php',
    ];

    protected function tearDown(): void
    {
        \Modules\Mall\Providers\MallServiceProvider::registerUserPayload();
        \Modules\Mall\Providers\MallServiceProvider::registerUserExtensions();
        \Modules\Mall\Providers\MallServiceProvider::registerUserRelations();
        \Modules\Mall\Providers\MallServiceProvider::registerUserScopes();
        \Modules\Mall\Providers\MallServiceProvider::registerUserPreloads();
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('mysql', DB::connection()->getDriverName(), 'needs the MySQL schema');
    }

    public function test_the_base_files_name_no_pack_relation(): void
    {
        $found = [];
        foreach (self::FILES as $file) {
            foreach (file(base_path($file)) as $i => $line) {
                $code = preg_replace('#^\s*(//|\*|/\*).*$#', '', $line);
                if (preg_match('/[\'"](packs|eligiblePacks|followPacks|nowRoomOwner\.packs|dress[123])(\.[a-z]+|:[a-z_,]+)?[\'"]/', $code)) {
                    $found[] = $file . ':' . ($i + 1) . ' ' . trim($line);
                }
            }
        }
        $this->assertSame([], $found, "the store's relations are asked for by key (UserPayload::preload), not by name");
    }

    private function user(string $name): int
    {
        return DB::table('users')->insertGetId(['name' => $name, 'uid' => (string) random_int(70000000, 79999999), 'coin_balance' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_every_key_adds_its_relations_to_the_query(): void
    {
        foreach (['follow_look', 'user_packs', 'user_packs_slim', 'user_items', 'user_eligible_packs', 'user_eligible_packs_ware', 'chat_list_packs', 'profile_active_packs'] as $key) {
            $q = User::query();
            UserPayload::preload($q, $key);
            $this->assertNotSame([], $q->getEagerLoads(), $key . ' adds its relations to the query');
        }
    }
}
