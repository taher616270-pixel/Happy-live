<?php

namespace Modules\VoiceRooms\Tests\Feature\Room;

use App\Models\Config;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * The engine keeps one live session per (project, identity), and knows a reconnect from a second phone by the device a token was minted for, so
 * every mint carries the device.
 *
 * The identifier is the one the app already sends on every request as the X-Device-Token header, the same value login stores as
 * users.device_token and user_devices_histories.device_token: one store of the truth for one device. It is read from the header, never from the
 * body.
 *
 * THE MARKER MUST NOT TRAVEL. When the platform cannot read the device id the app sends a marker string in its place (dio_factory.dart
 * _deviceIdMarkers). Every phone that fails the same way sends the same string, so it is not forwarded: App\Support\DeviceIds::isReal tells.
 */
class StreamTokenDeviceIdTest extends TestCase
{
    use DatabaseTransactions;

    private const REAL_DEVICE_ID = 'a1b2c3d4e5f60718';

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Cache::flush();
        Queue::fake();

        \Modules\VoiceRooms\Services\StreamSettings::set('app_id', 'qa-app');
        \Modules\VoiceRooms\Services\StreamSettings::set('server_secret', 'qa-secret');
        \Modules\VoiceRooms\Services\StreamSettings::set('base_url', 'https://engine.qa.invalid/api/v1');
        Cache::flush();

        Http::fake(['*' => Http::response(['token' => 'qa-token'], 200)]);

        $this->withoutMiddleware([
            \App\Http\Middleware\CheckLatestToken::class,
            \App\Http\Middleware\GeneralBanMiddleware::class,
            \App\Http\Middleware\UpdateLastSeen::class,
        ]);

        $this->user = User::factory()->create();
        Sanctum::actingAs($this->user->fresh());
    }

    /** The payload the engine actually received for this caller. */
    private function mintedBody(array $headers = [], array $body = []): array
    {
        $this->withHeaders($headers)
            ->postJson('api/stream/token', array_merge([
                'room_name' => 'qa-device-' . uniqid(),
                'service'   => 'rooms',
            ], $body))
            ->assertOk();

        $sent = [];
        Http::assertSent(function ($request) use (&$sent) {
            if (! str_ends_with($request->url(), '/token')) {
                return false;
            }
            $sent = $request->data();

            return true;
        });

        return $sent;
    }

    public function test_the_device_id_reaches_the_engine_mint(): void
    {
        $body = $this->mintedBody(['X-Device-Token' => self::REAL_DEVICE_ID]);

        $this->assertSame(
            self::REAL_DEVICE_ID,
            $body['device_id'] ?? null,
            'The engine cannot kick the old device off the media without device_id. It received: '
            . var_export($body['device_id'] ?? null, true)
        );
    }

    public function test_the_placeholder_marker_is_never_forwarded_as_a_device(): void
    {
        foreach (['failed_to_get_deviceId', 'null_device_id', ' FAILED_TO_GET_DEVICEID ', ''] as $marker) {
            $body = $this->mintedBody(['X-Device-Token' => $marker]);

            $this->assertArrayNotHasKey(
                'device_id',
                $body,
                "Marker '{$marker}' would make every failing phone one device — they would kick each other."
            );
        }
    }

    public function test_a_body_device_id_can_never_name_the_device(): void
    {
        $body = $this->mintedBody(
            ['X-Device-Token' => self::REAL_DEVICE_ID],
            ['device_id' => 'victim-device-id']
        );

        $this->assertSame(
            self::REAL_DEVICE_ID,
            $body['device_id'] ?? null,
            'A body field that outranks the header hands any caller the engine kick as a weapon.'
        );
    }

    public function test_the_device_context_fields_reach_the_engine(): void
    {
        $body = $this->mintedBody(['X-Device-Token' => self::REAL_DEVICE_ID], [
            'os'           => 'android',
            'device_model' => 'SM-A155F',
            'os_version'   => '14',
            'app_version'  => '1.0.18',
        ]);

        $this->assertSame('android', $body['os'] ?? null);
        $this->assertSame('SM-A155F', $body['device_model'] ?? null);
        $this->assertSame('14', $body['os_version'] ?? null);
        $this->assertSame('1.0.18', $body['app_version'] ?? null);
    }

    /**
     * A protection that stops working must not stop quietly. Nothing else in
     * the request fails when the header goes missing - the mint succeeds, the
     * room opens, and the only thing lost is the engine's ability to kick the
     * old device. ERROR, not warning: warning is not written in production.
     */
    public function test_a_missing_device_header_is_logged_as_an_error(): void
    {
        Log::spy();

        $this->postJson('api/stream/token', [
            'room_name' => 'qa-device-' . uniqid(),
            'service'   => 'rooms',
        ])->assertOk();

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($message, $context = []) => str_contains($message, 'no usable device id')
                && ($context['header_present'] ?? null) === false);
    }

    /** The marker is "present but unusable" — a different regression, same alarm. */
    public function test_the_placeholder_marker_is_logged_as_an_error(): void
    {
        Log::spy();

        $this->withHeaders(['X-Device-Token' => 'failed_to_get_deviceId'])
            ->postJson('api/stream/token', [
                'room_name' => 'qa-device-' . uniqid(),
                'service'   => 'rooms',
            ])->assertOk();

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($message, $context = []) => str_contains($message, 'no usable device id')
                && ($context['header_present'] ?? null) === true);
    }

    /** The device id never reaches a log line. */
    public function test_the_device_id_is_never_written_to_the_log(): void
    {
        Log::spy();

        $this->withHeaders(['X-Device-Token' => 'failed_to_get_deviceId'])
            ->postJson('api/stream/token', [
                'room_name' => 'qa-device-' . uniqid(),
                'service'   => 'rooms',
            ])->assertOk();

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn ($message, $context = []) => ! str_contains(json_encode($context), 'failed_to_get_deviceId'));
    }

    /** A real id is the quiet path: no alarm, or the alarm means nothing. */
    public function test_a_real_device_id_logs_nothing(): void
    {
        Log::spy();

        $this->withHeaders(['X-Device-Token' => self::REAL_DEVICE_ID])
            ->postJson('api/stream/token', [
                'room_name' => 'qa-device-' . uniqid(),
                'service'   => 'rooms',
            ])->assertOk();

        Log::shouldNotHaveReceived('error');
    }

    /** An oversized id is the engine's own 422 (device_id max 200) — never send it. */
    public function test_an_oversized_device_id_is_refused_before_the_engine_sees_it(): void
    {
        $this->withHeaders(['X-Device-Token' => str_repeat('a', 201)])
            ->postJson('api/stream/token', [
                'room_name' => 'qa-device-' . uniqid(),
                'service'   => 'rooms',
            ])
            ->assertOk();

        $sent = [];
        Http::assertSent(function ($request) use (&$sent) {
            if (! str_ends_with($request->url(), '/token')) {
                return false;
            }
            $sent = $request->data();

            return true;
        });

        $this->assertArrayNotHasKey('device_id', $sent, 'An id over 200 chars is a 422 at the engine — drop it here.');
    }
}
