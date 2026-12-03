<?php

declare(strict_types=1);

namespace Modules\VoiceRooms\Services;

use App\Contracts\IdentityAttributeSink;
use App\Services\SettingsService;

/**
 * The rooms' engine as a receiver of a person's identity (their picture, name, level, badges): the token carries it when a person joins,
 * and the base pushes the current map here when something about them changes. Sending is closed until the rooms' own switch is opened
 * (`voice_rooms.utd_stream.identity_attributes_send` = 1, next to the engine credentials); the base keeps its own switch on top of it.
 */
final class RoomIdentitySink implements IdentityAttributeSink
{
    public const SWITCH_KEY = 'voice_rooms.utd_stream.identity_attributes_send';

    public function __construct(private readonly UtdStreamEngine $engine) {}

    public function isEnabled(): bool
    {
        return (string) SettingsService::getSettingValue(self::SWITCH_KEY) === '1';
    }

    public function putUserAttributes(string $identity, array $attrs, ?array &$outcome): ?array
    {
        $answer = $this->engine->putUserAttributes($identity, $attrs, $outcome);

        return is_array($answer) ? $answer : null;
    }
}
