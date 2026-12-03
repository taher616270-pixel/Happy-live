<?php

declare(strict_types=1);

namespace Tests\Feature\Support;

use App\Contracts\IdentityAttributeSink;
use App\Contracts\IdentityAttributeSource;
use App\Jobs\PushIdentityAttributesJob;
use App\Models\Setting;
use App\Models\User;
use App\Support\IdentityAttributes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class IdentityAttributesTest extends TestCase
{
    use DatabaseTransactions;

    private array $savedSources;
    private array $savedSinks;

    protected function setUp(): void
    {
        parent::setUp();
        $this->savedSources = (new \ReflectionProperty(IdentityAttributes::class, 'sources'))->getValue();
        $this->savedSinks = (new \ReflectionProperty(IdentityAttributes::class, 'sinks'))->getValue();
        (new \ReflectionProperty(IdentityAttributes::class, 'sources'))->setValue(null, []);
        (new \ReflectionProperty(IdentityAttributes::class, 'sinks'))->setValue(null, []);
        $this->sendSwitch('1');
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(IdentityAttributes::class, 'sources'))->setValue(null, $this->savedSources);
        (new \ReflectionProperty(IdentityAttributes::class, 'sinks'))->setValue(null, $this->savedSinks);
        parent::tearDown();
    }

    private function sendSwitch(?string $value): void
    {
        Setting::query()->where('key', IdentityAttributes::SWITCH_KEY)->delete();
        if ($value !== null) {
            Setting::query()->create(['key' => IdentityAttributes::SWITCH_KEY, 'value' => $value]);
        }
        \App\Helpers\Common::forgetSettingCaches(IdentityAttributes::SWITCH_KEY);
    }

    private function user(): User
    {
        return User::factory()->create(['name' => 'Ali']);
    }

    /** no name and no picture: the profile feature gives a new user a letter picture, so it is taken off where the table is */
    private function withoutNameOrPicture(User $u): void
    {
        DB::table('users')->where('id', $u->id)->update(['name' => '']);
        if (\Illuminate\Support\Facades\Schema::hasTable('profiles')) {
            DB::table('profiles')->where('user_id', $u->id)->update(['avatar' => null]);
        }
    }

    private function source(string $key, mixed $value, ?\Closure $onRead = null): IdentityAttributeSource
    {
        return new class($key, $value, $onRead) implements IdentityAttributeSource {
            public function __construct(private string $k, private mixed $v, private ?\Closure $onRead) {}

            public function key(): string
            {
                return $this->k;
            }

            public function valuesFor(array $userIds): array
            {
                if ($this->onRead) {
                    ($this->onRead)($userIds);
                }
                if ($this->v instanceof \Throwable) {
                    throw $this->v;
                }

                return array_fill_keys($userIds, $this->v);
            }
        };
    }

    private function sink(bool $enabled = true, ?array $answer = ['rooms' => 1], bool $delivered = true, ?int $status = 200, ?\Closure $onPut = null): IdentityAttributeSink
    {
        return new class($enabled, $answer, $delivered, $status, $onPut) implements IdentityAttributeSink {
            public array $puts = [];

            public function __construct(private bool $on, private ?array $answer, private bool $delivered, private ?int $status, private ?\Closure $onPut) {}

            public function isEnabled(): bool
            {
                return $this->on;
            }

            public function putUserAttributes(string $identity, array $attrs, ?array &$outcome): ?array
            {
                $this->puts[] = [$identity, $attrs];
                if ($this->onPut) {
                    ($this->onPut)();
                }
                $outcome = ['delivered' => $this->delivered, 'reason' => $this->delivered ? 'ok' : 'http_error', 'status' => $this->status];

                return $this->answer;
            }
        };
    }

    // ---- limits

    public function test_a_key_the_engine_would_refuse_is_dropped_before_sending_and_the_rest_goes(): void
    {
        $u = $this->user();
        foreach (['toolongkey' => 'x', '_hidden' => 'x', 'Upper' => 'x', "ok\n" => 'x', 'good' => 'v'] as $k => $v) {
            IdentityAttributes::source('t' . $k, $this->source($k, $v));
        }

        $got = IdentityAttributes::forToken($u->id);

        $this->assertArrayHasKey('good', $got);
        foreach (['toolongkey', '_hidden', 'Upper', "ok\n"] as $bad) {
            $this->assertArrayNotHasKey($bad, $got);
        }
    }

    public function test_the_key_limit_is_eight_characters_exactly(): void
    {
        $u = $this->user();
        IdentityAttributes::source('a', $this->source('eightchr', 'v'));
        IdentityAttributes::source('b', $this->source('ninechars', 'v'));

        $got = IdentityAttributes::forToken($u->id);

        $this->assertArrayHasKey('eightchr', $got);
        $this->assertArrayNotHasKey('ninechars', $got);
    }

    public function test_a_value_of_128_bytes_stays_and_129_goes_counted_in_bytes_not_letters(): void
    {
        $u = $this->user();
        IdentityAttributes::source('a', $this->source('v128', str_repeat('a', 128)));
        IdentityAttributes::source('b', $this->source('v129', str_repeat('a', 129)));
        // 64 arabic letters = 128 bytes, 65 = 130 bytes: 65 letters is under 128 characters and still too big
        IdentityAttributes::source('c', $this->source('ar64', str_repeat('م', 64)));
        IdentityAttributes::source('d', $this->source('ar65', str_repeat('م', 65)));

        $got = IdentityAttributes::forToken($u->id);

        $this->assertArrayHasKey('v128', $got);
        $this->assertArrayNotHasKey('v129', $got);
        $this->assertArrayHasKey('ar64', $got);
        $this->assertArrayNotHasKey('ar65', $got);
    }

    public function test_at_most_24_keys_the_last_registered_go_first(): void
    {
        $u = $this->user();
        for ($i = 1; $i <= 30; $i++) {
            IdentityAttributes::source('o' . $i, $this->source('k' . $i, '1'));
        }

        $got = IdentityAttributes::forToken($u->id);

        $this->assertCount(24, $got);
        $this->assertArrayHasKey('name', $got);
        // the base's own keys are name, and avatar where a feature keeps pictures: the sources take what is left of the 24
        $base = count(array_filter(array_keys($got), fn ($k) => ! str_starts_with($k, 'k')));
        $this->assertContains($base, [1, 2]);
        $room = 24 - $base;
        $this->assertArrayHasKey('k' . $room, $got);
        $this->assertArrayNotHasKey('k' . ($room + 1), $got);
    }

    public function test_the_total_stays_under_1024_bytes(): void
    {
        $u = $this->user();
        for ($i = 1; $i <= 10; $i++) {
            IdentityAttributes::source('o' . $i, $this->source('k' . $i, str_repeat('a', 120)));
        }

        $got = IdentityAttributes::forToken($u->id);

        $total = 0;
        foreach ($got as $k => $v) {
            $total += strlen($k) + strlen($v);
        }
        $this->assertLessThanOrEqual(1024, $total);
        $this->assertArrayHasKey('k1', $got);
        $this->assertArrayNotHasKey('k10', $got);
    }

    public function test_values_that_are_not_strings_or_are_empty_are_dropped(): void
    {
        $u = $this->user();
        IdentityAttributes::source('a', $this->source('num', 7));
        IdentityAttributes::source('b', $this->source('empty', ''));
        IdentityAttributes::source('c', $this->source('none', '0'));

        $got = IdentityAttributes::forToken($u->id);

        $this->assertArrayNotHasKey('num', $got);
        $this->assertArrayNotHasKey('empty', $got);
        $this->assertSame('0', $got['none']);
    }

    public function test_a_second_owner_cannot_take_a_key_nor_a_base_key(): void
    {
        IdentityAttributes::source('one', $this->source('vip', '1'));
        IdentityAttributes::source('one', $this->source('vip', '2'));
        $this->expectException(\LogicException::class);
        IdentityAttributes::source('two', $this->source('vip', '3'));
    }

    public function test_the_keys_of_the_base_are_reserved(): void
    {
        $this->expectException(\LogicException::class);
        IdentityAttributes::source('one', $this->source('name', 'x'));
    }

    public function test_a_source_that_throws_loses_only_its_own_key(): void
    {
        $u = $this->user();
        IdentityAttributes::source('a', $this->source('boom', new \RuntimeException('down')));
        IdentityAttributes::source('b', $this->source('fine', '5'));

        $got = IdentityAttributes::forToken($u->id);

        $this->assertArrayNotHasKey('boom', $got);
        $this->assertSame('5', $got['fine']);
        $this->assertSame('Ali', $got['name']);
    }

    public function test_a_closed_receiver_or_a_closed_switch_gives_nothing(): void
    {
        $u = $this->user();
        IdentityAttributes::source('a', $this->source('fine', '5'));

        $this->assertSame([], IdentityAttributes::forToken($u->id, $this->sink(false)));
        $this->assertNotSame([], IdentityAttributes::forToken($u->id, $this->sink(true)));

        $this->sendSwitch(null);
        $this->assertSame([], IdentityAttributes::forToken($u->id, $this->sink(true)));
        $this->sendSwitch('0');
        $this->assertSame([], IdentityAttributes::forToken($u->id));
    }

    public function test_one_read_per_source_for_one_user_or_for_a_busy_one(): void
    {
        $u = $this->user();
        $reads = 0;
        IdentityAttributes::source('a', $this->source('fine', '5', function () use (&$reads) { $reads++; }));

        IdentityAttributes::forToken($u->id);
        $this->assertSame(1, $reads);

        DB::flushQueryLog();
        DB::enableQueryLog();
        IdentityAttributes::forToken($u->id);
        $first = count(DB::getQueryLog());
        for ($i = 0; $i < 10; $i++) {
            $other = $this->user();
            DB::flushQueryLog();
            IdentityAttributes::forToken($other->id);
        }
        $this->assertSame($first, count(DB::getQueryLog()), 'the same number of queries for every user');
        DB::disableQueryLog();
    }

    // ---- changed()

    public function test_ten_changes_in_the_window_are_one_job(): void
    {
        Queue::fake();
        Cache::forget(IdentityAttributes::pendingKey(77));

        for ($i = 0; $i < 10; $i++) {
            IdentityAttributes::changed(77);
        }

        Queue::assertPushed(PushIdentityAttributesJob::class, 1);
    }

    public function test_the_push_waits_for_the_commit_and_never_happens_on_a_rollback(): void
    {
        Queue::fake();
        Cache::forget(IdentityAttributes::pendingKey(78));

        DB::transaction(function () {
            IdentityAttributes::changed(78);
            Queue::assertNothingPushed();
        });
        Queue::assertPushed(PushIdentityAttributesJob::class, 1);

        Queue::fake();
        Cache::forget(IdentityAttributes::pendingKey(79));
        try {
            DB::transaction(function () {
                IdentityAttributes::changed(79);
                throw new \RuntimeException('rolled back');
            });
        } catch (\RuntimeException) {
        }
        Queue::assertNothingPushed();
    }

    public function test_a_closed_switch_schedules_nothing(): void
    {
        Queue::fake();
        $this->sendSwitch(null);
        IdentityAttributes::changed(80);
        Queue::assertNothingPushed();
    }

    public function test_a_queue_that_is_down_does_not_break_the_caller(): void
    {
        Cache::forget(IdentityAttributes::pendingKey(81));
        $this->app->bind(\Illuminate\Contracts\Bus\Dispatcher::class, fn () => throw new \RuntimeException('bus is gone'));

        IdentityAttributes::changed(81);

        $this->assertTrue(true, 'changed() returned');
    }

    // ---- the name of the user

    public function test_a_changed_name_schedules_a_push_and_nothing_else_does(): void
    {
        $u = $this->user();
        Queue::fake();
        Cache::forget(IdentityAttributes::pendingKey($u->id));

        $u->update(['name' => 'Ali']);
        Queue::assertNothingPushed();

        $u->update(['name' => 'Omar']);
        Queue::assertPushed(PushIdentityAttributesJob::class, fn ($j) => $j->userId === $u->id);
    }

    public function test_a_new_user_and_another_column_schedule_nothing(): void
    {
        Queue::fake();
        $u = $this->user();
        Queue::assertNothingPushed();

        $u->update(['online' => 1]);
        Queue::assertNothingPushed();
    }

    // ---- the job

    public function test_the_job_sends_the_whole_state_to_every_open_sink_and_skips_a_closed_one(): void
    {
        $u = $this->user();
        IdentityAttributes::source('a', $this->source('fine', '5'));
        $open = $this->sink(true);
        $closed = $this->sink(false);
        IdentityAttributes::sink('r', $open);
        IdentityAttributes::sink('l', $closed);

        (new PushIdentityAttributesJob($u->id))->handle();

        $this->assertCount(1, $open->puts);
        $this->assertSame((string) $u->id, $open->puts[0][0]);
        $this->assertSame('5', $open->puts[0][1]['fine']);
        $this->assertCount(0, $closed->puts);
    }

    public function test_the_job_frees_the_debounce_first_so_a_change_during_the_push_is_not_lost(): void
    {
        $u = $this->user();
        Cache::put(IdentityAttributes::pendingKey($u->id), 1, 60);
        $seen = null;
        IdentityAttributes::sink('r', $this->sink(true, ['rooms' => 1], true, 200, function () use ($u, &$seen) {
            $seen = Cache::has(IdentityAttributes::pendingKey($u->id));
        }));

        (new PushIdentityAttributesJob($u->id))->handle();

        $this->assertFalse($seen);
    }

    public function test_rooms_zero_after_a_token_sends_once_more_and_only_once(): void
    {
        Queue::fake();
        $u = $this->user();
        IdentityAttributes::sink('r', $this->sink(true, ['rooms' => 0]));

        IdentityAttributes::forToken($u->id, IdentityAttributes::sinks()['r']);
        (new PushIdentityAttributesJob($u->id))->handle();
        Queue::assertPushed(PushIdentityAttributesJob::class, fn ($j) => $j->retried === true && $j->userId === $u->id);

        Queue::fake();
        (new PushIdentityAttributesJob($u->id, true))->handle();
        Queue::assertNothingPushed();
    }

    public function test_rooms_zero_for_a_user_with_no_token_is_not_retried(): void
    {
        Queue::fake();
        $u = $this->user();
        Cache::forget(IdentityAttributes::mintedKey($u->id));
        IdentityAttributes::sink('r', $this->sink(true, ['rooms' => 0]));

        (new PushIdentityAttributesJob($u->id))->handle();

        Queue::assertNothingPushed();
    }

    public function test_a_down_engine_makes_the_job_retry_and_a_refusal_does_not(): void
    {
        $u = $this->user();
        IdentityAttributes::sink('r', $this->sink(true, null, false, 503));
        try {
            (new PushIdentityAttributesJob($u->id))->handle();
            $this->fail('a 503 must be retried');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('r', $e->getMessage());
        }

        (new \ReflectionProperty(IdentityAttributes::class, 'sinks'))->setValue(null, []);
        IdentityAttributes::sink('r', $this->sink(true, null, false, 422));
        (new PushIdentityAttributesJob($u->id))->handle();
        $this->assertTrue(true);
    }

    public function test_one_sink_throwing_does_not_stop_the_next_one(): void
    {
        $u = $this->user();
        $bad = $this->sink(true, null, true, 200, fn () => throw new \RuntimeException('x'));
        $good = $this->sink();
        IdentityAttributes::sink('a', $bad);
        IdentityAttributes::sink('b', $good);

        try {
            (new PushIdentityAttributesJob($u->id))->handle();
        } catch (\RuntimeException) {
        }

        $this->assertCount(1, $good->puts);
    }

    public function test_a_dropped_key_is_logged_with_its_name_and_reason(): void
    {
        $u = $this->user();
        $logged = [];
        Log::shouldReceive('error')->andReturnUsing(function ($m, $c = []) use (&$logged) {
            $logged[] = $c;
        });
        Log::shouldReceive('warning', 'info')->andReturnNull();
        IdentityAttributes::source('a', $this->source('toolongkey', 'x'));

        IdentityAttributes::forToken($u->id);

        $this->assertContains(['key' => 'toolongkey', 'why' => 'invalid_key'], $logged);
    }

    // ---- what the engine merges: "" deletes a key

    public function test_a_name_or_a_picture_that_was_emptied_goes_as_an_empty_string_so_the_engine_deletes_it(): void
    {
        $u = $this->user();
        $this->withoutNameOrPicture($u);
        $sink = $this->sink(true);
        IdentityAttributes::sink('r', $sink);
        IdentityAttributes::source('a', $this->source('fine', '5'));

        (new PushIdentityAttributesJob($u->id))->handle();

        $this->assertSame('', $sink->puts[0][1]['name'], 'the name is empty now: the key is deleted over there');
        $this->assertSame('', $sink->puts[0][1]['avatar'], 'no picture: the key is deleted over there');
        $this->assertSame('5', $sink->puts[0][1]['fine']);
    }

    public function test_a_key_that_left_the_map_for_a_limit_goes_as_an_empty_string(): void
    {
        $u = $this->user();
        $sink = $this->sink(true);
        IdentityAttributes::sink('r', $sink);
        // eight keys of 128 bytes are 8 x (key + 128) over 1024: the last one is dropped, and what was sent before for it is deleted
        foreach (['k1', 'k2', 'k3', 'k4', 'k5', 'k6', 'k7', 'k8'] as $key) {
            IdentityAttributes::source('o' . $key, $this->source($key, str_repeat('x', 128)));
        }
        $this->assertArrayNotHasKey('k8', IdentityAttributes::snapshot($u->id), 'the shape of the case: k8 is out of the map');

        (new PushIdentityAttributesJob($u->id))->handle();

        $sent = $sink->puts[0][1];
        $this->assertSame('', $sent['k8']);
        $this->assertSame(str_repeat('x', 128), $sent['k1']);
        $this->assertLessThanOrEqual(IdentityAttributes::MAX_TOTAL_BYTES, strlen(implode('', array_keys($sent))) + strlen(implode('', $sent)), 'the request keeps the limit with the deletions');
    }

    public function test_the_token_carries_values_only_never_a_deletion(): void
    {
        $u = $this->user();
        $this->withoutNameOrPicture($u);
        IdentityAttributes::source('a', $this->source('fine', '5'));

        $this->assertSame(['fine' => '5'], IdentityAttributes::forToken($u->id));
    }

    public function test_the_deletions_never_pass_the_24_keys(): void
    {
        $u = $this->user();
        $sink = $this->sink(true);
        IdentityAttributes::sink('r', $sink);
        for ($i = 1; $i <= 30; $i++) {
            IdentityAttributes::source('o' . $i, $this->source('k' . $i, '1'));
        }

        (new PushIdentityAttributesJob($u->id))->handle();

        $this->assertLessThanOrEqual(IdentityAttributes::MAX_KEYS, count($sink->puts[0][1]));
    }

    // ---- the name over the limit

    public function test_a_name_over_128_bytes_is_cut_at_a_character_not_dropped(): void
    {
        $u = $this->user();
        $long = str_repeat('م', 70); // 140 bytes
        DB::table('users')->where('id', $u->id)->update(['name' => $long]);

        $name = IdentityAttributes::forToken($u->id)['name'];

        $this->assertTrue(mb_check_encoding($name, 'UTF-8'));
        $this->assertSame(128, strlen($name), '64 letters of 2 bytes');
        $this->assertSame(str_repeat('م', 64), $name);

        $odd = str_repeat('a', 127) . 'م'; // the letter would end at byte 129: it goes whole, the byte before stays
        DB::table('users')->where('id', $u->id)->update(['name' => $odd]);
        $this->assertSame(str_repeat('a', 127), IdentityAttributes::forToken($u->id)['name']);
    }
}
