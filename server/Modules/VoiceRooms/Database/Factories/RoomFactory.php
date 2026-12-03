<?php

namespace Modules\VoiceRooms\Database\Factories;

use Modules\VoiceRooms\Helpers\RoomHelper;
use Modules\VoiceRooms\Entities\Room;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\Modules\VoiceRooms\Entities\Room>
 *
 * REACHABILITY, measured 2026-09-15: Modules\VoiceRooms\Entities\Room does NOT use HasFactory,
 * so `Room::factory()` raises BadMethodCallException and nothing in the suite
 * can reach this file through the normal route. The five call sites
 * (LuckyGiftV4ConcurrencyTest:275, LuckyGiftV4ConcurrencyTest2:513,
 * SendLuckyGiftRaceConditionTest:96, PhaseAPerfCacheTest:160, and
 * SendLuckyGiftRaceConditionTest.PEST.php:75 which phpunit.xml does not even
 * collect - the suffix is Test.php) all die earlier for their own reasons, so
 * the defects below were never observed, only read off the schema. Adding
 * `use HasFactory` to the model is an app/ change and is not made here.
 */
class RoomFactory extends Factory
{


    protected $model = Room::class;
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // rooms.numid is UNIQUE (rooms_numid_unique, added by
            // 2026_08_19_122000_add_unique_numid_to_rooms) and the room number
            // its owner shares publicly. It used to be
            // faker->unique()->numberBetween(1000, 9999): a 9,000-value pool
            // behind a unique index - measured 12,013 collisions in 20,000
            // draws - and faker's unique() memory resets with the container on
            // every test while the rows stay. The number now comes from the
            // same generator production uses, which checks the table instead
            // of remembering draws, so the factory cannot drift away from the
            // format the app issues either.
            'numid' => fn () => RoomHelper::generateUniqueNumid(),
            // rooms.uid is bigint unsigned NOT NULL with no default and is the
            // room owner; this line was commented out, so any create() that
            // did not pass uid produced an insert error or, without strict
            // mode, a room owned by nobody. All five current call sites pass
            // uid, and Laravel replaces an overridden key before it expands
            // the defaults, so restoring it creates no extra user for them.
            'uid' => User::factory(),
            'room_status' => $this->faker->numberBetween(1, 4),
            'room_name' => $this->faker->word(),
            'room_cover' => $this->faker->imageUrl(),
            'room_description' => $this->faker->sentence(),
            'room_pass' => $this->faker->password(),
            'room_class' => $this->faker->numberBetween(1, 10),
            'room_type' => $this->faker->numberBetween(1, 10),
            'room_welcome' => $this->faker->sentence(),
            'room_visitor' => $this->faker->numberBetween(0, 50),
            'room_speak' => $this->faker->sentence(),
            'room_sound' => $this->faker->sentence(),
            'room_black' => $this->faker->sentence(),
            'ranking' => $this->faker->numberBetween(1, 100),
            'is_popular' => $this->faker->boolean(),
            'secret_chat' => $this->faker->boolean(),
            'is_top' => $this->faker->boolean(),
            'sort' => $this->faker->numberBetween(1, 10),
            // rooms.room_background is int unsigned - the id of a background
            // image, not a URL. faker->imageUrl() is a string and strict mode
            // rejects the insert outright. A fresh room has no background.
            'room_background' => null,

            'is_afk' => $this->faker->boolean(),
            'hot' => $this->faker->boolean(),
            'room_judge' => $this->faker->sentence(),
            'microphone' => $this->faker->sentence(),
            'is_prohibit_sound' => $this->faker->boolean(),
            'is_recommended' => $this->faker->boolean(),
            'play_num' => $this->faker->boolean(),
            'free_mic' => $this->faker->boolean(),
            'total_game_coins' => $this->faker->numberBetween(0, 50)
        ];

    }
}
