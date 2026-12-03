<?php

namespace App\Services\Notifications;

use App\Enums\AdminNotificationType;
use App\Helpers\AdminNotificationHelper;
use App\Helpers\CustomNotification;
use App\Jobs\SendNotificationEmail;
use App\Models\Language;
use App\Models\NotificationTemplate;
use App\Models\User;
use App\Services\Mail\RuntimeMailer;
use App\Support\FailureForLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Throwable;
use App\Services\UserCounterServices;

/**
 * The one door every notification of the app leaves through:
 *
 *   Notifier::send('account_banned', $user, ['hours' => 24]);        // to a user (a User, an id, or a list of them)
 *   Notifier::send('admin_account_deletion_request', 'admins', ['name' => $n, 'reason' => $r]);   // to the staff bell
 *
 * The text, the channels and the on/off switch come from the notification_templates row of the event (NotificationCatalog when the row is
 * missing, so a send never fails for lack of a text). {variables} are filled in the recipient's language (the translation system's
 * chain, then the default language). Who gets what is decided here and nowhere else:
 *  - disabled event: nothing is sent, unless it is mandatory (a mandatory event cannot be switched off);
 *  - a user who switched a channel of the event's type off (NotificationTypes) is skipped on that channel; in_app of a mandatory event or type cannot be switched off;
 *  - in_app writes the row of the notifications tab (official_messages), moves the unread counter and pushes it to the phone (the selected
 *    PushProvider) of users who are signed in and have a token: push is how in_app reaches the phone, not a channel;
 *  - opts.replace (for a notice that repeats, a visit for one): a person who already has a row of this event from this sender (opts.fromUserId, none = no sender)
 *    written at or after replace.since gets THAT row updated, not another one: the new text, dated now, unread again, and the push carries its id. One step per
 *    recipient (two sends of the same moment make one row). The realtime counter event `official-messages` then carries updated=true and the row's id, and
 *    counts 1 only when the row had been read (it is unread again), else 0;
 *  - email queues one SendNotificationEmail per recipient, only when the server has a mail server, the account has a verified address, the user did
 *    not switch the type's email off and the template has the email channel (never for a dialog or the panel);
 *  - panel writes the staff bell (admin_notifications), with a push to the staff when the event lists the push channel;
 *  - dialog sends nothing: the API answers with Notifier::render() and the app shows it.
 */
class Notifier
{
    /** emails one recipient may get for one type in an hour; the rest of that hour stays in the inbox only */
    public const EMAIL_PER_HOUR = 6;

    public static function emailLimitKey(int $userId, string $type): string
    {
        return 'notification-email:' . $userId . ':' . $type;
    }

    public function __construct(private readonly PushProviders $providers)
    {
    }

    /**
     * @param User|int|iterable<User|int>|string $to a user, an id, a list of either, or 'admins'
     * @param array<string,mixed> $vars values of the {variables} of the text (name, app and support are filled when not given); a value may be a
     *        Closure(string $language): string for a word that is written in the recipient's own language
     * @param array{channels?:list<string>, data?:array, icon?:string, image?:string, fromUserId?:int, panel?:array, messageType?:string, user?:User, replace?:array{since:\DateTimeInterface|string|int}, adminId?:int} $opts adminId (a staff event only) addresses the bell row to that one employee instead of every employee; channels narrows the event's own channels for this call;
     *        messageType replaces the template's message_type for this send; user (the sender) rides to the push provider, so the app opens the conversation;
     *        replace updates the person's earlier row of this event from fromUserId written at or after since instead of adding a row (see the class comment)
     * @return array{push:int, in_app:int, panel:int, email:int, skipped:?string}
     */
    public static function send(string $event, mixed $to, array $vars = [], array $opts = []): array
    {
        return app(self::class)->deliver($event, $to, $vars, $opts);
    }

    /**
     * send() for a moment that must never fail because of a notification (sign-in, a password reset, a deletion that already
     * happened): a failure is logged and the caller carries on.
     */
    public static function sendSafely(string $event, mixed $to, array $vars = [], array $opts = []): array
    {
        try {
            return self::send($event, $to, $vars, $opts);
        } catch (\Throwable $e) {
            Log::error('Notifier: send failed', ['event' => $event] + FailureForLog::of($e));

            return ['push' => 0, 'in_app' => 0, 'panel' => 0, 'email' => 0, 'skipped' => 'failed'];
        }
    }

