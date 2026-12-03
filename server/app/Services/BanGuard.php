<?php

namespace App\Services;

use App\Models\Ban;
use App\Models\User;
use App\Helpers\Common;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use App\Support\Identity\UserNumber;
use App\Support\DeviceIds;
use App\Support\LocalizedText;

/**
 * Single source of truth for ban checks on the authenticated read path.
 *
 * PERFORMANCE FIX: GeneralBanMiddleware and the old action-ban middleware each loaded the
 * (unused) feature relation and ran their own ban queries on every request. The
 * overwhelmingly common case is "not banned", yet every request paid 2-3
 * uncached queries. BanGuard fetches the user's currently-active bans once,
 * caches the small result for a short TTL, and serves the login-ban
 * (GeneralBanMiddleware, 501) and restriction (377) decisions
 * from that single cached snapshot. The cache is invalidated whenever a ban is
 * applied or lifted (BanUser / the ban list's lift).
 *
 * No default fallback: a cache miss reads the DB (source of truth) once.
 */
class BanGuard
{
    /** Short TTL: a request may see a just-applied ban up to this many seconds late. */
    private const TTL_SECONDS = 12;

    /**
     * Login-ban message (account/device/ip ban), or null if none.
     */
    public function loginBanMessage(User|string|null $who, Request $request): ?string
    {
        $ban = $this->activeLoginBan($who, $request);

        if ($ban === null) {
            return null;
        }

        $description = LocalizedText::of($ban, 'description');
        $banType = match ($ban['type']) {
            'normal' => __('api.account'),
            'device' => __('api.device'),
            default => __('api.ip'),
        };

        return __('api.login_ban', [
            'type'        => $banType,
            // array_key_exists: a snapshot cached before this key existed has no expiry to read.
            'time'        => array_key_exists('expires_at', $ban) && $ban['expires_at'] === null ? __('api.ban_permanent') : $ban['duration'],
            'description' => $description,
        ]);
    }

    /**
     * The account / device / network ban that signs this request out, or null.
     * Custom (action / restriction) bans never do.
     *
     * @return array<string, mixed>|null
     */
    public function activeLoginBan(User|string|null $who, Request $request): ?array
    {
        $account = self::account($who);

        if ($account === null) {
            return null;
        }

        $device = self::deviceId($request);

        foreach ($this->activeBans($account, $request) as $ban) {
            if (in_array($ban['type'], ['action', 'restriction', 'ip'], true)) {
                continue;
            }

            $matches = self::ownedBy($ban, $account)
                || ($device !== null && $ban['device_number'] === $device);

            if ($matches) {
                return $ban;
            }
        }

        return null;
    }

    /**
     * THE ban refusal body, one shape for every ban (contract: the app reads
     * `code` to pick the screen and `ban` for what it shows). `message` stays
     * for builds that only print the server's text.
     *
     * @param  array<string, mixed>  $ban  a snapshot entry from activeBans()
     */
    public function refusal(array $ban, string $code, string $message, int $status): JsonResponse
    {
        return response()->json([
            'success'   => false,
            'status'    => false,
            'code'      => $code,
            'message'   => $message,
            'data'      => null,
            'paginates' => null,
            'ban'       => self::payload($ban),
        ], $status);
    }

    /**
     * The `ban` object of the contract: what the screen shows. Shared by the HTTP
     * refusal and the realtime event, so the two can never drift.
     *
     * @param  array<string, mixed>  $ban  a snapshot entry (see snapshotOf())
     * @return array<string, mixed>
     */
    public static function payload(array $ban, ?string $locale = null): array
    {
        $expiresAt = $ban['expires_at_iso'] ?? null;
        $reason = trim((string) LocalizedText::of($ban, 'description', $locale));

        return [
            'reason'      => $reason === '' ? null : $reason,
            // account|device = the whole app is closed to this user; restriction|action = one feature only.
            'scope'       => in_array($ban['type'], ['normal', 'device'], true) ? ($ban['type'] === 'normal' ? 'account' : 'device') : $ban['type'],
            'type'        => $ban['type'],
            'restriction' => $ban['restriction'] ?? null,
            'banned_at'   => $ban['banned_at'] ?? null,
            'expires_at'  => $expiresAt,
            'permanent'   => $expiresAt === null,
            // the ways to reach customer service (Settings > Brand > Contact information), and the channels the installed features add
            // (UserPayload extras 'ban_support'); the three of the panel are not overridden by an extra
            'support'     => [
                ...\App\Support\UserPayload::extras(null, 'ban_support', null),
                ...\App\Support\ContactInfo::all(),
            ],
        ];
    }

