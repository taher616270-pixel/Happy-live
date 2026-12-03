<?php

namespace Modules\VoiceRooms\Exceptions;

use Exception;

/**
 * The one exception a room-authorization rejection is allowed to throw.
 * Callers must catch this alone (never a bare Exception/\Throwable) and
 * respond with a fixed, translated message - never $e->getMessage() - so a
 * database/infrastructure failure elsewhere in the same try block can never
 * be misread as "no permission" nor have its details (query, columns, row id)
 * forwarded to the client.
 */
class RoomPermissionDeniedException extends Exception
{
}
