<?php

declare(strict_types=1);

namespace App\Support;

use App\Admin\Support\PanelSlots;
use App\Services\RealtimeGate;
use Illuminate\Support\Facades\Log;
use Pusher\ApiErrorException;

/**
 * What the developer who owns this server must do at Pusher, shown in Third Party > Pusher: the App Settings to set and why.
 *
 * The base lists the settings its own realtime needs. A feature that needs one more registers a row in the panel slot
 * 'third_party.pusher.requirements' (setting, why, enable?, order?, visible?) and a server without the feature has no such row.
 */
final class PusherSetup
{
    public const REQUIREMENTS = 'third_party.pusher.requirements';

    private const BASE = [
        ['setting' => 'Force TLS', 'enable' => true, 'why' => 'Every connection to Pusher is encrypted.'],
        ['setting' => 'Enable subscription counting', 'enable' => false, 'why' => 'Leave it off: it uses Pusher messages for nothing, the app does not read the counts.'],
        ['setting' => 'Enable authorized connections', 'enable' => false, 'why' => 'Leave it off for now: turned on, Pusher refuses every connection that has not signed in first.'],
    ];

    /**
     * The App Settings to set at Pusher, the base's first and then the features', each: the name as Pusher writes it (English in every language),
     * whether to turn it on (false: leave it off) and the translation key of why.
     *
     * @return list<array{setting:string,enable:bool,why:string}>
     */
    public static function requirements(): array
    {
        $rows = [];
        foreach (self::BASE as $i => $row) {
            $rows[] = ['order' => -100 + $i] + $row;
        }
        foreach (PanelSlots::all(self::REQUIREMENTS) as $slot) {
            if (isset($slot['visible']) && ! ($slot['visible'])()) {
                continue;
            }
            $rows[] = ['order' => (int) ($slot['order'] ?? 100), 'setting' => (string) $slot['setting'], 'enable' => (bool) ($slot['enable'] ?? true), 'why' => (string) $slot['why']];
        }
        usort($rows, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);

        return array_map(static fn (array $row): array => ['setting' => $row['setting'], 'enable' => $row['enable'], 'why' => $row['why']], $rows);
    }

    /** seconds the connection test waits for Pusher: it runs inside a panel request */
    private const TEST_TIMEOUT = 5.0;

    /**
     * Ask Pusher, with the saved App ID, Key, Secret and Cluster, whether they work (a read of the app's channels: it publishes nothing and costs no message).
     * The class, code and a truncated copy of Pusher's answer are logged; only a translated sentence comes back to the panel.
     *
     * @return array{ok:bool,message:string}
     */
    public static function test(): array
    {
        $client = RealtimeGate::client(self::TEST_TIMEOUT);
        if ($client === null) {
            return ['ok' => false, 'message' => __('Fill in App ID, Key, Secret and Cluster, save them, then test the connection.')];
        }

        try {
            $client->getChannels();
        } catch (ApiErrorException $e) {
            Log::warning('pusher connection test failed', ['error' => $e::class, 'code' => $e->getCode(), 'response' => mb_substr($e->getMessage(), 0, 500)]);
            $code = (int) $e->getCode();

            return ['ok' => false, 'message' => match (true) {
                in_array($code, [401, 403, 404], true) => __('Pusher refused these keys. Compare App ID, Key and Secret with App Keys at Pusher, and check that the Cluster is the one of your app.'),
                $code === 0 => __('Could not reach Pusher. Check the Cluster and that this server can reach the internet.'),
                default => __('Pusher answered with an error. Try again in a moment.'),
            }];
        } catch (\Throwable $e) {
            Log::warning('pusher connection test failed', ['error' => $e::class, 'code' => $e->getCode()]);

            return ['ok' => false, 'message' => __('Could not reach Pusher. Check the Cluster and that this server can reach the internet.')];
        }

        return ['ok' => true, 'message' => __('Pusher answered: the App ID, Key, Secret and Cluster work.')];
    }
}
