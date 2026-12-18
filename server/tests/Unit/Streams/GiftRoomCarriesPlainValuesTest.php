<?php

declare(strict_types=1);

namespace Tests\Unit\Streams;

use App\Contracts\GiftRooms;
use App\Support\Gifts\GiftRoom;
use PHPUnit\Framework\TestCase;

/**
 * The place a gift goes to, as the sender sees it (it moved from the voice rooms to the base with the port, 12-12): plain values, three lazy answers asked at
 * most once, the PK verdict of either kind, and the figure the frames print. No figure of money is computed here.
 */
final class GiftRoomCarriesPlainValuesTest extends TestCase
{
    private function room(array $over = []): GiftRoom
    {
        return new GiftRoom(...($over + ['id' => 5, 'uid' => 9, 'type' => 'audio', 'mode' => 3, 'name' => 'Room', 'cover' => 'c.png', 'hasPassword' => false, 'passwordSet' => false, 'charismaOn' => true]));
    }

    public function test_it_is_a_room_by_default_and_the_session_figures_start_at_zero(): void
    {
        $room = $this->room();

        $this->assertSame(GiftRooms::KIND_ROOM, $room->kind);
        $this->assertSame(0, $room->session);
        $this->assertSame(0, $room->lifetimeDiamonds);
        $this->assertSame([], $room->micPositions);
        $this->assertNull($room->model);
        $this->assertSame(GiftRooms::KIND_LIVE, $this->room(['kind' => GiftRooms::KIND_LIVE])->kind);
    }

    public function test_every_lazy_answer_is_asked_once_and_remembered(): void
    {
        $asked = ['lastPk' => 0, 'sessionPk' => 0, 'background' => 0, 'owner' => 0];
        $room = $this->room([
            'lastPk' => function () use (&$asked) { $asked['lastPk']++; return false; },
            'sessionPk' => function () use (&$asked) { $asked['sessionPk']++; return true; },
            'background' => function () use (&$asked) { $asked['background']++; return 'bg.png'; },
            'owner' => function () use (&$asked) { $asked['owner']++; return 777; },
        ]);

        for ($i = 0; $i < 3; $i++) {
            $this->assertFalse($room->lastPk());
            $this->assertTrue($room->inPk());
            $this->assertSame('bg.png', $room->background());
            $this->assertSame(777, $room->ownerUid());
        }

        $this->assertSame(['lastPk' => 1, 'sessionPk' => 1, 'background' => 1, 'owner' => 1], $asked);
    }

    public function test_a_running_mic_team_pk_answers_for_the_room_without_asking_the_session_pk(): void
    {
        $sessionAsked = false;
        $room = $this->room([
            'lastPk' => fn () => true,
            'sessionPk' => function () use (&$sessionAsked) { $sessionAsked = true; return false; },
        ]);

        $this->assertTrue($room->inPk());
        $this->assertFalse($sessionAsked, 'the second query is not paid when the first one already says yes');
    }

    public function test_with_nothing_to_ask_the_answers_are_the_empty_ones(): void
    {
        $room = $this->room();

        $this->assertFalse($room->lastPk());
        $this->assertFalse($room->inPk());
        $this->assertSame('', $room->background());
        $this->assertSame(0, $room->ownerUid());
    }

    public function test_the_session_string_is_the_lifetime_diamonds_abbreviated(): void
    {
        $this->assertSame('1.2K', $this->room(['lifetimeDiamonds' => 1234])->sessionString());
        $this->assertSame('999', $this->room(['lifetimeDiamonds' => 999])->sessionString());
        $this->assertSame('2M', $this->room(['lifetimeDiamonds' => 2000000])->sessionString());
    }

    public function test_the_figures_the_send_writes_into_it_stay_in_it(): void
    {
        $room = $this->room();
        $room->session = 350.5;
        $room->lifetimeDiamonds = 10;

        $this->assertEquals(350.5, $room->session);
        $this->assertSame(10, $room->lifetimeDiamonds);
    }
}
