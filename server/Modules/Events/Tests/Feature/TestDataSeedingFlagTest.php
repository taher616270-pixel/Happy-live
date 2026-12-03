<?php

namespace Modules\Events\Tests\Feature;

use Illuminate\Support\Env;
use Modules\Events\Support\TestDataSeeding;
use Tests\TestCase;

/**
 * SEED_TEST_DATA=true in the .env is the one gate of the three test-data seeders (charge-king:seed-levels, weekly-star:seed-prizes, weekly-cp:seed-prizes).
 * It is closed unless the value is exactly true, and the environment name decides nothing (the test server runs APP_ENV=production).
 */
class TestDataSeedingFlagTest extends TestCase
{
    protected function tearDown(): void
    {
        Env::getRepository()->clear('SEED_TEST_DATA');
        parent::tearDown();
    }

    private function configValue(?string $env): mixed
    {
        Env::getRepository()->clear('SEED_TEST_DATA');
        if ($env !== null) {
            Env::getRepository()->set('SEED_TEST_DATA', $env);
        }

        return (include base_path('Modules/Events/Config/config.php'))['seed_test_data'];
    }

    public function test_the_config_is_open_only_for_true(): void
    {
        $this->assertTrue($this->configValue('true'));
        $this->assertFalse($this->configValue(null), 'not set: closed');
        foreach (['false', '', '0', '1', 'yes', 'on', 'TRUE '] as $value) {
            $this->assertFalse($this->configValue($value), "'{$value}' does not open it");
        }
    }

    public function test_the_gate_follows_the_config_and_never_the_environment_name(): void
    {
        $before = $this->app['env'];
        try {
            foreach (['local', 'testing', 'staging', 'production'] as $env) {
                $this->app['env'] = $env;
                config(['events.seed_test_data' => false]);
                $this->assertFalse(TestDataSeeding::allowed(), "{$env} without the flag");
                config(['events.seed_test_data' => true]);
                $this->assertTrue(TestDataSeeding::allowed(), "{$env} with the flag");
            }
        } finally {
            $this->app['env'] = $before;
        }
        config(['events.seed_test_data' => 'true']);
        $this->assertFalse(TestDataSeeding::allowed(), 'only a real true opens it');
    }

    public function test_the_phpunit_environment_does_not_open_it_by_itself(): void
    {
        $this->assertFalse((bool) config('events.seed_test_data'), 'a test run must never have the seeders open unless the test opens them');
    }
}
