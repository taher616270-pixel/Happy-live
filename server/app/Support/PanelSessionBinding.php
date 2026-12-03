<?php

namespace App\Support;

use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Session\Session;
use Illuminate\Support\Facades\DB;

/**
 * A panel session is good only while the account's password is the one it was opened with (the idea of Laravel's
 * AuthenticateSession, kept on the admin guard every panel shares: admin, preview, tenant, feature portals, ...).
 *
 * The stamp is kept PER GUARD and PER ACCOUNT ID (a map id => digest under one key per guard): a session store that carries one
 * account after another - a second login in the same browser, an identity swapped without a login event (a test's actingAs, a
 * token flow) - never reads the previous account's digest as "the password changed"; only a real change of THAT account's
 * password ends a session.
 *
 * Revoking sessions by deleting rows from the `sessions` table works only with SESSION_DRIVER=database; a deployment on
 * redis sessions deletes nothing that way. This binds each session to a keyed digest of the password hash instead, in the
 * session itself, and AuthenticateWeb (on every panel request) throws a session out when the account's password no longer
 * matches: whatever the driver, a changed or recovered password ends every OTHER session. The session that made the change
 * calls rebind() and stays in.
 */
final class PanelSessionBinding
{
    public const KEY = 'panel_password_binding';

    private static function key(string $guard): string
    {
        return self::KEY . '.' . $guard;
    }

    private static function emailKey(string $guard): string
    {
        return self::KEY . '.email.' . $guard;
    }

    private static function emailOf(mixed $user): string
    {
        return mb_strtolower((string) ($user->email ?? ''));
    }

    public static function digest(?string $passwordHash): string
    {
        return hash_hmac('sha256', (string) $passwordHash, (string) config('app.key'));
    }

    /**
     * Stamp the session when somebody signs in to a panel guard (any gate: login form, token, remember cookie). The map is
     * reset to this account: whoever the session carried before is no longer signed in, so nothing of theirs is kept.
     */
    public static function onLogin(Login $event): void
    {
        if ($event->guard !== 'admin' || ! app()->bound('session.store')) {
            return;
        }

        $session = app('session.store');
        if ($session->isStarted()) {
            $id = (string) $event->user->getAuthIdentifier();
            $session->put(self::key($event->guard), [$id => self::digest($event->user->getAuthPassword())]);
            $session->put(self::emailKey($event->guard), [$id => self::digest(self::emailOf($event->user))]);
        }
    }

    /**
     * Does this session still belong to THIS account's password? An account with no stamp in the session yet (opened before this
     * existed, or by a path that never fires the login event) is stamped now: from the next request on it is bound.
     */
    public static function holds(Session $session, $user, string $guard = 'admin'): bool
    {
        $id = (string) $user->getAuthIdentifier();
        $current = self::digest($user->getAuthPassword());
        $map = $session->get(self::key($guard));
        $map = is_array($map) ? $map : [];

        // the sign-in address is part of the credentials too: a session opened under another address ends (a session without a stamp
        // is stamped now, like the password's)
        $emails = $session->get(self::emailKey($guard));
        $emails = is_array($emails) ? $emails : [];
        $emailNow = self::digest(self::emailOf($user));
        if (! array_key_exists($id, $emails)) {
            $session->put(self::emailKey($guard), [$id => $emailNow]);
        } elseif (! hash_equals((string) $emails[$id], $emailNow)) {
            return false;
        }

        if (! array_key_exists($id, $map)) {
            // the identity changed without a login event: keep only the account that is here now
            $session->put(self::key($guard), [$id => $current]);

            return true;
        }

        return hash_equals((string) $map[$id], $current);
    }

    /**
     * After a settings form saved: when the password really changed in the database (a refused form revokes nothing), the remember-me
     * token is nulled, the sessions table is wiped (the database driver; keeps it clean and the old guarantee true) and the current
     * session is re-stamped, so every OTHER session of the account stops matching the new hash on any driver (redis too).
     */
    public static function endOtherSessionsIfThePasswordChanged(int|string $userId, string $hashBefore): void
    {
        if (DB::table('admin_users')->where('id', $userId)->value('password') === $hashBefore) {
            return;
        }

        DB::table('admin_users')->where('id', $userId)->update(['remember_token' => null]);
        DB::table('sessions')->where('user_id', $userId)->delete();
        self::rebind($userId);
    }

    /**
     * After a settings form saved: when the sign-in e-mail really changed in the database, the same revocation as a password change
     * (remember-me token, sessions rows, every other session stops matching on any driver); this session is re-stamped and stays in.
     */
    public static function endOtherSessionsIfTheEmailChanged(int|string $userId, string $emailBefore): void
    {
        if (mb_strtolower((string) DB::table('admin_users')->where('id', $userId)->value('email')) === mb_strtolower($emailBefore)) {
            return;
        }

        DB::table('admin_users')->where('id', $userId)->update(['remember_token' => null]);
        DB::table('sessions')->where('user_id', $userId)->delete();
        self::rebind($userId);
    }

    /** The session that has just changed the password keeps its place under the new one. */
    public static function rebind(int|string $userId, ?Session $session = null, string $guard = 'admin'): void
    {
        $session ??= app()->bound('session.store') ? app('session.store') : null;
        if ($session === null || ! $session->isStarted()) {
            return;
        }

        $row = DB::table('admin_users')->where('id', $userId)->first(['password', 'email']);
        $session->put(self::key($guard), [(string) $userId => self::digest($row->password ?? null)]);
        $session->put(self::emailKey($guard), [(string) $userId => self::digest(mb_strtolower((string) ($row->email ?? '')))]);
    }
}
