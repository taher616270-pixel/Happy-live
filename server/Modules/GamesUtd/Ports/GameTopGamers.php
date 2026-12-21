<?php

namespace Modules\GamesUtd\Ports;

/**
 * PORT (games): today's three biggest winners, as the rows of the home top-avatars block. Without the games the block
 * gets an empty list.
 */
interface GameTopGamers
{
    /** @return array<int, array<string, mixed>> */
    public function topGamers(): array;
}
