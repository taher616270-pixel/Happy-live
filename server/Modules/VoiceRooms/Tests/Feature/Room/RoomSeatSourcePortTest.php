<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use Modules\VoiceRooms\Contracts\RoomSeatSource;
use Modules\VoiceRooms\Services\NullRoomSeatSource;
use Modules\VoiceRooms\Support\RoomMicImages;
use Illuminate\Support\Facades\DB;
use Modules\VoiceRooms\Entities\Room;
use Modules\VoiceRooms\Http\Resources\Api\V1\RoomResource;
use Tests\TestCase;

/**
 * The seat a room wears comes from a port the feature that sells seats binds; without it the room carries `mic_images: null` and the app draws the
 * general pictures. The rooms name no feature of the seats.
 */
class RoomSeatSourcePortTest extends TestCase
{
    private function bind(?array $answer): void
    {
        $this->app->instance(RoomSeatSource::class, new class($answer) implements RoomSeatSource {
            public function __construct(private ?array $answer)
            {
            }

            public function current(int $roomId): ?array
            {
                return $this->answer === null ? null : $this->answer + ['room' => $roomId];
            }

            public function currentMany(array $roomIds): array
            {
                return $this->answer === null ? [] : array_fill_keys($roomIds, $this->answer);
            }
        });
    }

    public function test_the_rooms_bind_the_null_source_by_default_and_it_answers_none(): void
    {
        $null = new NullRoomSeatSource();
        $this->assertNull($null->current(1));
        $this->assertSame([], $null->currentMany([1, 2]));

        $this->app->bind(RoomSeatSource::class, NullRoomSeatSource::class);
        $this->assertInstanceOf(NullRoomSeatSource::class, app(RoomSeatSource::class));
    }

    public function test_without_a_seat_source_the_payload_part_is_null(): void
    {
        $this->app->instance(RoomSeatSource::class, new NullRoomSeatSource());

        $this->assertNull(RoomMicImages::of(77));
    }

    public function test_a_bound_source_gives_the_two_pictures_of_the_room(): void
    {
        $this->bind(['open' => 'files/seats/open.png', 'close' => 'files/seats/close.png']);

        $this->assertSame(['open' => 'files/seats/open.png', 'close' => 'files/seats/close.png'], RoomMicImages::of(77), 'exactly the two pictures, nothing else of the answer');
    }

    public function test_a_half_answer_is_no_answer(): void
    {
        foreach ([['open' => 'a.png'], ['close' => 'b.png'], ['open' => '', 'close' => 'b.png'], ['open' => 'a.png', 'close' => '']] as $answer) {
            $this->bind($answer);
            $this->assertNull(RoomMicImages::of(1), json_encode($answer));
        }
    }

    public function test_both_room_resources_carry_the_key_through_the_one_helper(): void
    {
        foreach (['EnterRoomCollection', 'RoomResource'] as $resource) {
            $src = (string) file_get_contents(base_path("Modules/VoiceRooms/Http/Resources/Api/V1/{$resource}.php"));
            $this->assertStringContainsString("'mic_images'", $src, $resource);
            $this->assertStringContainsString('RoomMicImages::of((int) $this->id)', $src, $resource);
        }
    }

    public function test_the_rooms_name_no_other_feature_for_the_seat(): void
    {
        foreach (['Contracts/RoomSeatSource.php', 'Services/NullRoomSeatSource.php', 'Support/RoomMicImages.php'] as $file) {
            $src = (string) file_get_contents(base_path("Modules/VoiceRooms/{$file}"));
            $this->assertStringNotContainsString('RoomBackgrounds', $src, $file);
            $this->assertStringNotContainsString('Mall', $src, $file);
        }
    }

    /** a source that reads the database: one query per call, whatever it is asked */
    private function dbSource(): RoomSeatSource
    {
        return new class implements RoomSeatSource {
            public int $singles = 0;
            public int $manys = 0;

            public function current(int $roomId): ?array
            {
                $this->singles++;
                DB::table('rooms')->where('id', $roomId)->value('id');

                return ['open' => 'o.png', 'close' => 'c.png'];
            }

            public function currentMany(array $roomIds): array
            {
                $this->manys++;
                DB::table('rooms')->whereIn('id', $roomIds)->pluck('id');

                return array_fill_keys($roomIds, ['open' => 'o.png', 'close' => 'c.png']);
            }
        };
    }

