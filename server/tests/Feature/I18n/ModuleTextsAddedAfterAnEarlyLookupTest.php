<?php

namespace Tests\Feature\I18n;

use Illuminate\Support\ServiceProvider;
use Tests\TestCase;

/**
 * A provider that calls __() in boot() before a feature's JSON path is added made the translator keep the language without that feature's
 * lines: every text of the feature then showed in English for the life of the process. The base drops what was loaded whenever a source is added.
 */
class ModuleTextsAddedAfterAnEarlyLookupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/early_lookup_' . bin2hex(random_bytes(6));
        mkdir($this->dir, 0777, true);
        file_put_contents($this->dir . '/ar.json', json_encode(['early_lookup_probe' => 'نص الميزة'], JSON_UNESCAPED_UNICODE));
        mkdir($this->dir . '/ns/ar', 0777, true);
        file_put_contents($this->dir . '/ns/ar/early.php', '<?php return ["probe" => "نص المجموعة"];');
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/ns/ar/early.php');
        @rmdir($this->dir . '/ns/ar');
        @rmdir($this->dir . '/ns');
        @unlink($this->dir . '/ar.json');
        @rmdir($this->dir);
        $this->app['translator']->setLoaded([]);
        parent::tearDown();
    }

    public function test_a_feature_text_shows_although_a_provider_looked_a_text_up_before_the_path_was_added(): void
    {
        $translator = $this->app['translator'];
        $translator->setLoaded([]);

        // a provider booting early and asking for a text in Arabic: this freezes the Arabic lines loaded so far
        $this->assertSame('early_lookup_probe', __('early_lookup_probe', [], 'ar'));

        // the provider of the feature adds its path the way every module does (ServiceProvider::loadJsonTranslationsFrom)
        $dir = $this->dir;
        $this->app->register(new class($this->app, $dir) extends ServiceProvider {
            public function __construct($app, private string $dir)
            {
                parent::__construct($app);
            }

            public function boot(): void
            {
                $this->loadJsonTranslationsFrom($this->dir);
            }
        });

        $this->assertSame('نص الميزة', __('early_lookup_probe', [], 'ar'));
    }

    public function test_a_feature_group_text_shows_although_a_provider_looked_it_up_before_the_namespace_was_added(): void
    {
        $this->app['translator']->setLoaded([]);

        $this->assertSame('earlyns::early.probe', __('earlyns::early.probe', [], 'ar'));

        $dir = $this->dir . '/ns';
        $this->app->register(new class($this->app, $dir) extends ServiceProvider {
            public function __construct($app, private string $dir)
            {
                parent::__construct($app);
            }

            public function boot(): void
            {
                $this->loadTranslationsFrom($this->dir, 'earlyns');
            }
        });

        $this->assertSame('نص المجموعة', __('earlyns::early.probe', [], 'ar'));
    }
}
