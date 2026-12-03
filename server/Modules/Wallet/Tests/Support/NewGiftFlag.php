<?php

namespace Modules\Wallet\Tests\Support;

use Illuminate\Support\Facades\Schema;

/**
 * `users.new_gift` is a column of the gifts feature. A test of the coin ledger writes it into its user rows only where the column exists,
 * so the same test runs on the wallet alone and on a server with the gifts feature.
 */
final class NewGiftFlag
{
    public static function exists(): bool
    {
        return Schema::hasColumn('users', 'new_gift');
    }

    /** @return array<string,int> the column set to 0, or nothing */
    public static function zero(): array
    {
        return self::exists() ? ['new_gift' => 0] : [];
    }

    public static function skipUnlessThere(\PHPUnit\Framework\TestCase $test): void
    {
        if (! self::exists()) {
            $test->markTestSkipped('the new-gift flag is a column of the gifts feature: this check runs where that feature is installed');
        }
    }
}
