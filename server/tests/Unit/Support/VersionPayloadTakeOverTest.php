<?php

declare(strict_types=1);

namespace Tests\Unit\Support;

use App\Support\VersionPayload;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * A feature that took over what an older version of another feature registers (the voice rooms and `default_room_background`): the key changes owner
 * and closure whichever of the two providers boots first, the older owner's register is ignored with one warning and its closure never runs, a key
 * nobody took over keeps the old rule (a second owner is a LogicException), and no other key is touched.
 */
class VersionPayloadTakeOverTest extends TestCase
{
    private const K = 'default_room_background';

    private mixed $parts;

    private mixed $taken;

    private mixed $warned;

    protected function setUp(): void
    {
        parent::setUp();
        $this->parts = $this->prop('parts')->getValue();
        $this->taken = $this->prop('taken')->getValue();
        $this->warned = $this->prop('warned')->getValue();
        VersionPayload::flush();
    }

    protected function tearDown(): void
    {
        $this->prop('parts')->setValue(null, $this->parts);
        $this->prop('taken')->setValue(null, $this->taken);
        $this->prop('warned')->setValue(null, $this->warned);
        parent::tearDown();
    }

    private function prop(string $name): \ReflectionProperty
    {
        $p = new \ReflectionProperty(VersionPayload::class, $name);
        $p->setAccessible(true);

        return $p;
    }

    /** the answer of the closure the key holds, whatever the switch of its owner says */
    private function answer(string $key): mixed
    {
        return ($this->prop('parts')->getValue()[$key]['fn'])();
    }

    public function test_the_key_moves_to_the_new_owner_and_its_closure_is_replaced(): void
    {
        VersionPayload::register(self::K, 'room_backgrounds', fn () => 'old');
        VersionPayload::takeOver(self::K, 'voice_rooms', fn () => 'new');

        $this->assertSame('new', $this->answer(self::K));
        $this->assertSame('voice_rooms', VersionPayload::registered()[self::K]);
    }

    public function test_the_older_provider_booting_after_the_take_over_is_ignored_with_one_warning(): void
    {
        Log::spy();
        $ran = 0;
        VersionPayload::takeOver(self::K, 'voice_rooms', fn () => 'new');

        VersionPayload::register(self::K, 'room_backgrounds', function () use (&$ran) {
            $ran++;

            return 'old';
        });
        VersionPayload::register(self::K, 'room_backgrounds', fn () => 'old again');

        $this->assertSame('new', $this->answer(self::K));
        $this->assertSame('voice_rooms', VersionPayload::registered()[self::K]);
        $this->assertSame(0, $ran, 'the older closure never runs');
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_the_older_provider_booting_before_the_take_over_is_replaced_and_the_warning_comes_when_it_registers_again(): void
    {
        Log::spy();
        $ran = 0;
        VersionPayload::register(self::K, 'room_backgrounds', function () use (&$ran) {
            $ran++;

            return 'old';
        });
        VersionPayload::takeOver(self::K, 'voice_rooms', fn () => 'new');
        Log::shouldNotHaveReceived('warning');

        VersionPayload::register(self::K, 'room_backgrounds', fn () => 'old again');

        $this->assertSame('new', $this->answer(self::K));
        $this->assertSame('voice_rooms', VersionPayload::registered()[self::K]);
        $this->assertSame(0, $ran);
        Log::shouldHaveReceived('warning')->once();
    }

    public function test_the_owner_that_took_the_key_can_register_it_again_quietly(): void
    {
        Log::spy();
        VersionPayload::takeOver(self::K, 'voice_rooms', fn () => 'new');
        VersionPayload::register(self::K, 'voice_rooms', fn () => 'newer still');

        $this->assertSame('newer still', $this->answer(self::K));
        Log::shouldNotHaveReceived('warning');
    }

    public function test_a_key_nobody_took_over_is_a_plain_register(): void
    {
        VersionPayload::register('zz_free_key', 'one_feature', fn () => 'x', public: true);

        $this->assertSame('x', $this->answer('zz_free_key'));
    }

    public function test_a_key_nobody_took_over_still_refuses_a_second_owner(): void
    {
        VersionPayload::register('zz_plain_key', 'one_feature', fn () => 'one', public: true);
        VersionPayload::takeOver(self::K, 'voice_rooms', fn () => 'new');

        $this->expectException(\LogicException::class);
        VersionPayload::register('zz_plain_key', 'two_feature', fn () => 'two', public: true);
    }

    public function test_no_other_key_is_touched(): void
    {
        VersionPayload::register(self::K, 'room_backgrounds', fn () => 'old');
        VersionPayload::register('zz_other_key', 'room_backgrounds', fn () => 'other', public: true);

        VersionPayload::takeOver(self::K, 'voice_rooms', fn () => 'new');

        $this->assertSame('other', $this->answer('zz_other_key'));
        $this->assertSame('room_backgrounds', VersionPayload::registered()['zz_other_key']);
    }

    public function test_flush_forgets_what_was_taken(): void
    {
        VersionPayload::takeOver(self::K, 'voice_rooms', fn () => 'new');
        VersionPayload::flush();

        VersionPayload::register(self::K, 'room_backgrounds', fn () => 'old');
        $this->assertSame('old', $this->answer(self::K));
        $this->expectException(\LogicException::class);
        VersionPayload::register(self::K, 'third_feature', fn () => 'third');
    }

    public function test_a_move_the_base_does_not_list_is_refused(): void
    {
        foreach ([
            ['zz_any_key', 'voice_rooms'],                    // a key nobody may take
            [self::K, 'a_third_party_feature'],               // the listed key, an owner that is not the listed one
            [self::K, 'room_backgrounds'],                    // the old owner taking it back
            ['cache_update.some_key', 'voice_rooms'],
        ] as [$key, $owner]) {
            try {
                VersionPayload::takeOver($key, $owner, fn () => 'stolen');
                $this->fail("{$owner} took {$key}");
            } catch (\LogicException $e) {
                $this->assertStringContainsString('may not take it over', $e->getMessage());
            }
        }
        $this->assertSame([], $this->prop('parts')->getValue(), 'a refused move registers nothing');
        $this->assertSame([], $this->prop('taken')->getValue());
    }

    public function test_a_refused_move_leaves_the_owner_of_the_key_where_it_was(): void
    {
        VersionPayload::register('zz_plain_key', 'one_feature', fn () => 'one', public: true);

        try {
            VersionPayload::takeOver('zz_plain_key', 'two_feature', fn () => 'stolen');
        } catch (\LogicException) {
        }

        $this->assertSame('one', $this->answer('zz_plain_key'));
        $this->assertSame('one_feature', $this->prop('parts')->getValue()['zz_plain_key']['owner']);
    }
}
