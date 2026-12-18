<?php

declare(strict_types=1);

namespace Tests\Unit\Streams;

use App\Contracts\GiftRooms;
use App\Support\Gifts\GiftRoom;
use App\Support\NullPorts\NullGiftRooms;
use App\Support\NullPorts\NullStreamEngine;
use App\Support\NullPorts\NullStreamPkBattles;
use PHPUnit\Framework\TestCase;

/**
 * A server with nobody on the other side of a port: the engine answers null and says it did not deliver; no gift place exists (the sender refuses
 * a room gift before a coin moves); no place is in a PK battle and nothing is scored. Nothing is computed or written by any Null answer.
 */
final class NullStreamPortsAnswerNothingTest extends TestCase
{
    public function test_the_null_engine_answers_null_and_reports_not_delivered_on_every_call_that_has_an_outcome(): void
    {
        $engine = new NullStreamEngine();
        $expect = ['delivered' => false, 'reason' => 'no_engine', 'status' => null];

        $calls = [
            fn (&$o) => $engine->generateStreamToken('1', 'r', null, null, null, [], $o),
            fn (&$o) => $engine->getRoomSeats('r', $o),
            fn (&$o) => $engine->getRoomStage('r', $o),
            fn (&$o) => $engine->streamSendData('r', '{}', null, $o),
            fn (&$o) => $engine->kickUser('r', '1', $o),
            fn (&$o) => $engine->forbidStream('r', '1', $o),
            fn (&$o) => $engine->setChatBans('r', [], $o),
            fn (&$o) => $engine->banUser('1', 'r', null, null, $o),
            fn (&$o) => $engine->unbanUser('1', 'r', $o),
            fn (&$o) => $engine->sendPkScore('b', 'a', 1, 'k', [], $o),
            fn (&$o) => $engine->getPkRoomBattle('r', $o),
        ];
        foreach ($calls as $i => $call) {
            $outcome = null;
            $this->assertNull($call($outcome), "call {$i} answers null");
            $this->assertSame($expect, $outcome, "call {$i} says it was not delivered");
        }

        foreach ([$engine->streamData(), $engine->listRooms(), $engine->getRoomInfo('r'), $engine->closeRoom('r'), $engine->listBans(), $engine->getProjectInfo(), $engine->getCall('c')] as $answer) {
            $this->assertNull($answer);
        }
    }

    public function test_the_null_pk_port_has_no_battle_and_scores_nothing(): void
    {
        $pk = new NullStreamPkBattles();

        $this->assertSame([false, null], $pk->resolveForGift(7));
        $this->assertFalse($pk->shouldSpeculativelyRecover(7));
        $this->assertNull($pk->activeBattleId(7));
        $this->assertNull($pk->activeBattleById(9));
        $this->assertNull($pk->dispatchScore(7, 5, 'u', '1', 'n', 'a', null, 1, ['2']));
    }

    public function test_the_null_gift_port_finds_no_place_and_touches_nothing(): void
    {
        $null = new NullGiftRooms();
        $room = new GiftRoom(id: 1, uid: 2, type: 'audio', mode: null, name: 'n', cover: 'c', hasPassword: false, passwordSet: false, charismaOn: false, session: 100, lifetimeDiamonds: 5);

        foreach ([GiftRooms::KIND_ROOM, GiftRooms::KIND_LIVE] as $kind) {
            $this->assertNull($null->find(2, 1, $kind));
            $this->assertNull($null->find(null, 1, $kind));
            $this->assertNull($null->findWithMics(2, 1, $kind));
            $this->assertNull($null->findForHistory(1, $kind));
            $this->assertNull($null->resolveId(1, $kind));
            $this->assertSame([], $null->names([1, 2], $kind));
            $null->incrementSession(1, 50, $kind);
            $null->creditTopUser(1, 2, 30, $kind);
            $null->levelUp(1, 30, $kind);
            $null->publish(1, 2, ['{}'], $kind);
        }

        $null->addSession($room, 250);
        $null->refreshLifetime($room);
        $null->giftSettled($room, 2, 250);

        $this->assertEquals(100, $room->session, 'the session total of the place is not touched');
        $this->assertSame(5, $room->lifetimeDiamonds);
    }
}
