<?php

declare(strict_types=1);

namespace Modules\Live\Tests\Feature;

use App\Contracts\IdentityAttributeSource;
use App\Models\AppFeature;
use App\Models\Setting;
use App\Models\User;
use App\Support\IdentityAttributes;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Modules\Live\Models\LiveStream;
use Modules\Live\Services\LiveIdentitySink;
use Modules\Live\Services\LiveStreamSettings;
use Modules\VoiceRooms\Services\StreamSettings;
use Tests\TestCase;

/**
 * The broadcast token carries the identity of the user (levels, badges, frame...) in `attributes` only while BOTH send switches are on (the base's and the
 * broadcast's own); a refusal of the engine over them never costs the user his token; and the broadcast's receiver talks to the broadcast's engine
 * project only, never to the rooms'. The engine is faked: no test here leaves the machine.
 */
final class LiveTokenCarriesIdentityAttributesTest extends TestCase
{
    use DatabaseTransactions;

    private const LIVE_URL = 'https://engine.live-project.test/api/v1';
    private const ROOMS_URL = 'https://engine.rooms-project.test/api/v1';

    private array $savedSources;
    private array $savedSinks;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        AppFeature::query()->updateOrCreate(['slug' => 'live'], ['status' => 1, 'name' => 'live']);
        Cache::forget('app_feature_status_live');

        $this->savedSources = (new \ReflectionProperty(IdentityAttributes::class, 'sources'))->getValue();
        $this->savedSinks = (new \ReflectionProperty(IdentityAttributes::class, 'sinks'))->getValue();
        (new \ReflectionProperty(IdentityAttributes::class, 'sources'))->setValue(null, []);
        IdentityAttributes::source('vip_test', new class implements IdentityAttributeSource {
            public function key(): string
            {
                return 'vip';
            }

            public function valuesFor(array $userIds): array
            {
                return array_fill_keys($userIds, '7,31');
            }
        });

