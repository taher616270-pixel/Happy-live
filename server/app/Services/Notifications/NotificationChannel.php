<?php

namespace App\Services\Notifications;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * NT-1 / N6: the one door a feature sends a push through, by USER (not by token) and by TYPE.
 *
 *   Notify::feature('<owner slug>', '<owner slug>.<type>')->to($userIds)->send(['title' => ..., 'body' => ...]);
 *
 * Before any token is read, the recipients who switched that type off are taken out - one query per chunk of
 * recipients (user_notification_prefs, the locked rows only). A mandatory type is never filtered. The push itself still
 * goes through FirebaseNotificationService, so nothing about the FCM request changes.
 */
final class NotificationChannel
{
    public const CHUNK = 800;

    /** @var list<int> */
    private array $userIds = [];

    private function __construct(private readonly string $slug, private readonly string $type)
    {
        $registered = NotificationTypes::get($type);
        if ($registered === null) {
            throw new \InvalidArgumentException("Notification type '{$type}' is not registered.");
        }
        if ($registered['group'] !== $slug) {
            throw new \InvalidArgumentException("Notification type '{$type}' belongs to '{$registered['group']}', not '{$slug}'.");
        }
    }

    public static function feature(string $slug, string $type): self
    {
        return new self($slug, $type);
    }

    /** @param array<int,int|string>|Collection<int,int|string> $userIds */
    public function to(array|Collection $userIds): self
    {
        $ids = $userIds instanceof Collection ? $userIds->all() : $userIds;
        $this->userIds = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($id) => $id > 0)));

        return $this;
    }

    /**
     * @param array{title:string, body:string, icon?:string, data?:array, messageType?:?string, user?:mixed, action?:string, type?:string, id?:string} $payload
     * @return array{sent:int, filtered:int} recipients pushed to / recipients taken out by their own setting
     */
    public function send(array $payload): array
    {
        $sent = 0;
        $filtered = 0;

        foreach (array_chunk($this->userIds, self::CHUNK) as $chunk) {
            $locked = NotificationTypes::isMandatory($this->type) ? [] : NotificationTypes::lockedUserIds($chunk, $this->type, NotificationTypes::IN_APP);
            $filtered += count($locked);
            $allowed = $locked === [] ? $chunk : array_values(array_diff($chunk, $locked));
            if ($allowed === []) {
                continue;
            }

            $tokens = User::withoutProfileAppends()->whereIn('id', $allowed)
                ->where('is_logout', 0)->whereNotNull('notification_id')->where('notification_id', '!=', '')
                ->pluck('notification_id')->unique()->values()->all();
            if ($tokens === []) {
                continue;
            }

            app(PushProviders::class)->send($tokens, $payload['title'], $payload['body'], $payload['data'] ?? [], [
                'icon' => $payload['icon'] ?? '',
                'messageType' => $payload['messageType'] ?? null,
                'user' => $payload['user'] ?? null,
                'action' => $payload['action'] ?? '',
                'type' => $payload['type'] ?? '',
                'id' => $payload['id'] ?? '',
            ]);
            $sent += count($allowed);
        }

        return ['sent' => $sent, 'filtered' => $filtered];
    }
}
