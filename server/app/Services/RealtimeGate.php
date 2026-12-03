<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Pusher\Pusher;

/**
 * The one door to the hosted realtime channel (Pusher): where its credentials come from, what the app may know of them, and who
 * may join a private channel.
 *
 * The credentials are settings rows (the panel's Third Party Settings > Pusher tab: pusher_app_id, pusher_key, pusher_secret, pusher_cluster);
 * a row left blank falls back to the env value in config/broadcasting.php, so a host that keeps them in .env still works.
 * The secret and the app id never leave the server: the app is given the key and the cluster only (publicConfig()).
 */
class RealtimeGate
{
    public const KEYS = ['pusher_app_id', 'pusher_key', 'pusher_secret', 'pusher_cluster'];

    /** tests only: the client every call below uses instead of a real one (no network in a test) */
    private static ?Pusher $testClient = null;

    /** @return array{app_id: string, key: string, secret: string, cluster: string} */
    public static function credentials(): array
    {
        $env = (array) config('broadcasting.connections.pusher', []);
        $value = static fn (string $setting, string $envKey): string => trim((string) (SettingsService::getSettingValue($setting) ?: ($env[$envKey] ?? '')));
        $cluster = $value('pusher_cluster', 'cluster');

        return [
            'app_id' => $value('pusher_app_id', 'app_id'),
            'key' => $value('pusher_key', 'key'),
            'secret' => $value('pusher_secret', 'secret'),
            // the library builds the host api-<cluster>.pusher.com from it: anything but a plain cluster name is "not set up", never a request
            'cluster' => self::validCluster($cluster) ? $cluster : '',
        ];
    }

    /** a cluster is a short name of letters, digits and hyphens (eu, mt1, ap-southeast-1): it becomes part of a host name */
    public static function validCluster(string $cluster): bool
    {
        return preg_match('/^[a-z0-9-]{2,20}$/D', $cluster) === 1;
    }

    public static function configured(): bool
    {
        return ! in_array('', self::credentials(), true);
    }

    /**
     * The master key of the encrypted channels (private-encrypted-*): the settings row pusher_encryption_master_key, else the env value
     * of config/broadcasting.php. Only a base64 text that decodes to exactly 32 bytes counts; anything else is "no key" (empty string).
     */
    public static function encryptionMasterKey(): string
    {
        $key = trim((string) (SettingsService::getSettingValue('pusher_encryption_master_key')
            ?: config('broadcasting.connections.pusher.encryption_master_key_base64', '')));

        return self::validMasterKey($key) ? $key : '';
    }

    /** a master key is base64 text that decodes to exactly 32 bytes: the panel refuses anything else when it is saved */
    public static function validMasterKey(string $key): bool
    {
        $raw = $key === '' ? false : base64_decode($key, true);

        return $raw !== false && strlen($raw) === 32;
    }

    public static function encryptionReady(): bool
    {
        return self::encryptionMasterKey() !== '';
    }

    /** an authorization of a channel whose data is end-to-end encrypted */
    public static function isEncryptedChannel(string $channel): bool
    {
        return str_starts_with($channel, 'private-encrypted-');
    }

    /** What /config/settings tells the app: the public key and the cluster, never the secret or the app id. */
    public static function publicConfig(): array
    {
        $credentials = self::credentials();
        $configured = ! in_array('', $credentials, true);

        return [
            'pusher_key' => $configured ? $credentials['key'] : '',
            'pusher_cluster' => $configured ? $credentials['cluster'] : '',
            'realtime_enabled' => $configured,
        ];
    }

    /** seconds terminate waits for Pusher: it runs inside the sign-out and delete-account requests, so it must not hold them for the usual timeout */
    public const TERMINATE_TIMEOUT = 2.0;

    /**
     * Cut every connection the user has open (Pusher's "terminate user connections"), so a ban, a sign-out or a deleted account does not
     * keep listening on a socket that was opened before it. It only reaches connections that signed in (POST /api/broadcasting/user-auth),
     * and it does not stop a reconnect: the caller refuses the sign-in first (tokens revoked, ban in force), then terminates.
     *
     * True when the call went through or there is nothing to cut (no keys: nobody is connected); false when Pusher refused or was
     * unreachable (reported without the response body, never throws), so a retrying caller (the ban sweep) knows to try again.
     */
    public static function terminate(int $userId): bool
    {
        $client = self::client(self::TERMINATE_TIMEOUT);
        if ($client === null) {
            return true;
        }

        try {
            $client->terminateUserConnections((string) $userId);

            return true;
        } catch (\Throwable $e) {
            Log::error('realtime terminate failed', ['user_id' => $userId, 'error' => $e::class, 'code' => $e->getCode()]);

            return false;
        }
    }

    /** the most events Pusher takes in one batch request */
    public const BATCH_LIMIT = 10;

    /**
     * The socket id of the connection that made THIS request: the app sends it in the X-Socket-ID header of every call that changes something, so the
     * server can leave that one connection out of what it publishes (it already shows the change). Null for a request without a well-formed one.
     */
    public static function senderSocketId(): ?string
    {
        $id = request()->header('X-Socket-ID');

        return is_string($id) && self::validSocketId($id) ? $id : null;
    }