    /** One ban row as the plain array the snapshot cache and the contract read. */
    public static function snapshotOf(Ban $ban): array
    {
        return [
            'uid'            => $ban->uid,
            'user_id'        => $ban->user_id === null ? null : (int) $ban->user_id,
            'type'           => $ban->type,
            'ip'             => $ban->ip,
            'device_number'  => $ban->device_number,
            'duration'       => $ban->duration,
            'restriction'    => $ban->restriction,
            'expires_at'     => $ban->endsAt()?->toDateTimeString(),
            'expires_at_iso' => $ban->endsAt()?->toIso8601String(),
            'banned_at'      => $ban->created_at?->toIso8601String(),
            'description'    => $ban->reason,
            'ban_type_id'    => $ban->ban_type_id,
        ];
    }

    /** The full-account refusal: HTTP 403, code `user_banned`. */
    public function loginRefusal(array $ban): JsonResponse
    {
        // a snapshot cached before the reason was one text still has the two old keys
        $reason = trim((string) ($ban['description'] ?? LocalizedText::of($ban, 'description')));
        $expiresAt = $ban['expires_at_iso'] ?? null;

        $message = $expiresAt === null
            ? __('api.ban_account_permanent')
            : __('api.ban_account_until', ['until' => $expiresAt]);
        if ($reason !== '') {
            $message .= ' ' . __('api.ban_reason', ['reason' => $reason]);
        }
        $message .= ' ' . __('api.ban_contact_support');

        return $this->refusal($ban, 'user_banned', $message, 403);
    }

    /** The refusal of one action a custom ban forbids: still 377, now with the `ban` object. */
    public function restrictionRefusal(array $ban): JsonResponse
    {
        return $this->refusal($ban, 'user_banned', $this->restrictionMessage($ban), 377);
    }

    /**
     * Invalidate the cached ban snapshot for a user (call after apply/lift ban).
     */
    /**
     * The active custom ban forbidding this action, or null. Matched on
     * the account (uid) only: restrictions are never device- or network-wide.
     *
     * @return array<string, mixed>|null
     */
    public function restriction(User $user, string $restriction): ?array
    {
        $account = self::account($user);

        if ($account === null) {
            return null;
        }

        foreach ($this->activeBans($account, request()) as $ban) {
            if ($ban['type'] === 'restriction' && $ban['restriction'] === $restriction && self::ownedBy($ban, $account)) {
                return $ban;
            }
        }

        return null;
    }

    /** The user-facing refusal for an active restriction, in the request language. */
    public function restrictionMessage(array $ban): string
    {
        $what = \App\Support\BanRestrictions::label((string) $ban['restriction']);
        $reason = LocalizedText::of($ban, 'description') ?? '';

        return $ban['expires_at'] === null
            ? __('api.ban_restricted_permanent', ['what' => $what, 'reason' => $reason])
            : __('api.ban_restricted', ['what' => $what, 'until' => $ban['expires_at'], 'reason' => $reason]);
    }

    public static function invalidate(User|string|null $who): void
    {
        $account = self::account($who);

        if ($account === null) {
            return;
        }
        Cache::forget(self::cacheKey($account));
        // a request that named the account by its uid only (a caller outside the base) cached under the uid key
        if ($account['uid'] !== null) {
            Cache::forget(self::cacheKey(['id' => null, 'uid' => $account['uid']]));
        }

        // The phones this account's bans name: their snapshot is keyed by device, not by account.
        try {
            Ban::query()->ofAccount($account['id'], $account['uid'])->whereNotNull('device_number')->distinct()->pluck('device_number')
                ->each(fn ($device) => Cache::forget(self::deviceCacheKey((string) $device)));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('ban device snapshot not invalidated', \App\Support\FailureForLog::of($e));
        }
    }

    /**
     * The user's currently-active bans, cached as a plain array for the TTL.
     * Returns [] for the common (not-banned) case.
     *
     * @return array<int, array<string, mixed>>
     */
    private function activeBans(array $account, Request $request): array
    {
        // Two snapshots, each keyed by what it was read for. One snapshot per uid that also
        // held the device of whichever request filled it let a banned phone through for the
        // TTL, or banned the user's other, innocent phone.
        $bans = $this->accountBans($account);

        if (($device = self::deviceId($request)) !== null) {
            $bans = array_merge($bans, $this->deviceBans($device));
        }

        $now = now()->timestamp;
        return array_values(array_filter(
            $bans,
            fn (array $ban) => ($ban['expires_at_iso'] ?? null) === null
                || Carbon::parse($ban['expires_at_iso'])->timestamp > $now
        ));
    }

    /**
     * Active bans on this ACCOUNT (any type but network), cached per uid for the TTL.
     *
     * @return array<int, array<string, mixed>>
     */
    private function accountBans(array $account): array
    {
        return Cache::remember(self::cacheKey($account), self::TTL_SECONDS, function () use ($account) {
            return $this->snapshotRows(Ban::query()->ofAccount($account['id'], $account['uid']));
        });
    }

