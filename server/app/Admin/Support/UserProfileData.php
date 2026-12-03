<?php

declare(strict_types=1);

namespace App\Admin\Support;

use App\Models\Ban;
use App\Models\User;
use App\Models\UserDevicesHistory;
use App\Support\BanView;
use App\Support\UserPayload;
use Illuminate\Support\Collection;

/**
 * The base's own facts about one user, shaped for the panel kit's detail lists and tables (the admin's profile page, resources/views/user_profile.blade.php).
 * Every item is [label, value, kind] as <x-panel.detail-list> takes it. What a feature knows about the user is drawn by that feature (ProfileTabs, PanelSlots).
 */
final class UserProfileData
{
    /** the columns of `users` the profile page reads */
    public const COLUMNS = ['id', 'name', 'email', 'email_verified_at', 'lan', 'status', 'online', 'last_seen_at', 'created_at', 'gender', 'device_token', 'android_version', 'ios_version', 'huawei_version'];

    /** the rows of the device history a page draws */
    private const HISTORY_LIMIT = 50;

    /** @return list<array{string, mixed, string}> */
    public static function general(User $user, bool $hasPassword): array
    {
        $items = [
            [__('Email'), $user->email, 'text'],
        ];
        if ($user->email) {
            $items[] = [__('Email verified'), $user->email_verified_at !== null, 'bool'];
        }
        if (array_key_exists('gender', $user->getAttributes())) {
            $gender = $user->getAttributes()['gender'] ?? null;
            $items[] = [__('Gender'), $gender === null || $gender === '' ? null : ((string) $gender === '1' ? __('male') : __('female')), 'text'];
        }
        $items[] = [__('Language'), self::language((string) $user->lan), 'text'];
        $items[] = [__('Sign-in method'), $hasPassword ? __('Email and password') : null, 'text'];
        $items[] = [__('Registered'), $user->created_at?->format('Y-m-d H:i'), 'number'];

        return array_merge($items, ProfileFacts::facts($user));
    }

    /**
     * the device the account last signed in from, and the builds of the app it runs
     *
     * @return list<array{string, mixed, string}>
     */
    public static function device(User $user, ?UserDevicesHistory $current): array
    {
        $builds = array_filter(['Android' => $user->android_version, 'iOS' => $user->ios_version, 'Huawei' => $user->huawei_version], fn ($v) => (int) $v > 0);
        $sameDevice = $user->device_token ? User::query()->where('device_token', $user->device_token)->count() : 0;

        return [
            [__('Device'), $current?->device_model ?: $current?->device_name, 'text'],
            [__('System version'), $current?->os_version, 'text'],
            [__('Platform'), $builds === [] ? null : implode(', ', array_keys($builds)), 'text'],
            [__('App version (build)'), $builds === [] ? null : implode(', ', array_map(fn ($p, $v) => $p . ' ' . $v, array_keys($builds), $builds)), 'number'],
            [__('Accounts on this device'), $user->device_token ? $sameDevice : null, 'number'],
        ];
    }

    /** the device the account's current device_token belongs to, else the newest one in its history */
    public static function currentDevice(User $user): ?UserDevicesHistory
    {
        $history = UserDevicesHistory::query()->where('user_id', $user->id);
        if ($user->device_token) {
            $match = (clone $history)->where('device_token', $user->device_token)->orderByDesc('updated_at')->first();
            if ($match) {
                return $match;
            }
        }

        return $history->orderByDesc('updated_at')->first();
    }

    /**
     * the sign-in history: one row per device, newest first, with how many other accounts signed in from the same device
     *
     * @return Collection<int, array{name: ?string, token: string, first: ?string, last: ?string, others: int, current: bool}>
     */
    public static function history(User $user): Collection
    {
        $rows = UserDevicesHistory::query()->where('user_id', $user->id)->orderByDesc('updated_at')->orderByDesc('id')->limit(self::HISTORY_LIMIT)->get();
        if ($rows->isEmpty()) {
            return collect();
        }
        $others = UserDevicesHistory::query()
            ->whereIn('device_token', $rows->pluck('device_token')->all())
            ->where('user_id', '!=', $user->id)
            ->selectRaw('device_token, count(distinct user_id) as n')
            ->groupBy('device_token')
            ->pluck('n', 'device_token');

        return $rows->map(fn (UserDevicesHistory $h) => [
            'name' => $h->device_model ?: $h->device_name,
            'token' => (string) $h->device_token,
            'first' => $h->created_at?->format('Y-m-d H:i'),
            'last' => $h->updated_at?->format('Y-m-d H:i'),
            'others' => (int) ($others[$h->device_token] ?? 0),
            'current' => $user->device_token !== null && $h->device_token === $user->device_token,
        ]);
    }

    /** the number of bans in force on the account, null when the admin may not see bans */
    public static function activeBans(User $user, bool $canSee): ?int
    {
        if (! $canSee) {
            return null;
        }

        return Ban::query()
            ->where(fn ($q) => $q->where('user_id', $user->id)->orWhere('uid', $user->uid))
            ->get()
            ->filter(fn (Ban $b) => BanView::status($b) === 'active')
            ->count();
    }

    /** @return array{string, string} the header's presence badge: [text, tone] */
    public static function presence(User $user): array
    {
        $text = \App\helper\UserDataHelper::formatOnlineTime($user);
        if ($text === '') {
            return [__('Offline'), 'neutral'];
        }

        return \App\helper\UserDataHelper::presence($user)['online'] ? [__('User is online now'), 'success'] : [__('Last seen') . ' ' . $text, 'neutral'];
    }

    private static function language(string $code): ?string
    {
        if ($code === '') {
            return null;
        }
        $name = class_exists(\Locale::class) ? \Locale::getDisplayLanguage($code, app()->getLocale()) : '';

        return $name !== '' && $name !== $code ? $name : strtoupper($code);
    }
}