    /** the title and body of an event in a language, for a dialog the API answers with (nothing is sent) */
    public static function render(string $event, ?string $language = null, array $vars = []): ?array
    {
        $def = app(self::class)->definition($event);
        if ($def === null) {
            return null;
        }
        $language = Language::resolve($language);
        $text = app(self::class)->textFor($def, $language);

        return app(self::class)->filled($text, $def, self::resolve(self::defaults($language) + $vars, $language));
    }

    /** render() for a reply that must never fail because of its notice (a 505, the app check): a failure answers null and is logged */
    public static function renderSafely(string $event, ?string $language = null, array $vars = []): ?array
    {
        try {
            return self::render($event, $language, $vars);
        } catch (\Throwable $e) {
            Log::error('Notifier: render failed', ['event' => $event] + FailureForLog::of($e));

            return null;
        }
    }

    /** the name of a ban restriction in the recipient's language, for the {what} of a text */
    public static function restrictionName(string $restriction): \Closure
    {
        return fn (string $language): string => \App\Support\BanRestrictions::label($restriction, $language);
    }

    private static function resolve(array $values, string $language): array
    {
        return array_map(fn ($v) => $v instanceof \Closure ? $v($language) : $v, $values);
    }

    public function deliver(string $event, mixed $to, array $vars = [], array $opts = []): array
    {
        $result = ['push' => 0, 'in_app' => 0, 'panel' => 0, 'email' => 0, 'skipped' => null];
        // checked before anything else, so a wrong replace fails in every state of the event (disabled, no recipient), not only when it sends;
        // null is "no replace" (a caller that decides at run time)
        if (($opts['replace'] ?? null) !== null) {
            $opts['replace'] = self::replaceOption($opts['replace']);
        }
        $def = $this->definition($event);
        if ($def === null) {
            Log::error('Notifier: unknown event', ['event' => $event]);

            return ['skipped' => 'unknown_event'] + $result;
        }
        if (! $def['enabled'] && ! $def['mandatory']) {
            return ['skipped' => 'disabled'] + $result;
        }
        $channels = isset($opts['channels']) ? array_values(array_intersect($def['channels'], $opts['channels'])) : $def['channels'];

        if ($def['audience'] === NotificationCatalog::ADMIN) {
            return $this->toAdmins($def, $channels, $vars, $opts) + ['skipped' => null] + $result;
        }

        return $this->toUsers($def, $channels, $this->userIds($to), $vars, $opts) + $result;
    }

    /**
     * The event as one array: the row of the table, else the catalogue's.
     *
     * @return array{key:string, audience:string, channels:list<string>, variables:list<string>, enabled:bool, mandatory:bool, type:?string, message_type:?string, panel_type:?string, row:?NotificationTemplate}|null
     */
    public function definition(string $event): ?array
    {
        $row = NotificationTemplates::find($event);
        if ($row !== null) {
            return [
                'key' => $event, 'audience' => $row->audience, 'channels' => $row->channelList(), 'variables' => $row->variableList(),
                'enabled' => (bool) $row->enabled, 'mandatory' => (bool) $row->mandatory, 'type' => $row->type_key,
                'message_type' => $row->message_type, 'panel_type' => $row->panel_type, 'row' => $row,
            ];
        }
        $c = NotificationCatalog::get($event);
        if ($c === null) {
            return null;
        }

        return [
            'key' => $event, 'audience' => $c['audience'], 'channels' => $c['channels'], 'variables' => $c['variables'],
            'enabled' => $c['enabled'], 'mandatory' => $c['mandatory'], 'type' => $c['type'], 'message_type' => $c['message_type'],
            'panel_type' => $c['panel_type'] ?? null, 'row' => null,
        ];
    }

