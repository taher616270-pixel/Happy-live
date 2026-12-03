<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;
use Modules\Live\Admin\Controllers\Concerns\LiveStreamsPortalTrait;
use Modules\Live\Models\LiveStream;
use Tests\TestCase;

/**
 * The panel's list of streams is ordered by pin, viewers, hour_hot and id. It no longer reads the rooms' `make_rooms_top` setting: a stream with
 * is_top = 1 does not jump the queue, whatever that key (or its cache) holds.
 */
final class LiveStreamsListIgnoresMakeRoomsTopTest extends TestCase
{
    use DatabaseTransactions;

    public function test_a_top_stream_does_not_jump_the_queue_when_the_old_rooms_setting_is_on(): void
    {
        $this->assertTrue(Schema::hasTable('f_live__streams'), 'migrate the test database: f_live__streams is missing');
        Cache::put('rooms_make_rooms_top', 1);
        $owner = User::factory()->create();
        $top = LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'top', 'status' => 1, 'is_live' => true, 'is_top' => 1]);
        $plain = LiveStream::query()->create(['owner_id' => $owner->id, 'title' => 'plain', 'status' => 1, 'is_live' => true, 'is_top' => 2]);

        $list = new class {
            use LiveStreamsPortalTrait {
                listQuery as public;
            }

            protected function streamsUrl(): string
            {
                return '/x';
            }

            protected function userUrl(int $id): ?string
            {
                return null;
            }

            protected function constrainGridToPortalCountries($query): void
            {
            }
        };

        $ids = $list->listQuery([], 'all')->pluck('f_live__streams.id')->map(fn ($i) => (int) $i)->all();

        $this->assertSame([$plain->id, $top->id], array_values(array_intersect($ids, [$plain->id, $top->id])));
    }
}
