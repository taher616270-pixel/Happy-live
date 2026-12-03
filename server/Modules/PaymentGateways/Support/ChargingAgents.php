<?php

declare(strict_types=1);

namespace Modules\PaymentGateways\Support;

use App\Support\SchemaProbe;

/**
 * Whether the charging agents have somewhere to live on this server.
 *
 * An agent is a row of the agencies table, and that table is the agencies feature's: a server that never installed it (or took it off) has
 * no agent to list, pay or fund. What only makes sense with agents (their pages, the agent API, the shipping agencies flag the app reads)
 * asks this one place; what also works without them (the packages, the gateways, a user's charge history, the region charge report)
 * never does.
 */
final class ChargingAgents
{
    private static ?bool $forced = null;

    public static function available(): bool
    {
        return self::$forced ?? SchemaProbe::hasTable('agencies');
    }

    /** test seam: true / false answers for the process, null goes back to asking the schema */
    public static function force(?bool $available): void
    {
        self::$forced = $available;
    }
}