    /** @return array{title:string, body:string} */
    public function textFor(array $def, string $language): array
    {
        if ($def['row'] instanceof NotificationTemplate) {
            $text = NotificationTemplates::textOf($def['row'], $language);
            if (trim($text['title']) !== '' && trim($text['body']) !== '') {
                return $text;
            }
        }

        return NotificationCatalog::text($def['key'], $language) ?? ['title' => $def['key'], 'body' => ''];
    }

    /** @return array{title:string, body:string} */
    public function filled(array $text, array $def, array $values): array
    {
        return [
            'title' => NotificationTemplates::fill($text['title'], $def['variables'], $values),
            'body' => NotificationTemplates::fill($text['body'], $def['variables'], $values),
        ];
    }

    /**
     * The email's own texts (subject, header, message) with the variables filled. An event without a row, or a row without email text, sends the
     * in-app text.
     *
     * @return array{subject:string, header:string, body:string}
     */
    public function emailFilled(array $def, string $language, array $inApp, array $values): array
    {
        $text = $def['row'] instanceof NotificationTemplate
            ? NotificationTemplates::emailTextOf($def['row'], $language)
            : ['subject' => $inApp['title'], 'header' => $inApp['title'], 'body' => $inApp['body']];
        $fill = fn (string $s, string $fallback) => NotificationTemplates::fill(trim($s) !== '' ? $s : $fallback, $def['variables'], $values);

        return ['subject' => $fill($text['subject'], $inApp['title']), 'header' => $fill($text['header'], $inApp['title']), 'body' => $fill($text['body'], $inApp['body'])];
    }

    /** the logo of an event's email: the picture its template carries, else the app logo of the settings; none at all when neither is set */
    public static function emailLogoUrl(array $def): ?string
    {
        $own = $def['row'] instanceof NotificationTemplate ? trim((string) $def['row']->email_logo) : '';

        $logo = $own !== '' ? $own : trim((string) \App\Services\SettingsService::getSettingValue('app_logo'));

        return $logo === '' ? null : \App\Admin\Support\SafeUrl::of(getImagePath($logo));
    }

    /** the values every text may use without the caller passing them */
    private static function defaults(string $language): array
    {
        return [
            'app' => CustomNotification::appNameOrBrand($language),
            'support' => __('customer service', [], $language),
        ];
    }

    /** @return list<int> */
    private function userIds(mixed $to): array
    {
        $list = is_iterable($to) ? $to : [$to];
        $ids = [];
        foreach ($list as $one) {
            $id = $one instanceof User ? $one->id : $one;
            if (is_numeric($id) && (int) $id > 0) {
                $ids[(int) $id] = (int) $id;
            }
        }

        return array_values($ids);
    }

