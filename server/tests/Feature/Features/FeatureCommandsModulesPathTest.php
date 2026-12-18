<?php

declare(strict_types=1);

namespace Tests\Feature\Features;

use App\Features\FeatureInstaller;
use App\Features\ModulesPath;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/**
 * The feature commands read their modules from config('features.modules_path'); empty (the way every server runs) is the Modules folder of this
 * application, exactly. Only a test sets it (tests/Concerns/UsesAFixtureFeature.php): a wrong default would make every command look at a folder
 * that is not there.
 */
final class FeatureCommandsModulesPathTest extends TestCase
{
    /** the modulesPath the command asked the container's installer for */
    private function asked(string $command, array $args): string
    {
        $seen = null;
        $this->app->bind(FeatureInstaller::class, function ($app, array $params) use (&$seen) {
            $seen = $params['modulesPath'];

            return new FeatureInstaller($params['modulesPath'], $params['statusesFile']);
        });

        Artisan::call($command, $args);

        $this->assertNotNull($seen, "{$command} did not ask for an installer");

        return $seen;
    }

    public function test_with_no_config_install_and_upgrade_read_the_modules_folder_of_the_application(): void
    {
        config(['features.modules_path' => null]);

        $this->assertSame(base_path('Modules'), $this->asked('feature:install', ['feature' => 'qa_no_such_feature']));
        $this->assertSame(base_path('Modules'), $this->asked('feature:upgrade', ['feature' => 'qa_no_such_feature']));
    }

    public function test_an_empty_string_is_no_config_either(): void
    {
        config(['features.modules_path' => '']);

        $this->assertSame(base_path('Modules'), $this->asked('feature:install', ['feature' => 'qa_no_such_feature']));
    }

    public function test_a_path_in_the_config_is_the_one_read(): void
    {
        config(['features.modules_path' => '/qa/elsewhere/Modules']);

        $this->assertSame('/qa/elsewhere/Modules', $this->asked('feature:install', ['feature' => 'qa_no_such_feature']));
        $this->assertSame('/qa/elsewhere/Modules', $this->asked('feature:upgrade', ['feature' => 'qa_no_such_feature']));
    }

    public function test_the_four_commands_read_the_one_default_remove_and_verify_included(): void
    {
        config(['features.modules_path' => null]);
        $this->assertSame(base_path('Modules'), ModulesPath::get());
        config(['features.modules_path' => '/qa/elsewhere/Modules']);
        $this->assertSame('/qa/elsewhere/Modules', ModulesPath::get());

        // remove and verify build their objects themselves, so the proof is that all four take the folder from that one place
        foreach (['Install', 'Upgrade', 'Remove', 'Verify', 'Validate'] as $c) {
            $src = (string) file_get_contents(base_path("app/Console/Commands/Feature{$c}.php"));
            $this->assertStringContainsString('ModulesPath::get()', $src, "Feature{$c} must read the modules folder from ModulesPath");
            $this->assertStringNotContainsString("base_path('Modules')", $src, "Feature{$c} spells the default itself");
        }
    }
}
