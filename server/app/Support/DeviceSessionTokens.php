<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Relations\Relation;
use Laravel\Sanctum\Contracts\HasAbilities;

/**
 * The one answer to "does this token count as the account's device session?".
 *
 * CheckLatestToken enforces one signed-in device by requiring that the token a
 * request authenticated with is the account's newest token. "Newest" was
 * literally MAX(personal_access_tokens.id) for the user, with no condition on
 * what the token was for - so every createToken() anywhere in the codebase
 * silently became a login on a new device.
 *
 * That is fine while the only caller is the login flow. It is not fine for the
 * tokens the platform mints on the user's behalf while they are already signed
 * in. A feature that mints one to hand a webview does it: the moment
 * the user opened that webview, their app token stopped being the newest, and the
 * very next request from the app came back 505 "Another device login with your
 * account" - on the same phone.
 *
 * The same shape hits internal accounts through QA tooling, which mints
 * tokens the same way: an account whose newest token is a tool token is
 * locked out of the app until it signs in again.
 *
 * THE DISCRIMINATOR IS THE ABILITY, NOT THE NAME. Sanctum already models this:
 * a token either grants the whole account ('*', which is what createToken()
 * gives by default) or it grants a named subset. A token that does not carry
 * the wildcard is not standing in for the person at a device, so it neither
 * claims the session nor is measured against it. Matching on the token's name
 * would tie the rule to a string that any new caller can spell differently by
 * accident - which is exactly how this got here.
 *
 * NOTHING TO MIGRATE. Every token that exists carries ["*"], with no other abilities value anywhere. So every token
 * already issued stays a device session and the rule keeps behaving exactly as
 * it does today; only the callers changed below start minting anything else.
 *
 * THE TRADE-OFF, STATED. A service token is no longer revoked by the owner
 * signing in somewhere else - it now outlives that, and dies only with an
 * explicit logout ($user->tokens()->delete()). That is the price of an embedded
 * webview surviving a session at all. If it needs bounding, the lever is
 * Sanctum's third createToken() argument (an expiry), which is a product
 * decision about how long a service session may last, not something to pick here.
 */
final class DeviceSessionTokens
{
    /**
     * Sanctum's wildcard. A token that grants the entire account is the
     * account's session; this is what createToken() issues when no abilities
     * are named, which is why every pre-existing token qualifies.
     */
    public const SESSION_ABILITY = '*';

    /**
     * What the platform mints for itself on a signed-in user's behalf - a webview
     * launch, a QA probe, a load generator. One ability, so there is a single
     * thing to grep for and a single thing to widen if a service ever needs to
     * be told apart from another.
     */
    public const SERVICE_ABILITIES = ['service'];

    /**
     * Whether this token stands in for the person at a device.
     *
     * Sanctum's own can() is the predicate, so an in-memory token and a token
     * read back from the database are judged by identical code.
     */
    public static function isSession(?HasAbilities $token): bool
    {
        return $token !== null && $token->can(self::SESSION_ABILITY);
    }

    /**
     * Narrow a personal_access_tokens query to the session tokens.
     *
     * JSON_CONTAINS over the abilities column: MySQL 8 and MariaDB 10.4:
     * JSON_CONTAINS('["*"]', '"*"') is 1 and JSON_CONTAINS('["service"]', '"*"')
     * is 0. Done in SQL rather than by loading the rows because the table grows
     * by one row per login and is never pruned, so filtering in PHP would get slower for exactly the people who
     * use the app most.
     *
     * @template T of \Illuminate\Database\Eloquent\Builder|Relation
     * @param  T  $query
     * @return T
     */
    public static function only($query)
    {
        $query->whereJsonContains('abilities', self::SESSION_ABILITY);

        return $query;
    }
}
