<?php

namespace Modules\DailyPrize\Services;

/** The prize is of a kind whose feature is off on this server (a badge with the badges closed): nobody could give it. */
final class PrizeKindClosed extends \RuntimeException
{
}