    /**
     * Active device bans naming this phone, cached per DEVICE for the TTL: they are about the
     * phone, whoever signs in on it.
     *
     * @return array<int, array<string, mixed>>
     */
    private function deviceBans(string $device): array
    {
        return Cache::remember(self::deviceCacheKey($device), self::TTL_SECONDS, function () use ($device) {
            return $this->snapshotRows(Ban::query()->where('type', 'device')->where('device_number', $device));
        });
    }

    /** @return array<int, array<string, mixed>> */
    private function snapshotRows(\Illuminate\Database\Eloquent\Builder $query): array
    {
        return $query
            // Network bans no longer enforce: an address is shared by many people. The rows stay.
            ->where('type', '!=', 'ip')
            // Not lifted, not expired (bans.expires_at; NULL = permanent).
            ->active()
            ->get([
                'uid', 'user_id', 'type', 'restriction', 'ip', 'device_number', 'duration', 'expires_at',
                'description_ar', 'description_en', 'ban_type_id', 'created_at',
            ])
            ->map(fn ($ban) => self::snapshotOf($ban))
            ->all();
    }

    /**
     * The active device ban naming this phone, or null (sign-up from a banned phone).
     *
     * @return array<string, mixed>|null
     */
    public function activeDeviceBan(string $device): ?array
    {
        if (! DeviceIds::isReal($device)) {
            return null;
        }
        $now = now()->timestamp;

        foreach ($this->deviceBans($device) as $ban) {
            if (($ban['expires_at_iso'] ?? null) === null || Carbon::parse($ban['expires_at_iso'])->timestamp > $now) {
                return $ban;
            }
        }

        return null;
    }

    /**
     * Every ban in force on this ACCOUNT (any kind but network), from the cached snapshot.
     *
     * @return array<int, array<string, mixed>>
     */
    public function activeAccountBans(User|string $who): array
    {
        $account = self::account($who);

        if ($account === null) {
            return [];
        }
        $now = now()->timestamp;

        return array_values(array_filter(
            $this->accountBans($account),
            fn (array $ban) => ($ban['expires_at_iso'] ?? null) === null || Carbon::parse($ban['expires_at_iso'])->timestamp > $now
        ));
    }

    /** Is this account under a full account / device ban, whatever phone asking. */
    public function accountBanned(User|string $who): bool
    {
        $account = self::account($who);

        if ($account === null) {
            return false;
        }
        $now = now()->timestamp;

        foreach ($this->accountBans($account) as $ban) {
            if (in_array($ban['type'], ['normal', 'device'], true)
                && (($ban['expires_at_iso'] ?? null) === null || Carbon::parse($ban['expires_at_iso'])->timestamp > $now)) {
                return true;
            }
        }

        return false;
    }
    /** The device the request names, or null for none or a placeholder the app sends when it has no id. */
    private static function deviceId(Request $request): ?string
    {
        $device = $request->header('x-device-token');

        return DeviceIds::isReal($device) ? $device : null;
    }

    /**
     * Who a ban question is about: the user (his small id and the uid old rows were written with) or, from a caller that only has the
     * uid, the uid with the id looked up. null = nobody (an empty or unknown uid).
     *
     * @return array{id: ?int, uid: ?string}|null
     */
    private static function account(User|string|null $who): ?array
    {
        if ($who instanceof User) {
            $id = $who->getKey() === null ? null : (int) $who->getKey();
            $uid = (string) $who->uid === '' ? null : (string) $who->uid;

            return $id === null && $uid === null ? null : ['id' => $id, 'uid' => $uid];
        }

        if ($who === null || $who === '') {
            return null;
        }

        $id = Cache::remember('user_ban_id_of_' . $who, self::TTL_SECONDS, fn () => (UserNumber::hasUid() || ctype_digit($who)) ? User::query()->where(UserNumber::column(), $who)->value('id') : null);

        return ['id' => $id === null ? null : (int) $id, 'uid' => $who];
    }

    /**
     * The ban belongs to this account: by the small id when the row has one, else (a row written before bans.user_id was filled) by
     * the uid it was written with.
     *
     * @param  array<string, mixed>  $ban
     * @param  array{id: ?int, uid: ?string}  $account
     */
    private static function ownedBy(array $ban, array $account): bool
    {
        if (($ban['user_id'] ?? null) !== null) {
            return $account['id'] !== null && (int) $ban['user_id'] === $account['id'];
        }

        return $account['uid'] !== null && ($ban['uid'] ?? null) === $account['uid'];
    }

    /** @param  array{id: ?int, uid: ?string}  $account */
    private static function cacheKey(array $account): string
    {
        return $account['id'] !== null ? 'user_ban_acct_' . $account['id'] : 'user_ban_state_' . $account['uid'];
    }

    private static function deviceCacheKey(string $device): string
    {
        return 'user_ban_device_' . sha1($device);
    }
}