    private function toUsers(array $def, array $channels, array $ids, array $vars, array $opts): array
    {
        $out = ['push' => 0, 'in_app' => 0, 'panel' => 0, 'email' => 0];
        // a caller may narrow with 'push': the phone alert of in_app only, the inbox row being its own (an announcement already stored)
        $narrow = $opts['channels'] ?? null;
        $storeInbox = ! (is_array($narrow) && in_array('push', $narrow, true) && ! in_array('in_app', $narrow, true));
        $wantInApp = in_array('in_app', $channels, true) || ($narrow !== null && in_array('push', $narrow, true) && in_array('in_app', $def['channels'], true));
        $wantEmail = in_array('email', $channels, true);
        if ($ids === [] || (! $wantInApp && ! $wantEmail)) {
            return $out;
        }

        // who may receive it on each channel: in_app of a mandatory event or type cannot be switched off, email always can
        $inAppIds = $ids;
        if ($def['type'] !== null && ! $def['mandatory'] && ! NotificationTypes::isMandatory($def['type'])) {
            $inAppIds = array_values(array_diff($ids, NotificationTypes::lockedUserIds($ids, $def['type'], NotificationTypes::IN_APP)));
        }
        $wantInApp = $wantInApp && $inAppIds !== [];
        // email needs a type (that is where the preference lives) and a mail server; the preference is not read when neither holds
        $emailIds = [];
        if ($wantEmail && $def['type'] !== null && app(RuntimeMailer::class)->configured()) {
            $emailIds = NotificationTypes::allowedUserIds($ids, $def['type'], NotificationTypes::EMAIL);
        }
        $wantEmail = $emailIds !== [];
        if (! $wantInApp && ! $wantEmail) {
            return $out;
        }
        $users = User::query()->whereIn('id', array_values(array_unique(array_merge($wantInApp ? $inAppIds : [], $wantEmail ? $emailIds : []))))
            ->get(['id', 'name', 'lan', 'notification_id', 'is_logout', 'email', 'email_verified_at']);
        $inAppSet = array_flip($inAppIds);
        $emailSet = array_flip($emailIds);

        // one text per language, one send per language
        $byLanguage = [];
        foreach ($users as $user) {
            $byLanguage[Language::resolve($user->lan)][] = $user;
        }

        $push = $wantInApp && $this->providers->active()->configured();
        foreach ($byLanguage as $language => $group) {
            $text = $this->textFor($def, $language);
            $shared = self::resolve(self::defaults($language) + $vars, $language);

            // {name} is the recipient's own name: a text that names the user is built per user, the rest once
            $perUser = in_array('name', $def['variables'], true) && ! array_key_exists('name', $vars);
            $buckets = $perUser ? array_map(fn ($u) => [$u], $group) : [$group];

            foreach ($buckets as $bucket) {
                $values = $perUser ? ['name' => (string) $bucket[0]->name] + $shared : $shared;
                $filled = $this->filled($text, $def, $values);

                if ($wantEmail) {
                    $email = $this->emailFilled($def, $language, $text, $values);
                    $logo = self::emailLogoUrl($def);
                    foreach ($bucket as $u) {
                        if (isset($emailSet[$u->id]) && $u->confirmedEmail() !== null) {
                            // a cap per recipient and type per hour: what is over it stays in the inbox only
                            if (! RateLimiter::attempt(self::emailLimitKey((int) $u->id, (string) $def['type']), self::EMAIL_PER_HOUR, fn () => true, 3600)) {
                                continue;
                            }
                            try {
                                SendNotificationEmail::dispatch((int) $u->id, (string) $def['type'], $email['header'], $email['body'], (string) $values['app'], $email['subject'], $logo, $language);
                                $out['email']++;
                            } catch (Throwable $e) {
                                // a queue that is down must not stop the inbox row below
                                Log::error('Notifier: email not queued', ['event' => $def['key']] + FailureForLog::of($e));
                            }
                        }
                    }
                }

                $inApp = $wantInApp ? array_values(array_filter($bucket, fn ($u) => isset($inAppSet[$u->id]))) : [];
                if ($inApp === []) {
                    continue;
                }

                // the inbox row first: its id is what the push carries (one recipient), so the app opens the inbox on this notification
                $inboxId = null;
                // a title that fills to nothing (a text of just the app name, with no app name set) would be an inbox row nobody can draw: it shows its body
                $inboxTitle = trim($filled['title']) !== '' ? $filled['title'] : $filled['body'];
                if ($storeInbox && isset($opts['replace'])) {
                    $inboxId = $this->storeReplacing($def, $inApp, $filled['body'], $inboxTitle, $opts);
                    $out['in_app'] += count($inApp);
                } elseif ($storeInbox) {
                    $inboxId = FirebaseNotificationService::sendOfficialMessage(
                        array_map(fn ($u) => (int) $u->id, $inApp), $filled['body'], $inboxTitle, 1, null, $inboxTitle,
                        $opts['image'] ?? null, $opts['fromUserId'] ?? null, $this->storedType($def), (string) $def['key'], (array) ($opts['data'] ?? []),
                    );
                    $counters = new UserCounterServices();
                    foreach ($inApp as $u) {
                        $counters->eventUser($u, 'official-messages', 1);
                    }
                    $out['in_app'] += count($inApp);
                }

                if ($push) {
                    $tokens = [];
                    foreach ($inApp as $u) {
                        if (! $u->is_logout && is_string($u->notification_id) && $u->notification_id !== '') {
                            $tokens[$u->notification_id] = $u->notification_id;
                        }
                    }
                    if ($tokens !== []) {
                        $data = $opts['data'] ?? (count($ids) === 1 ? ['user_id' => $ids[0]] : []);
                        if ($inboxId) {
                            $data += ['official_message_id' => (string) $inboxId, 'inbox_type' => '1'];
                        }
                        if ($this->storedType($def) !== null) {
                            $data += ['notification_type' => $this->storedType($def)];
                        }
                        $this->providers->send(array_values($tokens), $filled['title'], $filled['body'], $data, [
                            'messageType' => $opts['messageType'] ?? $def['message_type'], 'icon' => $opts['icon'] ?? '', 'delivery_ref' => $opts['delivery_ref'] ?? null,
                        ] + (($opts['user'] ?? null) instanceof User ? ['user' => $opts['user']] : []));
                        $out['push'] += count($tokens);
                    }
                }
            }
        }

        return $out;
    }

