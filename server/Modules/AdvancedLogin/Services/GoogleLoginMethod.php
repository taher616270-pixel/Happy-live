<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Services;

use App\Contracts\Auth\LoginMethod;
use App\Domain\Repositories\UserRepository;
use App\Exceptions\CValidationException;
use App\Helpers\Common;
use App\Models\User;
use App\Services\SettingsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Google. The identity is what Google signed: the id token is verified against the panel's google_client_id and the stored id is the
 * token's `sub`, never an id the caller names (an id from the body would let anyone claim a victim's account before the victim
 * signs in). A google_id in the body is only compared with the token's, so a stale client value fails loudly.
 */
class GoogleLoginMethod implements LoginMethod, \App\Contracts\Auth\RecallsByColumn, \App\Contracts\Auth\BindsIdentity, \Modules\AdvancedLogin\Contracts\LinksIdentity, \Modules\AdvancedLogin\Contracts\HasSetupGuide
{
    public const TYPE = 'google';

    public function __construct(
        private readonly GoogleAccounts $accounts,
        private readonly GoogleIdToken $token,
        private readonly UserRepository $users,
    ) {
    }

    public function type(): string
    {
        return self::TYPE;
    }

    /** Google has its own switch inside the sign-in feature (panel: Third Party Settings, Google Login). No row = on; only an explicit 0 closes it. */
    public static function enabled(): bool
    {
        return (string) (SettingsService::getSettingValue('google_login_enabled') ?? '1') !== '0';
    }

    public function feature(): ?string
    {
        return 'advanced_login';
    }

