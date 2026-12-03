<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Services\Social;

use App\Contracts\Auth\BindsIdentity;
use App\Contracts\Auth\LoginMethod;
use App\Contracts\Auth\RecallsByColumn;
use App\Helpers\Common;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AdvancedLogin\Contracts\HasSetupGuide;
use Modules\AdvancedLogin\Contracts\LinksIdentity;
use Modules\AdvancedLogin\Services\LoginRefusal;

/**
 * The LoginMethod of every OAuth-code platform (Facebook, TikTok, X, Snapchat): login, recall and bind all ask the SocialProvider who the
 * caller is and trust nothing else in the request.
 */
final class SocialLoginMethod implements LoginMethod, RecallsByColumn, BindsIdentity, LinksIdentity, HasSetupGuide
{
    public function __construct(
        private readonly SocialProvider $provider,
        private readonly SocialAccounts $accounts,
    ) {
    }

    public function provider(): SocialProvider
    {
        return $this->provider;
    }

    public function type(): string
    {
        return $this->provider->type();
    }

    public function feature(): ?string
    {
        return $this->provider->feature();
    }

    public function loginRules(Request $request): array
    {
        return [
            'code' => ['required', 'string', 'max:2048'],
            'code_verifier' => ['sometimes', 'nullable', 'string', 'max:128'],
            'lat' => ['sometimes', 'numeric', 'between:-90,90'],
            'long' => ['sometimes', 'numeric', 'between:-180,180'],
            'iso' => ['sometimes', 'string', 'size:2'],
            'uid' => ['nullable'],
        ];
    }

    public function registerRules(Request $request): array
    {
        return [];
    }

    public function authenticate(array $fields): User|JsonResponse
    {
        try {
            $identity = $this->provider->verify($fields);

            return $this->accounts->findOrCreate($this->provider->column(), $identity, $fields);
        } catch (\Throwable $exception) {
            if ($exception instanceof \App\Exceptions\UserBannedException) {
                return app(\App\Services\BanGuard::class)->loginRefusal($exception->ban);
            }

            return Common::apiResponse(false, LoginRefusal::message($exception, $this->type() . ' login failed'), null, 422);
        }
    }

    public function register(Request $request): User|JsonResponse
    {
        return Common::apiResponse(false, 'invalid login method', null, 422);
    }

    public function recallColumns(): array
    {
        return [$this->provider->column()];
    }

    /** Restoring a deleted account is decided by a code exchanged right here, never by a bare id from the body. */
    public function recallIdentity(Request $request): array
    {
        $identity = $this->provider->verify($request->all());

        return [
            $this->provider->column() => $identity->id,
            'name' => $request['name'],
            'uid' => $request['uid'],
        ];
    }

    public function setupGuide(?string $variant = null): array
    {
        return $this->provider->setupGuide();
    }

    public function testConnection(?string $variant = null): array
    {
        return $this->provider->testConnection();
    }

    public function clientConfig(): array
    {
        return $this->provider->clientConfig();
    }

    public function carriesIdentity(Request $request): bool
    {
        $platform = $request->input('social_type');

        // only text names a platform: a list or a map (social_type[]=x) is nobody's, and casting it to text raises a PHP error
        return is_string($platform) && $platform === $this->type();
    }

    public function holdsIdentity(User $user): bool
    {
        return (bool) $user->{$this->provider->column()};
    }

    public function linkState(User $user): array
    {
        return ['bound' => $this->holdsIdentity($user), 'hint' => null];
    }

    public function bindIdentity(User $user, Request $request): bool
    {
        if (! $this->carriesIdentity($request) || $this->holdsIdentity($user)) {
            return false;
        }

        $identity = $this->provider->verify($request->all());
        if ($this->accounts->takenByAnother($this->provider->column(), (int) $user->id, $identity->id)) {
            throw new \Exception($this->provider->refusal('this {t} account is restricted with another account'));
        }
        $user->{$this->provider->column()} = $identity->id;

        return true;
    }
}