    /**
     * The inbox rows of $inApp under opts.replace: a person who already has this event from this sender since the moment gets that row
     * updated (see OfficialMessageInbox::replaceOrStore), the others a new one. The app is told through the same realtime event as for a
     * new row, with `updated` and the row's id: its counter is 1 when the row had been read (it counts as unread again) and 0 when it was
     * unread already (nothing new to count).
     *
     * @param list<User> $inApp
     * @return ?int the row's id when there is one recipient (what the push carries)
     */
    private function storeReplacing(array $def, array $inApp, string $body, string $title, array $opts): ?int
    {
        $counters = new UserCounterServices();
        $id = null;
        foreach ($inApp as $u) {
            $stored = FirebaseNotificationService::replaceOfficialMessage(
                (int) $u->id, $opts['replace']['since'], (string) $def['key'], $body, $title, 1, null, $title,
                $opts['image'] ?? null, $opts['fromUserId'] ?? null, $this->storedType($def), (array) ($opts['data'] ?? []),
            );
            $id = $stored['id'];
            if ($stored['replaced']) {
                $counters->eventUser($u, 'official-messages', $stored['was_read'] ? 1 : 0, ['updated' => true, 'official_message_id' => $id]);
            } else {
                $counters->eventUser($u, 'official-messages', 1);
            }
        }

        return count($inApp) === 1 ? $id : null;
    }

    /**
     * opts.replace as one shape: `since` is the moment an earlier row of the same person, event and sender must have been written at or after
     * to be replaced (a DateTimeInterface, a date string or a unix time). A wrong value is a bug of the caller, not a reason to add a second row.
     *
     * @return array{since: Carbon}
     */
    private static function replaceOption(mixed $replace): array
    {
        $since = is_array($replace) ? ($replace['since'] ?? null) : null;
        $at = match (true) {
            $since instanceof \DateTimeInterface => Carbon::instance($since),
            is_int($since) => Carbon::createFromTimestamp($since),
            is_string($since) && trim($since) !== '' => Carbon::parse($since),
            default => throw new \InvalidArgumentException('Notifier: opts.replace needs since (a DateTimeInterface, a date string or a unix time)'),
        };

        return ['since' => $at->setTimezone((string) config('app.timezone'))];
    }

    /** the type the notifications tab filters by */
    private function storedType(array $def): ?string
    {
        return ($def['type'] !== null && NotificationTypes::has($def['type'])) ? $def['type'] : null;
    }

    private function toAdmins(array $def, array $channels, array $vars, array $opts): array
    {
        $out = ['push' => 0, 'in_app' => 0, 'panel' => 0, 'email' => 0];
        if (! in_array('panel', $channels, true)) {
            return $out;
        }
        // the staff panel has one language: the default one
        $language = Language::defaultCode();
        $filled = $this->filled($this->textFor($def, $language), $def, self::resolve(self::defaults($language) + $vars, $language));
        // the type the staff switch on and off: a feature's own key, else the base's panel type (My notification settings)
        $typeKey = AdminNotificationTypes::keyOf($def);
        $type = AdminNotificationType::tryFrom($typeKey) ?? $typeKey;

        AdminNotificationHelper::notify($type, $filled['title'], $filled['body'], null, $opts['data'] ?? [], isset($opts['adminId']) ? (int) $opts['adminId'] : null, in_array('push', $channels, true));
        $out['panel'] = 1;

        return $out;
    }
}
