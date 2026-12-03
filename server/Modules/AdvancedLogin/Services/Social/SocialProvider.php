<?php

declare(strict_types=1);

namespace Modules\AdvancedLogin\Services\Social;

use App\Helpers\Common;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * One platform's OAuth 2.0 authorization-code sign-in. The app opens the platform's page (clientConfig() says where and with what), the
 * platform sends the person back to this server's relay, the app hands the one-time `code` to the login route, and ONLY HERE the code is
 * exchanged for a token with our client secret and the identity is read from what the platform answers. The id never comes from the body.
 */
abstract class SocialProvider
{
    /** the `type` the app sends: facebook, tiktok, x, snapchat */
    abstract public function type(): string;

    /** the fixed refusal text of this platform, from the template with {t}; each result is a key in the lang files */
    public function refusal(string $template): string
    {
        return str_replace('{t}', $this->type(), $template);
    }

    /** the users column that holds the platform id: facebook_id... */
    abstract public function column(): string;

    /** the app_features slug of the add-on */
    abstract public function feature(): string;

    /** the settings key of the public client id (App ID / Client Key / Client ID) */
    abstract protected function clientIdKey(): string;

    /** the settings key of the client secret */
    abstract protected function secretKey(): string;

    abstract protected function authorizeUrl(): string;

    /** the name of the tab and the guide, e.g. Facebook Login */
    abstract public function guideTitle(): string;

    /** where the buyer creates the app at the platform */
    abstract public function consoleUrl(): string;

    abstract public function consoleLabel(): string;

    /** @return list<string> exactly four English texts: create the app, register the Redirect URI, copy the keys, go live */
    abstract protected function guideTexts(): array;

    abstract protected function scope(): string;

    /** the name of the client id in the authorize URL (client_id; TikTok: client_key) */
    protected function clientIdParam(): string
    {
        return 'client_id';
    }

    /** whether the platform takes a PKCE challenge on the authorize URL and the verifier on the exchange */
    protected function pkce(): bool
    {
        return true;
    }

    /** @return array<string, mixed> the platform's token answer (access_token and whatever the profile step needs) */
    abstract protected function exchange(string $code, ?string $verifier): array;

    /** @param array<string, mixed> $token */
    abstract protected function profile(array $token): SocialIdentity;

    public function clientId(): string
    {
        return trim((string) Common::getSettingValue($this->clientIdKey()));
    }

    protected function secret(): string
    {
        return trim((string) Common::getSettingValue($this->secretKey()));
    }

    /** @return list<string> the settings keys the panel tab writes */
    public function settingKeys(): array
    {
        return [$this->clientIdKey(), $this->secretKey()];
    }

    public function configured(): bool
    {
        return $this->clientId() !== '' && $this->secret() !== '';
    }

    /** the URL registered at the platform: the relay of this server */
    public function redirectUri(): string
    {
        return url('/api/login-social/' . $this->type() . '/callback');
    }

    /** @return array<string, mixed> what the app needs to open the platform's page; never the secret */
    public function clientConfig(): array
    {
        if (! $this->configured()) {
            return [];
        }

        // one key per platform: the methods' answers are merged flat into the app's config
        return [$this->type() . 'Login' => [
            'authorizeUrl' => $this->authorizeUrl(),
            'clientIdParam' => $this->clientIdParam(),
            'clientId' => $this->clientId(),
            'scope' => $this->scope(),
            'redirectUri' => $this->redirectUri(),
            'pkce' => $this->pkce(),
        ]];
    }

    /**
     * @param  array<string, mixed>  $fields  code, code_verifier
     *
     * @throws \Exception a bare one with a fixed message
     */
    public function verify(array $fields): SocialIdentity
    {
        $code = (string) ($fields['code'] ?? '');
        if ($code === '') {
            throw new \Exception('missing code');
        }
        if (! $this->configured()) {
            throw new \Exception($this->refusal('{t} sign-in is not configured'));
        }
        $verifier = $this->pkce() ? (string) ($fields['code_verifier'] ?? '') : null;
        if ($this->pkce() && $verifier === '') {
            throw new \Exception('missing code_verifier');
        }

        try {
            $identity = $this->profile($this->exchange($code, $verifier));
        } catch (\Throwable $e) {
            throw new \Exception($this->refusal('invalid {t} code'));
        }
        if ($identity->id === '') {
            throw new \Exception($this->refusal('invalid {t} code'));
        }

        return $identity;
    }

    protected function http(): PendingRequest
    {
        return Http::timeout(10)->acceptJson();
    }

    /** @return array<string, mixed> the HasSetupGuide answer of the method */
    public function setupGuide(): array
    {
        $titles = ['Create the app', 'Register the Redirect URI', 'Copy the keys', 'Go live'];

        return [
            'tab' => $this->feature(),
            'title' => $this->guideTitle(),
            'url' => $this->consoleUrl(),
            'url_label' => $this->consoleLabel(),
            'steps' => array_map(fn (string $title, string $text): array => [$title, $text], $titles, $this->guideTexts()),
            'copy' => [['label' => 'Redirect URI', 'value' => $this->redirectUri(), 'hint' => 'Register exactly this address as the redirect URI (callback URL) at the platform.']],
        ];
    }

    /** @return array{ok: bool, message: string} both values saved, and the platform's page answers from this server */
    public function testConnection(): array
    {
        if (! $this->configured()) {
            return ['ok' => false, 'message' => __('Not configured yet: the sign-in button stays hidden until both values are saved.')];
        }
        try {
            $answer = Http::timeout(5)->get($this->authorizeUrl());
        } catch (\Throwable) {
            return ['ok' => false, 'message' => __('The platform could not be reached from this server.')];
        }

        return $answer->serverError()
            ? ['ok' => false, 'message' => __('The platform answered with an error. Try again in a minute.')]
            : ['ok' => true, 'message' => __('Both values are saved and the platform answers.')];
    }
}
