<?php

namespace Modules\AgencyApp\Tests\Feature\Services;

use Illuminate\Support\Facades\Cache;
use Modules\AgencyApp\Services\ExchangeService;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * The agencies name no other feature - not even a cache key of one. Two places cleared the rooms' `user_rooms_{id}` key by hand
 * (audit 11-11 item 2); they clear the user's own balance key only now, and the rooms clear theirs.
 */
final class AgenciesNameNoRoomCacheTest extends TestCase
{
    public function test_the_exchange_forgets_the_balance_key_and_no_room_key(): void
    {
        Cache::spy();

        $method = new \ReflectionMethod(ExchangeService::class, 'forgetUserCaches');
        $method->invoke(app(ExchangeService::class), 77, null);

        Cache::shouldHaveReceived('forget')->with('data_user_77')->once();
        Cache::shouldNotHaveReceived('forget', ['user_rooms_77']);
    }

    public function test_no_shipped_file_of_the_module_names_the_rooms_cache(): void
    {
        $finder = (new Finder())->files()->in(base_path('Modules/AgencyApp'))
            ->name('*.php')->name('*.blade.php')
            ->notPath('Tests')->notPath('Database');

        $hits = [];
        foreach ($finder as $file) {
            if (str_contains((string) file_get_contents($file->getRealPath()), 'user_rooms_')) {
                $hits[] = $file->getRelativePathname();
            }
        }

        $this->assertSame([], $hits, 'the rooms cache key is named in: ' . json_encode($hits));
    }
}
