<?php

namespace Modules\AdvancedLogin\Services;

use App\Helpers\Common;
use Google_Client;

/**
 * The only place that talks to Google: an id token is checked against the panel's google_client_id (the audience). The audience
 * check is what stops an attacker's own valid token from being accepted for our app; with no client id configured it is a no-op
 * inside the library, so a blank config is a setup error to refuse (see verified()), never a silent bypass.
 */
class GoogleIdToken
{
    public function configured(): bool
    {
        return (bool) Common::whiteLabel('google_client_id', 'app.google_client_id');
    }

    /** @return array<string, mixed>|false the verified claims, or false */
    public function verify(?string $idToken): array|false
    {
        $client = new Google_Client(['client_id' => Common::whiteLabel('google_client_id', 'app.google_client_id')]);
        $payload = $client->verifyIdToken($idToken);

        return $payload ? $payload : false;
    }

    /**
     * The verified claims of a request's token, with every refusal as a thrown \Exception whose message is safe for the client.
     *
     * @return array<string, mixed> carrying a non-empty 'sub'
     *
     * @throws \Exception
     */
    public function verified(?string $idToken): array
    {
        if (! $idToken) {
            throw new \Exception('google id token missing');
        }
        if (! $this->configured()) {
            throw new \Exception('google sign-in is not configured');
        }
        $payload = $this->verify($idToken);
        if (! $payload) {
            throw new \Exception('Google ID Token not found or invalid');
        }
        if (empty($payload['sub'])) {
            throw new \Exception('Google ID not found in token');
        }

        return $payload;
    }
}
