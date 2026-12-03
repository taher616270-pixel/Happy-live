<?php

namespace App\Services\Notifications;

/**
 * The notifications the BASE sends, written once (a ready catalogue, not a template the admin builds).
 *
 * Two readers: the seeder/migration that plants these rows into `notification_templates`, and Notifier, which falls back to
 * this file when a row is missing (a fresh deploy before its migration, a row somebody deleted) so a send never fails for lack of a
 * text. A feature declares its own events in feature.json (slots.notification_types) with the same row shape; they never go here.
 *
 * A user event's channels are in_app (the inbox, and the phone alert that rides on it) and email (added to every event that is not a dialog); push is not a channel. Variables are written {like_this}, one syntax everywhere. `type` is the NotificationTypes key the user can switch off (every type can be switched off: none is hidden):
 * 'system' for the account, security and payment messages; null = no switch. `mandatory` is the EVENT's: the admin cannot
 * switch the event itself off in the notifications screen.
 */
final class NotificationCatalog
{
    public const USER = 'user';

    public const ADMIN = 'admin';

    /** @var array<string, array<string,mixed>>|null */
    private static ?array $rows = null;

    /** @return array<string, array<string,mixed>> key => definition */
    public static function all(): array
    {
        return self::$rows ??= self::build();
    }

    /** @return array<string,mixed>|null */
    public static function get(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }

    /** @return list<string> */
    public static function keys(string $audience): array
    {
        return array_keys(array_filter(self::all(), fn (array $row) => $row['audience'] === $audience));
    }

    /** the text of one language of an event; the other languages come from the translation system, English is the last resort */
    public static function text(string $key, string $language): ?array
    {
        $row = self::get($key);
        if ($row === null) {
            return null;
        }

        return $row['texts'][$language] ?? $row['texts']['en'] ?? null;
    }

    /** Test seam: forget the memo. */
    public static function flush(): void
    {
        self::$rows = null;
    }

