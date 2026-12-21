<?php

declare(strict_types=1);

namespace Modules\GamesUtd\Support\Studios;

/**
 * One games studio (a provider of games) as the app, the panel and the catalogue see it: a number and a switch, never
 * a name.
 */
interface Studio
{
    /** The code its games carry in `all_games.provider_code`. */
    public function code(): string;

    /** The number it got when it was first switched on; null before that. */
    public function number(): ?int;

    /** Whether its games may be shown and played now. */
    public function isOpen(): bool;

    /**
     * How its games open: 'link' (the game's own link; the provider signs its callbacks) or 'token' (this server
     * makes the link and a token).
     */
    public function launchMode(): string;
}