    public function test_a_list_of_rooms_reads_the_seats_in_one_query_whatever_its_size(): void
    {
        foreach ([3, 30] as $count) {
            $source = $this->dbSource();
            $this->app->instance(RoomSeatSource::class, $source);
            request()->attributes->remove('room_mic_images');
            $rooms = collect(range(1, $count))->map(fn ($i) => (new Room())->forceFill(['id' => 900000 + $i]));

            DB::enableQueryLog();
            DB::flushQueryLog();
            RoomResource::collection($rooms);
            $answers = $rooms->map(fn ($room) => RoomMicImages::of($room->id))->all();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            $this->assertSame(1, $queries, "{$count} rooms: one read for the page");
            $this->assertSame(1, $source->manys, "{$count} rooms: asked once");
            $this->assertSame(0, $source->singles, "{$count} rooms: no card asked on its own");
            $this->assertSame(['open' => 'o.png', 'close' => 'c.png'], $answers[0]);
        }
    }

    public function test_a_page_of_a_paginator_is_read_once_too(): void
    {
        $source = $this->dbSource();
        $this->app->instance(RoomSeatSource::class, $source);
        request()->attributes->remove('room_mic_images');
        $page = new \Illuminate\Pagination\LengthAwarePaginator(collect(range(1, 5))->map(fn ($i) => (new Room())->forceFill(['id' => 910000 + $i])), 5, 5);

        RoomResource::collection($page);
        foreach ($page->items() as $room) {
            RoomMicImages::of($room->id);
        }

        $this->assertSame([1, 0], [$source->manys, $source->singles]);
    }

    /** a source where only the rooms listed own a seat; it counts how it is asked and reads the database once per call */
    private function sparseSource(array $withSeat): RoomSeatSource
    {
        return new class($withSeat) implements RoomSeatSource {
            public int $singles = 0;
            public int $manys = 0;

            public function __construct(private array $withSeat)
            {
            }

            public function current(int $roomId): ?array
            {
                $this->singles++;
                DB::table('rooms')->where('id', $roomId)->value('id');

                return in_array($roomId, $this->withSeat, true) ? ['open' => 'o.png', 'close' => 'c.png'] : null;
            }

            public function currentMany(array $roomIds): array
            {
                $this->manys++;
                DB::table('rooms')->whereIn('id', $roomIds)->pluck('id');

                return array_fill_keys(array_values(array_intersect($roomIds, $this->withSeat)), ['open' => 'o.png', 'close' => 'c.png']);
            }
        };
    }

    public function test_a_room_with_no_seat_in_a_page_is_answered_null_from_the_same_read(): void
    {
        $source = $this->sparseSource([920002]);
        $this->app->instance(RoomSeatSource::class, $source);
        request()->attributes->remove('room_mic_images');

        RoomMicImages::preload([920001, 920002]);

        $this->assertNull(RoomMicImages::of(920001), 'no seat of its own');
        $this->assertSame(['open' => 'o.png', 'close' => 'c.png'], RoomMicImages::of(920002));
        $this->assertSame([1, 0], [$source->manys, $source->singles], 'the no-seat room is not asked again on its own');
    }

    public function test_a_list_where_most_rooms_have_no_seat_costs_a_fixed_number_of_queries(): void
    {
        foreach ([3, 30] as $count) {
            $source = $this->sparseSource([940001]);
            $this->app->instance(RoomSeatSource::class, $source);
            request()->attributes->remove('room_mic_images');
            $rooms = collect(range(1, $count))->map(fn ($i) => (new Room())->forceFill(['id' => 940000 + $i]));

            DB::enableQueryLog();
            DB::flushQueryLog();
            RoomResource::collection($rooms);
            $answers = $rooms->map(fn ($room) => RoomMicImages::of($room->id))->all();
            $queries = count(DB::getQueryLog());
            DB::disableQueryLog();

            $this->assertSame(1, $queries, "{$count} rooms, one with a seat: one read");
            $this->assertSame(0, $source->singles, "{$count} rooms: the seatless ones never ask on their own");
            $this->assertNotNull($answers[0]);
            $this->assertNull($answers[$count - 1]);
        }
    }

    public function test_the_answers_of_one_request_are_not_kept_for_the_next(): void
    {
        $this->app->instance(RoomSeatSource::class, $this->dbSource());
        request()->attributes->remove('room_mic_images');
        RoomMicImages::preload([930001]);

        $this->assertNotNull(request()->attributes->get('room_mic_images'), 'kept on the request');
        $this->assertStringNotContainsString('static array', (string) file_get_contents(base_path('Modules/VoiceRooms/Support/RoomMicImages.php')), 'not in a static of the worker');
    }

    public function test_the_null_source_answers_no_room_in_a_page(): void
    {
        $this->assertSame([], (new NullRoomSeatSource())->currentMany([1, 2, 3]));
    }
}