    private static function build(): array
    {
        $user = fn (string $key, array $channels, array $vars, array $en, array $ar, array $more = []) => [$key => array_merge([
            'audience' => self::USER, 'channels' => NotificationTemplates::normalizeChannels($channels, self::USER, true), 'variables' => $vars, 'enabled' => true, 'mandatory' => false,
            'editable' => true, 'type' => null, 'message_type' => null,
            'texts' => ['en' => ['title' => $en[0], 'body' => $en[1]], 'ar' => ['title' => $ar[0], 'body' => $ar[1]]],
        ], $more)];

        $admin = fn (string $key, array $channels, array $vars, array $en, array $ar, array $more = []) => [$key => array_merge([
            'audience' => self::ADMIN, 'channels' => $channels, 'variables' => $vars, 'enabled' => true, 'mandatory' => false,
            'editable' => false, 'type' => null, 'message_type' => null,
            'texts' => ['en' => ['title' => $en[0], 'body' => $en[1]], 'ar' => ['title' => $ar[0], 'body' => $ar[1]]],
        ], $more)];

        return array_merge(
            $user('account_welcome', ['in_app'], ['name', 'app'],
                [__('Welcome, {name}', [], 'en'), __('Your {app} account is ready. Start exploring.', [], 'en')],
                [__('Welcome, {name}', [], 'ar'), __('Your {app} account is ready. Start exploring.', [], 'ar')],
                ['type' => 'system']),
            $user('account_banned', ['in_app'], ['app', 'hours'],
                [__('Your account is banned', [], 'en'), __('You can\'t sign in to {app} for another {hours} hours. To object, contact customer service.', [], 'en')],
                [__('Your account is banned', [], 'ar'), __('You can\'t sign in to {app} for another {hours} hours. To object, contact customer service.', [], 'ar')],
                ['mandatory' => true, 'type' => 'system', 'message_type' => 'ban-user']),
            $user('account_banned_permanent', ['in_app'], ['app'],
                [__('Your account is permanently banned', [], 'en'), __('You can no longer sign in to {app}. To object, contact customer service.', [], 'en')],
                [__('Your account is permanently banned', [], 'ar'), __('You can no longer sign in to {app}. To object, contact customer service.', [], 'ar')],
                ['mandatory' => true, 'type' => 'system', 'message_type' => 'ban-user']),
            $user('account_unbanned', ['in_app'], ['app'],
                [__('Your account is active again', [], 'en'), __('You can use {app} again.', [], 'en')],
                [__('Your account is active again', [], 'ar'), __('You can use {app} again.', [], 'ar')],
                ['mandatory' => true, 'type' => 'system', 'message_type' => 'remove-ban-user']),
            $user('account_ban_expired', ['in_app'], ['app'],
                [__('Your ban has ended', [], 'en'), __('You can sign in to {app} again.', [], 'en')],
                [__('Your ban has ended', [], 'ar'), __('You can sign in to {app} again.', [], 'ar')],
                ['mandatory' => true, 'type' => 'system', 'message_type' => 'remove-ban-user']),
            $user('restriction_applied', ['in_app'], ['what', 'until', 'reason'],
                [__('Your account is restricted', [], 'en'), __('You are banned from {what} until {until}. Reason: {reason}', [], 'en')],
                [__('Your account is restricted', [], 'ar'), __('You are banned from {what} until {until}. Reason: {reason}', [], 'ar')],
                ['mandatory' => true, 'type' => 'system', 'message_type' => 'ban-user']),
            $user('restriction_applied_permanent', ['in_app'], ['what', 'reason'],
                [__('Your account is restricted', [], 'en'), __('You are permanently banned from {what}. Reason: {reason}', [], 'en')],
                [__('Your account is restricted', [], 'ar'), __('You are permanently banned from {what}. Reason: {reason}', [], 'ar')],
                ['mandatory' => true, 'type' => 'system', 'message_type' => 'ban-user']),
            $user('restriction_lifted', ['in_app'], ['what'],
                [__('Restriction lifted', [], 'en'), __('Your restriction on {what} has been lifted.', [], 'en')],
                [__('Restriction lifted', [], 'ar'), __('Your restriction on {what} has been lifted.', [], 'ar')],
                ['mandatory' => true, 'type' => 'system', 'message_type' => 'remove-ban-user']),
            $user('password_changed', ['in_app'], ['support'],
                [__('Password changed', [], 'en'), __('Your password was changed and all devices were signed out. If this wasn\'t you, contact {support}.', [], 'en')],
                [__('Password changed', [], 'ar'), __('Your password was changed and all devices were signed out. If this wasn\'t you, contact {support}.', [], 'ar')],
                ['mandatory' => true, 'type' => 'system']),
            $user('session_replaced', ['dialog'], ['device'],
                [__('You were signed out', [], 'en'), __('Your account was signed in on another device ({device}). If this wasn\'t you, change your password.', [], 'en')],
                [__('You were signed out', [], 'ar'), __('Your account was signed in on another device ({device}). If this wasn\'t you, change your password.', [], 'ar')],
                ['mandatory' => true, 'type' => 'system']),
            $user('app_update_required', ['dialog'], ['app'],
                [__('Update required', [], 'en'), __('Please update {app} to the latest version to continue.', [], 'en')],
                [__('Update required', [], 'ar'), __('Please update {app} to the latest version to continue.', [], 'ar')],
                ['mandatory' => true, 'type' => 'system']),

            $admin('admin_account_deletion_request', ['panel'], ['name', 'reason'],
                [__('Account deleted', [], 'en'), __('{name} deleted their account. Reason: {reason}', [], 'en')],
                [__('Account deleted', [], 'ar'), __('{name} deleted their account. Reason: {reason}', [], 'ar')],
                ['panel_type' => 'account_deleted']),
            $admin('admin_user_registered', ['panel'], ['name'],
                [__('New user', [], 'en'), __('{name} joined', [], 'en')],
                [__('New user', [], 'ar'), __('{name} joined', [], 'ar')],
                ['enabled' => false, 'panel_type' => 'new_user']),
            $admin('admin_push_unhealthy', ['panel', 'push'], ['reason'],
                [__('Push is down', [], 'en'), __('The push check failed: {reason}. Review the notification provider settings.', [], 'en')],
                [__('Push is down', [], 'ar'), __('The push check failed: {reason}. Review the notification provider settings.', [], 'ar')],
                ['panel_type' => 'push_unhealthy']),
            $admin('admin_ban_applied', ['panel'], ['name', 'admin', 'reason'],
                [__('{name} banned', [], 'en'), __('By {admin}. Reason: {reason}', [], 'en')],
                [__('{name} banned', [], 'ar'), __('By {admin}. Reason: {reason}', [], 'ar')],
                ['enabled' => false, 'panel_type' => 'ban_applied']),
        );
    }
}
