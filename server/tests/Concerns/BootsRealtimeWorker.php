<?php

declare(strict_types=1);

namespace Tests\Concerns;

use App\Models\Setting;
use App\Services\RealtimeGate;
use App\Services\SettingsService;
use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;

/**
 * The life of a worker as the channel authorizations see it: it boots (the channels are registered on the driver built from the keys
 * of that moment), and the admin saves or changes the Pusher keys on the panel later.
 */
trait BootsRealtimeWorker
{
    /** no Pusher keys anywhere: no settings rows, no env values */
    protected function forgetRealtimeKeys(): void
    {
        Setting::query()->whereIn('key', [...RealtimeGate::KEYS, 'pusher_encryption_master_key'])->delete();
        Cache::flush();
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => '',
            'broadcasting.connections.pusher.secret' => '',
            'broadcasting.connections.pusher.app_id' => '',
            'broadcasting.connections.pusher.cluster' => '',
            'broadcasting.connections.pusher.encryption_master_key_base64' => '',
        ]);
    }

    /** a worker boots: the channels are registered on the driver built from the keys of that moment */
    protected function bootWorker(?callable $registerChannels = null): void
    {
        app(BroadcastManager::class)->purge('pusher');
        require base_path('routes/channels.php');
        if ($registerChannels !== null) {
            $registerChannels();
        }
    }

    /** the admin saves the keys on the panel's Pusher tab, after the worker booted */
    protected function adminSaves(array $values): void
    {
        foreach ($values as $key => $value) {
            (new SettingsService())->set($key, $value);
        }
        Cache::flush();
    }

    protected function realtimeKeys(string $key, string $secret): array
    {
        return ['pusher_app_id' => '1', 'pusher_key' => $key, 'pusher_secret' => $secret, 'pusher_cluster' => 'eu'];
    }

    /** the default connection becomes a driver whose authorization answers exactly $answer (a shape no Pusher driver gives) */
    protected function defaultDriverAnswers(mixed $answer): void
    {
        $manager = app(BroadcastManager::class);
        $manager->purge('qa-odd-answer');
        $manager->extend('qa-odd-answer', fn () => new class($answer) extends Broadcaster
        {
            public function __construct(private mixed $answer) {}

            public function auth($request)
            {
                return $this->answer;
            }

            public function validAuthenticationResponse($request, $result)
            {
                return $this->answer;
            }

            public function broadcast(array $channels, $event, array $payload = []) {}
        });
        config([
            'broadcasting.default' => 'qa-odd-answer',
            'broadcasting.connections.qa-odd-answer' => ['driver' => 'qa-odd-answer'],
        ]);
    }

    protected function assertJsonObject(TestResponse $response): array
    {
        $decoded = json_decode((string) $response->getContent(), true);
        $this->assertIsArray($decoded, 'the answer is not a JSON object: ' . var_export($response->getContent(), true));
        $this->assertNotSame([], $decoded);

        return $decoded;
    }

    /** the signature Pusher expects for a private channel */
    protected function pusherAuth(string $key, string $secret, string $channel): string
    {
        return $key . ':' . hash_hmac('sha256', '123.456:' . $channel, $secret);
    }

    /** the shapes a 200 must never carry: no auth, a non-text auth, an empty auth */
    public static function unsignedAnswers(): array
    {
        return [[['channel_data' => '{}']], [['auth' => true]], [['auth' => '']], [['auth' => ['qa-key:x']]]];
    }
}
