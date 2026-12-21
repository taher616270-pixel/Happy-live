<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support;

/**
 * The names the provider puts on the wire, in one place. SESSION_REF is part of the string the provider signs, so its
 * name and its place in the signature must not change.
 */
final class ProviderFields
{
    public const SESSION_REF = 'roomId';
}
