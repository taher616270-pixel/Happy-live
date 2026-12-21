<?php

declare(strict_types=1);

namespace App\Support\Auth;

use App\Contracts\Auth\LoginMethod;
use App\Services\AppFeatureService;

/**
 * The sign-in methods this server offers, by `type`. register() is called while providers boot and touches no database; the
 * "is its extension switched on" question is asked lazily, per request, in find(): an extension that is off answers null, and
 * the route replies exactly what an unknown method always got (422 invalid login method).
 */
final class AuthMethodRegistry
{
    /** @var array<string, LoginMethod> */
    private array $methods = [];

    public function register(LoginMethod $method): void
    {
        $this->methods[$method->type()] = $method;
    }

    public function find(string $type): ?LoginMethod
    {
        // Older mobile builds used these email/password labels. Normalize them
        // to the canonical method instead of rejecting a valid sign-in method.
        $normalizedType = strtolower(trim($type));
        $type = match ($normalizedType) {
            'email', 'email_password', 'email-password', 'email_pass' => 'email_pass',
            default => $type,
        };

        $method = $this->methods[$type] ?? null;
        if ($method === null) {
            return null;
        }

        $feature = $method->feature();

        return $feature === null || AppFeatureService::isEnable($feature) ? $method : null;
    }

    /** the `type` a request that names none is answered by: the old app's register carries no type (set by the add-on that owns that method) */
    private ?string $untypedType = null;

    /** an add-on says which of its methods the type-less legacy request belongs to; the base never names one */
    public function legacyUntyped(string $type): void
    {
        $this->untypedType = $type;
    }

    /** find(), but a request with no type (null or empty) goes to the legacy-untyped method when an add-on set one */
    public function findForRequest(?string $type): ?LoginMethod
    {
        return $this->find(($type === null || $type === '') ? (string) $this->untypedType : $type);
    }

    /** @return list<LoginMethod> every installed method, switched on or off (a request that carries the identity of one that is off is refused, not dropped) */
    public function registered(): array
    {
        return array_values($this->methods);
    }

    /** @return list<string> the users columns a registered sign-in method may restore a deleted account by (the only columns recall-account accepts) */
    public function recallColumns(): array
    {
        $columns = [];
        foreach ($this->methods as $method) {
            if ($method instanceof \App\Contracts\Auth\RecallsByColumn) {
                $columns = array_merge($columns, $method->recallColumns());
            }
        }

        return array_values(array_unique($columns));
    }

    /** @return list<LoginMethod> the methods a client may use right now */
    public function available(): array
    {
        return array_values(array_filter($this->methods, fn (LoginMethod $m): bool => $this->find($m->type()) !== null));
    }
}