        LiveStreamSettings::set('base_url', self::LIVE_URL);
        LiveStreamSettings::set('app_id', 'live-app');
        LiveStreamSettings::set('server_secret', 'live-secret');
        StreamSettings::set('base_url', self::ROOMS_URL);
        StreamSettings::set('app_id', 'rooms-app');
        StreamSettings::set('server_secret', 'rooms-secret');
        $this->baseSwitch('1');
        $this->liveSwitch(true);
        Http::preventStrayRequests();
    }

    protected function tearDown(): void
    {
        (new \ReflectionProperty(IdentityAttributes::class, 'sources'))->setValue(null, $this->savedSources);
        (new \ReflectionProperty(IdentityAttributes::class, 'sinks'))->setValue(null, $this->savedSinks);
        parent::tearDown();
    }

    private function baseSwitch(?string $value): void
    {
        Setting::query()->where('key', IdentityAttributes::SWITCH_KEY)->delete();
        if ($value !== null) {
            Setting::query()->create(['key' => IdentityAttributes::SWITCH_KEY, 'value' => $value]);
        }
        \App\Helpers\Common::forgetSettingCaches(IdentityAttributes::SWITCH_KEY);
    }

    private function liveSwitch(bool $on): void
    {
        LiveStreamSettings::setIdentitySend($on);
        \App\Helpers\Common::forgetSettingCaches(LiveStreamSettings::settingKey(LiveStreamSettings::IDENTITY_SEND));
    }

    private function stream(): LiveStream
    {
        return LiveStream::query()->create(['owner_id' => User::factory()->create()->id, 'title' => 'QA', 'status' => 1, 'is_live' => true, 'is_broadcasting' => true]);
    }

    /** @return list<Request> the requests that carried a token call */
    private function tokenCalls(): array
    {
        return Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/token'))->map(fn ($pair) => $pair[0])->values()->all();
    }

    private function mintAs(User $viewer, LiveStream $stream)
    {
        Sanctum::actingAs($viewer);

        return $this->postJson("/api/live/streams/{$stream->id}/token", [], ['X-Device-Token' => 'device-' . str_repeat('a', 20)]);
    }

    public function test_the_attributes_are_in_the_token_request_while_both_switches_are_on(): void
    {
        Http::fake([self::LIVE_URL . '/token' => Http::response(['token' => 'tk'], 200)]);
        $viewer = User::factory()->create(['name' => 'Ali']);

        $this->mintAs($viewer, $this->stream())->assertOk()->assertJsonPath('data.token', 'tk');

        $calls = $this->tokenCalls();
        $this->assertCount(1, $calls);
        $attrs = $calls[0]->data()['attributes'] ?? null;
        $this->assertIsArray($attrs);
        $this->assertSame('7,31', $attrs['vip']);
        $this->assertSame('Ali', $attrs['name']);
    }

    public function test_the_broadcast_switch_is_off_by_default_and_then_no_attributes_leave(): void
    {
        \Illuminate\Support\Facades\DB::table('settings')->where('key', LiveStreamSettings::settingKey(LiveStreamSettings::IDENTITY_SEND))->delete();
        \App\Helpers\Common::forgetSettingCaches(LiveStreamSettings::settingKey(LiveStreamSettings::IDENTITY_SEND));
        $this->assertFalse((new LiveIdentitySink())->isEnabled(), 'no row = off');

        Http::fake([self::LIVE_URL . '/token' => Http::response(['token' => 'tk'], 200)]);
        $this->mintAs(User::factory()->create(), $this->stream())->assertOk();

        $this->assertArrayNotHasKey('attributes', $this->tokenCalls()[0]->data());
    }

    public function test_the_broadcast_switch_off_sends_nothing_even_with_the_base_switch_on(): void
    {
        $this->liveSwitch(false);
        Http::fake([self::LIVE_URL . '/token' => Http::response(['token' => 'tk'], 200)]);

        $this->mintAs(User::factory()->create(), $this->stream())->assertOk();

        $this->assertArrayNotHasKey('attributes', $this->tokenCalls()[0]->data());
    }

    public function test_the_base_switch_off_sends_nothing_even_with_the_broadcast_switch_on(): void
    {
        $this->baseSwitch('0');
        Http::fake([self::LIVE_URL . '/token' => Http::response(['token' => 'tk'], 200)]);

        $this->mintAs(User::factory()->create(), $this->stream())->assertOk();

        $this->assertArrayNotHasKey('attributes', $this->tokenCalls()[0]->data());
    }

    public function test_an_engine_that_refuses_the_attributes_still_gives_the_token_without_them(): void
    {
        Http::fake(function (Request $r) {
            if (isset($r->data()['attributes'])) {
                return Http::response(['code' => 'attributes_invalid_key', 'param' => 'attributes'], 422);
            }

            return Http::response(['token' => 'tk-plain'], 200);
        });

        $this->mintAs(User::factory()->create(), $this->stream())->assertOk()->assertJsonPath('data.token', 'tk-plain');

        $calls = $this->tokenCalls();
        $this->assertCount(2, $calls, 'one refused, one without the attributes');
        $this->assertArrayHasKey('attributes', $calls[0]->data());
        $this->assertArrayNotHasKey('attributes', $calls[1]->data());
    }

    public function test_a_refusal_with_no_attributes_in_it_is_not_asked_again(): void
    {
        $this->liveSwitch(false);
        Http::fake([self::LIVE_URL . '/token' => Http::response(['code' => 'bad'], 422)]);

        $this->mintAs(User::factory()->create(), $this->stream())->assertStatus(500);

        $this->assertCount(1, $this->tokenCalls());
    }

    public function test_a_422_over_another_param_is_not_asked_again_even_with_the_attributes_sent(): void
    {
        Http::fake([self::LIVE_URL . '/token' => Http::response(['code' => 'invalid_device_id', 'param' => 'device_id'], 422)]);

        $this->mintAs(User::factory()->create(), $this->stream())->assertStatus(500);

        $calls = $this->tokenCalls();
        $this->assertCount(1, $calls);
        $this->assertArrayHasKey('attributes', $calls[0]->data(), 'control: the attributes were on the request that was refused');
    }

    public function test_the_receiver_is_off_while_its_switch_is_on_but_the_broadcast_has_no_keys_of_its_own(): void
    {
        $sink = new LiveIdentitySink();
        $this->assertTrue($sink->isEnabled(), 'control: switch on and keys set');

        LiveStreamSettings::set('app_id', '');
        LiveStreamSettings::set('server_secret', '');
        \App\Helpers\Common::forgetSettingCaches(LiveStreamSettings::settingKey('app_id'));
        \App\Helpers\Common::forgetSettingCaches(LiveStreamSettings::settingKey('server_secret'));

        $this->assertFalse($sink->isEnabled());
        $user = User::factory()->create();
        $this->assertSame([], IdentityAttributes::forToken((int) $user->id, $sink));
        $this->assertSame([], IdentityAttributes::pushPayload((int) $user->id, $sink));
    }

    public function test_the_user_id_is_url_encoded_in_the_engine_path(): void
    {
        Http::fake([self::LIVE_URL . '/*' => Http::response(['rooms' => 1], 200)]);

        $outcome = null;
        (new LiveIdentitySink())->putUserAttributes('a/b c?d', ['vip' => '1'], $outcome);

        Http::assertSent(fn (Request $r) => $r->url() === self::LIVE_URL . '/users/a%2Fb+c%3Fd/attributes');
    }

    public function test_a_server_error_is_not_asked_again(): void
    {
        Http::fake([self::LIVE_URL . '/token' => Http::response(['error' => 'down'], 500)]);

        $this->mintAs(User::factory()->create(), $this->stream())->assertStatus(500);

        $this->assertCount(1, $this->tokenCalls());
    }

    public function test_every_request_goes_to_the_broadcast_project_and_none_to_the_rooms_or_elsewhere(): void
    {
        Http::fake([self::LIVE_URL . '/*' => Http::response(['token' => 'tk'], 200)]);

        $this->mintAs(User::factory()->create(), $this->stream())->assertOk();

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), self::LIVE_URL)
            && $r->header('X-App-Id') === ['live-app'] && $r->header('X-App-Secret') === ['live-secret']);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'rooms-project') || in_array('rooms-app', $r->header('X-App-Id'), true) || in_array('rooms-secret', $r->header('X-App-Secret'), true));
    }

    public function test_the_receiver_puts_to_the_broadcast_project_with_the_broadcast_credentials(): void
    {
        Http::fake([self::LIVE_URL . '/*' => Http::response(['user_id' => '9', 'updated' => true, 'rooms' => 2], 200)]);

        $outcome = null;
        $answer = (new LiveIdentitySink())->putUserAttributes('9', ['vip' => '7,31', 'bdg' => ''], $outcome);

        $this->assertSame(2, $answer['rooms']);
        $this->assertTrue($outcome['delivered']);
        Http::assertSent(fn (Request $r) => $r->method() === 'PUT' && $r->url() === self::LIVE_URL . '/users/9/attributes'
            && $r->data() === ['attributes' => ['vip' => '7,31', 'bdg' => '']]
            && $r->header('X-App-Id') === ['live-app'] && $r->header('X-App-Secret') === ['live-secret']);
    }

    public function test_without_its_own_keys_the_receiver_sends_nothing_and_never_borrows_the_rooms(): void
    {
        LiveStreamSettings::set('app_id', '');
        LiveStreamSettings::set('server_secret', '');
        \App\Helpers\Common::forgetSettingCaches(LiveStreamSettings::settingKey('app_id'));
        \App\Helpers\Common::forgetSettingCaches(LiveStreamSettings::settingKey('server_secret'));
        Http::fake();

        $outcome = null;
        $answer = (new LiveIdentitySink())->putUserAttributes('9', ['vip' => '1'], $outcome);

        $this->assertNull($answer);
        $this->assertFalse($outcome['delivered']);
        $this->assertSame('not_configured', $outcome['reason']);
        Http::assertNothingSent();
    }

    public function test_the_broadcast_registers_its_own_receiver_under_its_own_name(): void
    {
        $this->assertInstanceOf(LiveIdentitySink::class, $this->savedSinks['live'] ?? null);
    }

    public function test_the_engine_tab_has_the_broadcast_switch_and_posts_off_when_unchecked(): void
    {
        $html = view('live::settings.utd_stream')->render();

        $this->assertStringContainsString('<input type="hidden" name="identity_attributes_send" value="0">', $html);
        $this->assertStringContainsString('name="identity_attributes_send"', $html);
    }
}
