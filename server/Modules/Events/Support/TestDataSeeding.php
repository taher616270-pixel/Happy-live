<?php

namespace Modules\Events\Support;

/**
 * The gate of the seeders that fill a TEST server with demo prizes and levels. It is an explicit flag (SEED_TEST_DATA=true in the server's .env), not
 * APP_ENV: the test server runs APP_ENV=production, so "not production" would have refused it, and any other environment name would have been let through.
 * Closed unless the flag is on, whatever the environment.
 */
final class TestDataSeeding
{
    public static function allowed(): bool
    {
        return config('events.seed_test_data') === true;
    }

    public static function refusal(): string
    {
        return 'This seeder is for test servers: it runs only when SEED_TEST_DATA=true is set in the .env of the server.';
    }
}
