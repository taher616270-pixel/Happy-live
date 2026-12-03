<?php

namespace Tests\Feature\Secrets;

use App\Support\Secrets\SecretInventory;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** GamesUtd declares its provider key (game_provider_settings.app_key) in slots.data.secrets.columns, so secrets:encrypt --apply does not call it undeclared. */
class GamesUtdSecretsDeclaredTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\Group('needs-features')]
    public function test_the_real_manifest_declares_the_provider_key_column(): void
    {
        $declared = SecretInventory::declaredBy(base_path('Modules/GamesUtd/feature.json'));

        $this->assertArrayHasKey('game_provider_settings.app_key', $declared);
        $this->assertArrayNotHasKey('GamesUtd', SecretInventory::undeclared());
    }

    public function test_the_apply_refusal_of_a_production_server_no_longer_names_games_utd(): void
    {
        $was = $this->app['env'];
        $db = (string) DB::connection()->getDatabaseName();
        config(['secrets.key' => null, 'secrets.derive_from_app_key' => false]);
        $this->assertSame('', trim((string) config('secrets.key')), 'no key: --apply cannot write whatever the list says');
        $this->app['env'] = 'production';
        try {
            Artisan::call('secrets:encrypt', ['--apply' => true, '--expect' => '0', '--db' => $db]);
            $out = Artisan::output();
        } finally {
            $this->app['env'] = $was;
        }

        if (SecretInventory::undeclared() !== []) {
            $this->assertStringContainsString('slots.data.secrets', $out, 'the refusal for the other modules is what proves the message was read');
        }
        $this->assertStringNotContainsString('GamesUtd', $out);
    }
}