    public function loginRules(Request $request): array
    {
        return [
            'google_id' => ['required'],
            'id_token' => ['sometimes', 'nullable'],
            'name' => ['sometimes', 'nullable'],
            'email' => ['sometimes', 'nullable'],
            'google_image' => ['sometimes', 'nullable'],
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
        if (! self::enabled()) {
            return Common::apiResponse(false, __('invalid login method'), null, 422);
        }
        try {
            $payload = $this->token->verified($fields['id_token'] ?? null);

            if (! empty($fields['google_id']) && (string) $fields['google_id'] !== (string) $payload['sub']) {
                return Common::apiResponse(false, __('google_id does not match the verified token'), [], 422);
            }

            $fields['image'] = $fields['google_image'] ?? null;

            return $this->accounts->findOrCreate($fields, $payload);
        } catch (\Throwable $exception) {
            if ($exception instanceof \App\Exceptions\UserBannedException) {
                return app(\App\Services\BanGuard::class)->loginRefusal($exception->ban);
            }
            return Common::apiResponse(false, __(self::refusalMessage($exception, 'Google login failed', ['google_id' => $fields['google_id'] ?? null])), [], 422);
        }
    }

    public function register(Request $request): User|JsonResponse
    {
        return Common::apiResponse(false, 'invalid login method', null, 422);
    }

    /**
     * Restoring a soft-deleted account is decided by a token verified right here, never by a bare google_id from the body.
     *
     * @throws \Exception
     */
    public function recallColumns(): array
    {
        return ['google_id'];
    }

    public function recallIdentity(Request $request): array
    {
        if (! self::enabled()) {
            throw new \Exception('invalid login method');
        }
        if (empty($request['id_token'])) {
            throw new \Exception('google id token missing');
        }
        // an unconfigured client id makes the library's own audience check a no-op: refuse instead of accepting a token issued for
        // any Google app whatsoever
        if (! $this->token->configured()) {
            throw new \Exception('google sign-in is not configured');
        }
        $payload = $this->token->verify((string) $request['id_token']);
        if (! $payload || empty($payload['sub'])) {
            throw new \Exception('Google ID Token not found or invalid');
        }

        return [
            'google_id' => $payload['sub'],
            'name' => $request['name'],
            'uid' => $request['uid'],
        ];
    }

    public function setupGuide(?string $variant = null): array
    {
        return [
            'tab' => 'google_login',
            'title' => 'Google Login',
            'url' => 'https://console.cloud.google.com/apis/credentials',
            'url_label' => __('Open Google Cloud Console'),
            'steps' => [
                ['Create the OAuth client', 'In Google Cloud Console open APIs & Services, then Credentials, and create an OAuth client ID of type Web application.'],
                ['Copy the Web client ID', 'Paste the Client ID (it ends with .apps.googleusercontent.com) into the box below and save. The server accepts only Google tokens issued for this ID.'],
                ['Add the app to Firebase', 'In Firebase Authentication turn on the Google provider, add the SHA-1 and SHA-256 fingerprints of your Android app, and bake the new google-services.json into the app build.'],
                ['Test the connection', 'Press Test connection: it checks the ID and that Google answers from this server.'],
            ],
            'copy' => array_values(array_filter([
                ['label' => 'Android package name', 'value' => (string) config('applinks.android_package'), 'hint' => 'The package name to enter in the Android client at Google.'],
            ], fn (array $row): bool => $row['value'] !== '')),
        ];
    }

    public function testConnection(?string $variant = null): array
    {
        $id = trim((string) \App\Helpers\Common::whiteLabel('google_client_id', 'app.google_client_id'));
        if ($id === '') {
            return ['ok' => false, 'message' => __('The Google client ID is empty: sign-in is refused until you save it.')];
        }
        if (! preg_match('/^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$/i', $id)) {
            return ['ok' => false, 'message' => __('The Google client ID does not look right: it is numbers, a dash, letters and .apps.googleusercontent.com.')];
        }
        try {
            $keys = \Illuminate\Support\Facades\Http::timeout(5)->get('https://www.googleapis.com/oauth2/v3/certs');
        } catch (\Throwable) {
            return ['ok' => false, 'message' => __('Google could not be reached from this server.')];
        }

        return $keys->successful() && is_array($keys->json('keys'))
            ? ['ok' => true, 'message' => __('The client ID looks right and Google answers.')]
            : ['ok' => false, 'message' => __('Google answered with an error. Try again in a minute.')];
    }

    public function clientConfig(): array
    {
        $value = SettingsService::getSettingValue('google_client_id');

        // the login screen's GoogleSignIn prefers the panel value over the baked google-services.json default
        return [
            'googleClientId' => ($value !== null && trim((string) $value) !== '') ? (string) $value : '',
            // the button shows only while Google is switched on in the panel AND a client id is set (panel value or the server default)
            'googleLoginEnabled' => self::enabled() && $this->token->configured(),
        ];
    }

    /**
     * Binds a Google account to the signed-in user by what Google signed (the token's `sub`). Only when the request carries a Google
     * identity; a user who already has one is left as is.
     *
     * @throws \Exception
     */
    public function carriesIdentity(Request $request): bool
    {
        // an id_token that names another platform (social_type) is that platform's, not Google's
        return ! $request->filled('social_type') && (bool) ($request->id_token || $request->google_id);
    }

    public function holdsIdentity(User $user): bool
    {
        return (bool) $user->google_id;
    }

    public function linkState(User $user): array
    {
        return ['bound' => $this->holdsIdentity($user), 'hint' => null];
    }

    /** @return bool true when this method bound its identity to the user (the base stops asking the others) */
    public function bindIdentity(User $user, Request $request): bool
    {
        if (! $this->carriesIdentity($request)) {
            return false;
        }
        if ($request->google_id && ! $request->id_token) {
            throw new \Exception('google id token missing');
        }
        if (! $request->id_token || $user->google_id) {
            return false;
        }
        if (! self::enabled()) {
            throw new \Exception('invalid login method');
        }

        if (! $this->token->configured()) {
            throw new \Exception('google sign-in is not configured');
        }
        try {
            $payload = $this->token->verify((string) $request->id_token);
        } catch (\Throwable $e) {
            $payload = false;
        }
        $sub = is_array($payload) ? ($payload['sub'] ?? null) : null;
        if (! $sub) {
            throw new \Exception('Google ID Token not found or invalid');
        }
        if ($request->google_id && (string) $request->google_id !== (string) $sub) {
            throw new \Exception('google_id does not match the verified token');
        }
        if ($this->accounts->googleTakenByAnother($user->id, (string) $sub)) {
            throw new \Exception('this google_account is restricted with another account');
        }
        $user->google_id = (string) $sub;

        return true;
    }

    /** a deliberate refusal (a bare \Exception or a CValidationException with a fixed string) reaches the user; anything else is logged and genericised (#380) */
    private static function refusalMessage(\Throwable $e, string $operation, array $context = []): string
    {
        if (get_class($e) === \Exception::class || $e instanceof CValidationException) {
            return $e->getMessage();
        }

        \Log::error($operation, array_merge(LoginRefusal::whatMayBeSaidOf($e), $context));

        return __('api_responses.something_went_wrong');
    }
}
