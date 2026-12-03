<?php

declare(strict_types=1);

namespace Modules\Profile\Support;

use App\Features\FeatureRegistry;
use App\Models\User;
use App\Services\AppFeatureService;
use Illuminate\Support\Collection;

/**
 * The profile carries `extensions.<slug>` = {v, ...the feature's fields}, filled by the feature
 * itself, so the base never names a feature's data (vip, level, agency...).
 *
 *   ProfileFields::register('chat', 1, ['show_chat' => 'self', 'online' => 'public'],
 *       fn (Collection $users): array => [$userId => ['show_chat' => true, 'online' => false], ...]);
 *
 * - One resolver call per feature per request, for every user at once (no N+1): it gets the users and answers keyed
 *   by user id.
 * - Visibility per field: `public` (anyone), `self` (the user looking at his own profile), `admin` (never in the app
 *   API). A field the resolver returns but did not declare is dropped.
 * - A feature switched off in the panel (its app_switch row) is absent; so is a user the resolver says nothing about,
 *   a user nobody asked for, a user with no field this viewer may see, and a feature whose resolver threw.
 * - "self" is the authenticated account looking at its own id (a sub-account or a switched account is itself).
 * - The value is always an object with `v`; a slug is the feature's slug exactly.
 */
final class ProfileFields
{
    public const VISIBILITIES = ['public', 'self', 'admin'];

    /** @var array<string,array{version:int,fields:array<string,string>,resolver:\Closure,switch:string}> */
    private static array $features = [];

    /**
     * @param array<string,string> $fields field => public|self|admin
     * @param callable(Collection<int,User>):array<int,array<string,mixed>> $resolver
     */
    public static function register(string $slug, int $version, array $fields, callable $resolver, ?string $appSwitch = null): void
    {
        if (! preg_match(FeatureRegistry::SLUG_PATTERN, $slug) || str_contains($slug, '__')) {
            throw new \InvalidArgumentException("ProfileFields: '{$slug}' is not a feature slug");
        }
        // the same declaration again (a provider booting twice in one process: PHPUnit, a re-boot) just replaces the
        // resolver; a different one under the same slug is a second owner and is refused
        if (isset(self::$features[$slug]) && (self::$features[$slug]['version'] !== $version || self::$features[$slug]['fields'] !== $fields)) {
            throw new \LogicException("ProfileFields: '{$slug}' is registered twice with different fields");
        }
        if ($version < 1) {
            throw new \InvalidArgumentException("ProfileFields({$slug}): version starts at 1");
        }
        foreach ($fields as $field => $visibility) {
            if (! is_string($field) || ! preg_match('/^[a-z][a-z0-9_]{0,63}$/D', $field) || $field === 'v') {
                throw new \InvalidArgumentException("ProfileFields({$slug}): '{$field}' is not a field name");
            }
            if (! in_array($visibility, self::VISIBILITIES, true)) {
                throw new \InvalidArgumentException("ProfileFields({$slug}.{$field}): visibility is one of " . implode('|', self::VISIBILITIES));
            }
        }
        self::$features[$slug] = [
            'version' => $version,
            'fields' => $fields,
            'resolver' => \Closure::fromCallable($resolver),
            'switch' => $appSwitch ?? $slug,
        ];
    }

    /** test seam */
    public static function forget(string $slug): void
    {
        unset(self::$features[$slug]);
    }

    /**
     * @param iterable<User> $users
     * @return array<int,array<string,array<string,mixed>>> userId => slug => {v, fields...} (users with nothing are absent)
     */
    public static function forUsers(iterable $users, ?int $viewerId, bool $admin = false): array
    {
        $users = Collection::make($users)->filter(fn ($u) => $u instanceof User)->keyBy(fn (User $u) => (int) $u->getKey());
        if ($users->isEmpty() || self::$features === []) {
            return [];
        }

        $out = [];
        foreach (self::$features as $slug => $feature) {
            if (! AppFeatureService::isEnable($feature['switch'])) {
                continue;
            }
            try {
                $answers = ($feature['resolver'])($users->values());
            } catch (\Throwable $e) {
                report($e); // one optional feature failing never takes the profile down: its extension is just absent

                continue;
            }
            foreach ((array) $answers as $userId => $values) {
                $userId = (int) $userId;
                if (! $users->has($userId) || ! is_array($values)) {
                    continue;
                }
                $seen = $admin ? ['public', 'self', 'admin'] : ($viewerId === $userId ? ['public', 'self'] : ['public']);
                $visible = [];
                foreach ($values as $field => $value) {
                    if (isset($feature['fields'][$field]) && in_array($feature['fields'][$field], $seen, true)) {
                        $visible[$field] = $value;
                    }
                }
                if ($visible !== []) {
                    $out[$userId][$slug] = ['v' => $feature['version']] + $visible;
                }
            }
        }

        return $out;
    }

    /** the `extensions` value of one profile: a JSON object, `{}` when no feature has anything to show */
    public static function forUser(User $user, ?int $viewerId): array|\stdClass
    {
        return self::forUsers([$user], $viewerId)[(int) $user->getKey()] ?? new \stdClass();
    }
}