    /**
     * Publish one event. With $toOthers the connection that sent the current request (senderSocketId) does not receive it.
     * True when Pusher took it; false when it did not (no keys, or Pusher refused / was unreachable: logged without the response body, never throws).
     *
     * @param  string|list<string>  $channels
     */
    public static function trigger(string|array $channels, string $event, mixed $data, bool $toOthers = false): bool
    {
        $client = self::client();
        if ($client === null) {
            return false;
        }

        $params = $toOthers && ($socket = self::senderSocketId()) !== null ? ['socket_id' => $socket] : [];
        try {
            $client->trigger($channels, $event, $data, $params);

            return true;
        } catch (\Throwable $e) {
            self::logFailure('trigger', $e);

            return false;
        }
    }

    /**
     * Publish many events in as few requests as Pusher allows (BATCH_LIMIT each, in order; it stops at the first request that fails).
     * Every event is ['channel' => string, 'name' => string, 'data' => mixed], plus optionally 'to_others' => true (leave the sender of the
     * current request out, see senderSocketId) or an explicit 'socket_id' (wins over to_others). A malformed event is a programming error:
     * InvalidArgumentException before anything is sent. True when every request went through; false otherwise (the same reasons as trigger()).
     *
     * @param  list<array{channel:string,name:string,data:mixed,to_others?:bool,socket_id?:string}>  $events
     */
    public static function triggerBatch(array $events): bool
    {
        $batch = [];
        foreach ($events as $event) {
            if (! is_array($event) || ! is_string($event['channel'] ?? null) || $event['channel'] === '' || ! is_string($event['name'] ?? null) || $event['name'] === '' || ! array_key_exists('data', $event)) {
                throw new \InvalidArgumentException('a realtime event needs a channel, a name and data');
            }
            $socket = $event['socket_id'] ?? (($event['to_others'] ?? false) ? self::senderSocketId() : null);
            if ($socket !== null && (! is_string($socket) || ! self::validSocketId($socket))) {
                throw new \InvalidArgumentException('socket_id is not a socket id');
            }
            $batch[] = ['channel' => $event['channel'], 'name' => $event['name'], 'data' => $event['data']] + ($socket !== null ? ['socket_id' => $socket] : []);
        }
        if ($batch === []) {
            return true;
        }

        $client = self::client();
        if ($client === null) {
            return false;
        }

        try {
            foreach (array_chunk($batch, self::BATCH_LIMIT) as $chunk) {
                $client->triggerBatch($chunk);
            }

            return true;
        } catch (\Throwable $e) {
            self::logFailure('trigger batch', $e);

            return false;
        }
    }

    /** only the class and the code: the message of an API error may carry the request */
    private static function logFailure(string $what, \Throwable $e): void
    {
        Log::error('realtime ' . $what . ' failed', ['error' => $e::class, 'code' => $e->getCode()]);
    }

    /** tests only */
    public static function useClient(?Pusher $client): void
    {
        self::$testClient = $client;
    }

    /**
     * The private / presence channel authorization of the app and of the panels: the channel's own rule (Broadcast::channel; a no is the
     * AccessDeniedHttpException, a JSON 403), signed with the keys stored NOW. The driver and the channels on it were built when the worker
     * booted, with the keys of that moment or none at all: the inert driver of a host whose admin saved the keys later answers null (an
     * empty 200), and keys changed since would sign with the old secret. So it is rebuilt first (the channels carried over).
     * The signed answer is {auth, channel_data?} (plus shared_secret on a private-encrypted-* channel); null when it is not that shape.
     *
     * @return array<string, mixed>|null
     */
    public static function signChannel(Request $request): ?array
    {
        OctaneBroadcasterService::rebuildBroadcaster();
        $signed = Broadcast::auth($request);

        return is_array($signed) && is_string($signed['auth'] ?? null) && $signed['auth'] !== '' ? $signed : null;
    }

    /** a socket id as Pusher hands it to the client: two numbers joined by a dot */
    public static function validSocketId(string $socketId): bool
    {
        return preg_match('/^[0-9]+\.[0-9]+$/D', $socketId) === 1;
    }

    /** The Pusher client for the stored credentials; null while they are incomplete. */
    public static function client(?float $timeout = null): ?Pusher
    {
        if (self::$testClient !== null) {
            return self::$testClient;
        }

        $credentials = self::credentials();
        if (in_array('', $credentials, true)) {
            return null;
        }

        $options = [
            'cluster' => $credentials['cluster'],
            'useTLS' => true,
            'timeout' => $timeout ?? (float) config('broadcasting.connections.pusher.timeout', 3),
        ];
        // without it an authorization of a private-encrypted-* channel is refused up front (RealtimeAuthController), never a 500
        if (self::encryptionReady()) {
            $options['encryption_master_key_base64'] = self::encryptionMasterKey();
        }

        return new Pusher($credentials['key'], $credentials['secret'], $credentials['app_id'], $options);
    }

    /**
     * Account or device ban in force, from the same cached snapshot the API refusals use. A banned user is refused every
     * channel authorization and the user sign-in, so a reconnect after the ban is turned away.
     */
    public static function banned(int $userId): bool
    {
        $account = User::query()->find($userId, ['id', \App\Support\Identity\UserNumber::selectColumn()]);
        if ($account === null) {
            return false;
        }

        foreach (app(BanGuard::class)->activeAccountBans($account) as $ban) {
            if (in_array($ban['type'], ['normal', 'device'], true)) {
                return true;
            }
        }

        return false;
    }
}
