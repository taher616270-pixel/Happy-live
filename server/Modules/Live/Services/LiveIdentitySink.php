<?php

declare(strict_types=1);

namespace Modules\Live\Services;

use App\Contracts\IdentityAttributeSink;

/**
 * The broadcast's receiver of identity attributes: its own engine project (the credentials of LiveStreamSettings, never the rooms'), behind its own
 * send switch (`live.utd_stream.identity_attributes_send`, off until an admin turns it on from the engine settings tab).
 */
final class LiveIdentitySink implements IdentityAttributeSink
{
    public function isEnabled(): bool
    {
        // switched on with no engine keys of its own is not a receiver: nothing could be delivered, and the push job would retry it for everybody
        return LiveStreamSettings::identitySendEnabled() && app(LiveStreamEngine::class)->isConfigured();
    }

    public function putUserAttributes(string $identity, array $attrs, ?array &$outcome): ?array
    {
        $answer = app(LiveStreamEngine::class)->putUserAttributes($identity, $attrs, $outcome);

        return is_array($answer) ? $answer : null;
    }
}
