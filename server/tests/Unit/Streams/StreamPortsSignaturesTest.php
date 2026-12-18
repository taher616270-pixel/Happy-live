<?php

declare(strict_types=1);

namespace Tests\Unit\Streams;

use App\Contracts\GiftRooms;
use App\Contracts\StreamEngine;
use App\Contracts\StreamPkBattles;
use App\Support\NullPorts\NullGiftRooms;
use App\Support\NullPorts\NullStreamEngine;
use App\Support\NullPorts\NullStreamPkBattles;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The three ports the engine clients, the gift senders and the PK add-ons share (D2 12-12: they left the voice rooms for the base) are the
 * SAME contracts they were: every method, parameter, default, by-reference flag and return type, and the two gift place kinds. The golden file
 * `tests/Fixtures/stream-ports-signatures.json` was cut from the rooms' own interfaces (voice_rooms 1.5.233) and checked identical to them; a
 * change to a port is a change of that file in the same commit, read by the reviewer. The Null answer of each port implements every method.
 */
final class StreamPortsSignaturesTest extends TestCase
{
    private const PORTS = [
        'StreamEngine' => [StreamEngine::class, NullStreamEngine::class],
        'StreamPkBattles' => [StreamPkBattles::class, NullStreamPkBattles::class],
        'GiftRooms' => [GiftRooms::class, NullGiftRooms::class],
    ];

    /** @return array<string, array{0: string}> */
    public static function ports(): array
    {
        return array_map(fn (string $name) => [$name], array_combine(array_keys(self::PORTS), array_keys(self::PORTS)));
    }

    /** @return array{methods: array<string,string>, constants: array<string,mixed>} */
    private static function signatures(string $class): array
    {
        $reflection = new \ReflectionClass($class);
        $methods = [];
        foreach ($reflection->getMethods() as $method) {
            $params = [];
            foreach ($method->getParameters() as $p) {
                $s = ($p->getType() ? (string) $p->getType() . ' ' : '') . ($p->isPassedByReference() ? '&' : '') . '$' . $p->getName();
                if ($p->isDefaultValueAvailable()) {
                    $s .= ' = ' . var_export($p->getDefaultValue(), true);
                }
                $params[] = $s;
            }
            $methods[$method->getName()] = '(' . implode(', ', $params) . ')' . ($method->getReturnType() ? ': ' . $method->getReturnType() : '');
        }

        return ['methods' => $methods, 'constants' => $reflection->getConstants()];
    }

    #[DataProvider('ports')]
    public function test_the_port_is_the_one_the_rooms_had(string $name): void
    {
        $golden = json_decode((string) file_get_contents(dirname(__DIR__, 2) . '/Fixtures/stream-ports-signatures.json'), true, 512, JSON_THROW_ON_ERROR);
        $now = json_decode(str_replace('App\\\\Support\\\\Gifts\\\\GiftRoom', 'GiftRoom', json_encode(self::signatures(self::PORTS[$name][0]))), true);

        $this->assertSame($golden[$name]['methods'], $now['methods'], $name . ': the methods, in the order the rooms declared them');
        $this->assertSame($golden[$name]['constants'], $now['constants'], $name . ': the constants');
    }

    #[DataProvider('ports')]
    public function test_the_null_answer_implements_every_method_of_its_port(string $name): void
    {
        [$port, $null] = self::PORTS[$name];

        $this->assertTrue(is_a($null, $port, true));
        $this->assertSame(array_keys(self::signatures($port)['methods']), array_keys(self::signatures($null)['methods']));
        $this->assertSame(self::signatures($port)['methods'], self::signatures($null)['methods'], 'the Null answer has the signature of the port, not a nearby one');
    }

    public function test_the_gift_place_kinds_are_the_two_the_senders_and_the_owners_name(): void
    {
        $this->assertSame('room', GiftRooms::KIND_ROOM);
        $this->assertSame('live', GiftRooms::KIND_LIVE);
    }
}
